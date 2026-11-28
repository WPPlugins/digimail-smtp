<?php
/**
 * Puts people who fill in a form on the site into a DigiMail contact list.
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Listens to the popular form plugins and WooCommerce checkout, keeps the
 * email, name and phone, and sends them to DigiMail from WP-Cron so the
 * visitor never waits. Off until the site owner turns it on.
 */
final class Contacts {

	const PENDING = 'digimail_smtp_contacts';
	const LAST    = 'digimail_smtp_contacts_last';
	const CRON    = 'digimail_smtp_contacts';
	const BATCH   = 200;
	const MAX     = 2000;

	/**
	 * Form plugins we read, by plugin file => name.
	 */
	const FORM_PLUGINS = array(
		'contact-form-7/wp-contact-form-7.php' => 'Contact Form 7',
		'wpforms-lite/wpforms.php'             => 'WPForms',
		'wpforms/wpforms.php'                  => 'WPForms',
		'elementor-pro/elementor-pro.php'      => 'Elementor Pro',
		'fluentform/fluentform.php'            => 'Fluent Forms',
		'gravityforms/gravityforms.php'        => 'Gravity Forms',
		'ninja-forms/ninja-forms.php'          => 'Ninja Forms',
		'formidable/formidable.php'            => 'Formidable Forms',
	);

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'flush' ) );
		$c = Options::get( 'capture' );
		if ( empty( $c['enabled'] ) || ! Options::connected() ) {
			return;
		}
		if ( ! empty( $c['forms'] ) ) {
			add_action( 'wpcf7_mail_sent', array( __CLASS__, 'cf7' ) );
			add_action( 'wpforms_process_complete', array( __CLASS__, 'wpforms' ), 10, 3 );
			add_action( 'elementor_pro/forms/new_record', array( __CLASS__, 'elementor' ), 10, 1 );
			add_action( 'fluentform/submission_inserted', array( __CLASS__, 'fluent' ), 10, 3 );
			add_action( 'gform_after_submission', array( __CLASS__, 'gravity' ), 10, 2 );
			add_action( 'ninja_forms_after_submission', array( __CLASS__, 'ninja' ) );
			add_action( 'frm_after_create_entry', array( __CLASS__, 'formidable' ), 30, 2 );
			add_filter( 'bricks/form/response', array( __CLASS__, 'bricks' ), 10, 2 );
		}
		if ( ! empty( $c['woocommerce'] ) ) {
			add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'woo_classic' ), 10, 3 );
			add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'woo_order' ) );
		}
		// For developers: do_action( 'digimail_smtp_add_contact', $email, array( 'name' => '', 'phone' => '' ) ).
		add_action( 'digimail_smtp_add_contact', array( __CLASS__, 'custom' ), 10, 2 );
	}

	/**
	 * Active form plugins we can read.
	 *
	 * @return string[]
	 */
	public static function detected() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$out = array();
		foreach ( self::FORM_PLUGINS as $file => $name ) {
			if ( in_array( $file, $active, true ) ) {
				$out[] = $name;
			}
		}
		if ( 'bricks' === get_template() ) {
			$out[] = 'Bricks';
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Whether WooCommerce is active.
	 *
	 * @return bool
	 */
	public static function has_woocommerce() {
		return class_exists( 'WooCommerce' );
	}

	// ---------- form plugins ----------

	/**
	 * Contact Form 7.
	 *
	 * @param object $form WPCF7_ContactForm.
	 */
	public static function cf7( $form ) {
		if ( ! class_exists( '\WPCF7_Submission' ) ) {
			return;
		}
		$sub = \WPCF7_Submission::get_instance();
		if ( ! $sub ) {
			return;
		}
		$fields = array();
		$types  = array();
		foreach ( $form->scan_form_tags() as $tag ) {
			$types[ $tag->name ] = $tag->basetype;
		}
		foreach ( (array) $sub->get_posted_data() as $key => $value ) {
			$fields[] = array(
				'key'   => $key,
				'type'  => isset( $types[ $key ] ) ? $types[ $key ] : '',
				'value' => $value,
			);
		}
		self::from_fields( 'contact-form-7', $form->title(), $fields );
	}

	/**
	 * WPForms.
	 *
	 * @param array $fields    Fields.
	 * @param array $entry     Entry.
	 * @param array $form_data Form.
	 */
	public static function wpforms( $fields, $entry, $form_data ) {
		$out = array();
		foreach ( (array) $fields as $f ) {
			$out[] = array(
				'key'   => isset( $f['name'] ) ? $f['name'] : '',
				'type'  => isset( $f['type'] ) ? $f['type'] : '',
				'value' => isset( $f['value'] ) ? $f['value'] : '',
			);
		}
		$title = isset( $form_data['settings']['form_title'] ) ? $form_data['settings']['form_title'] : 'WPForms';
		self::from_fields( 'wpforms', $title, $out );
	}

	/**
	 * Elementor Pro form.
	 *
	 * @param object $record Form record.
	 */
	public static function elementor( $record ) {
		$out = array();
		foreach ( (array) $record->get( 'fields' ) as $id => $f ) {
			$out[] = array(
				'key'   => ! empty( $f['title'] ) ? $f['title'] : $id,
				'type'  => isset( $f['type'] ) ? $f['type'] : '',
				'value' => isset( $f['value'] ) ? $f['value'] : '',
			);
		}
		$name = $record->get_form_settings( 'form_name' );
		self::from_fields( 'elementor-pro', $name ? $name : 'Elementor', $out );
	}

	/**
	 * Fluent Forms.
	 *
	 * @param int    $entry_id Entry.
	 * @param array  $data     Submitted data.
	 * @param object $form     Form.
	 */
	public static function fluent( $entry_id, $data, $form ) {
		$out = array();
		foreach ( (array) $data as $key => $value ) {
			if ( 0 === strpos( (string) $key, '_' ) ) {
				continue;
			}
			if ( 'names' === $key && is_array( $value ) ) {
				$value = trim( implode( ' ', array_filter( array_map( 'strval', $value ) ) ) );
				$key   = 'name';
			}
			$out[] = array(
				'key'   => $key,
				'type'  => '',
				'value' => $value,
			);
		}
		self::from_fields( 'fluentform', isset( $form->title ) ? $form->title : 'Fluent Forms', $out );
	}

	/**
	 * Gravity Forms.
	 *
	 * @param array $entry Entry.
	 * @param array $form  Form.
	 */
	public static function gravity( $entry, $form ) {
		$out = array();
		foreach ( (array) $form['fields'] as $field ) {
			$type  = isset( $field->type ) ? $field->type : '';
			$value = 'name' === $type && is_callable( array( $field, 'get_value_export' ) ) ? $field->get_value_export( $entry ) : ( isset( $entry[ $field->id ] ) ? $entry[ $field->id ] : '' );
			$out[] = array(
				'key'   => isset( $field->label ) ? $field->label : (string) $field->id,
				'type'  => $type,
				'value' => $value,
			);
		}
		self::from_fields( 'gravityforms', isset( $form['title'] ) ? $form['title'] : 'Gravity Forms', $out );
	}

	/**
	 * Ninja Forms.
	 *
	 * @param array $data Submission.
	 */
	public static function ninja( $data ) {
		$out = array();
		foreach ( isset( $data['fields'] ) ? (array) $data['fields'] : array() as $f ) {
			$out[] = array(
				'key'   => isset( $f['key'] ) ? $f['key'] : ( isset( $f['label'] ) ? $f['label'] : '' ),
				'type'  => isset( $f['type'] ) ? $f['type'] : '',
				'value' => isset( $f['value'] ) ? $f['value'] : '',
			);
		}
		$title = isset( $data['settings']['title'] ) ? $data['settings']['title'] : 'Ninja Forms';
		self::from_fields( 'ninja-forms', $title, $out );
	}

	/**
	 * Formidable Forms.
	 *
	 * @param int $entry_id Entry.
	 * @param int $form_id  Form.
	 */
	public static function formidable( $entry_id, $form_id ) {
		if ( ! class_exists( '\FrmEntry' ) || ! class_exists( '\FrmField' ) ) {
			return;
		}
		$entry = \FrmEntry::getOne( $entry_id, true );
		if ( ! $entry || empty( $entry->metas ) ) {
			return;
		}
		$out = array();
		foreach ( (array) \FrmField::get_all_for_form( $form_id ) as $field ) {
			$out[] = array(
				'key'   => $field->name,
				'type'  => $field->type,
				'value' => isset( $entry->metas[ $field->id ] ) ? $entry->metas[ $field->id ] : '',
			);
		}
		$form = class_exists( '\FrmForm' ) ? \FrmForm::getOne( $form_id ) : null;
		self::from_fields( 'formidable', $form && isset( $form->name ) ? $form->name : 'Formidable', $out );
	}

	/**
	 * Bricks form: read on the response of a successful submission.
	 *
	 * @param array  $response Response sent to the browser.
	 * @param object $form     Bricks\Form.
	 * @return array
	 */
	public static function bricks( $response, $form ) {
		if ( ! is_array( $response ) || ( isset( $response['type'] ) && 'success' !== $response['type'] ) || ! is_object( $form ) || ! method_exists( $form, 'get_fields' ) ) {
			return $response;
		}
		$posted   = (array) $form->get_fields();
		$settings = method_exists( $form, 'get_settings' ) ? (array) $form->get_settings() : array();
		$out      = array();
		foreach ( isset( $settings['fields'] ) ? (array) $settings['fields'] : array() as $f ) {
			if ( empty( $f['id'] ) ) {
				continue;
			}
			$key   = 'form-field-' . $f['id'];
			$out[] = array(
				'key'   => ! empty( $f['label'] ) ? $f['label'] : ( ! empty( $f['name'] ) ? $f['name'] : $f['id'] ),
				'type'  => isset( $f['type'] ) ? $f['type'] : '',
				'value' => isset( $posted[ $key ] ) ? $posted[ $key ] : '',
			);
		}
		self::from_fields( 'bricks', 'Bricks', $out );
		return $response;
	}

	// ---------- WooCommerce ----------

	/**
	 * Classic checkout.
	 *
	 * @param int    $order_id Order ID.
	 * @param array  $posted   Posted data.
	 * @param object $order    Order.
	 */
	public static function woo_classic( $order_id, $posted = array(), $order = null ) {
		self::woo_order( $order ? $order : ( function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null ) );
	}

	/**
	 * Any checkout (also the block checkout).
	 *
	 * @param object $order WC_Order.
	 */
	public static function woo_order( $order ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_billing_email' ) ) {
			return;
		}
		if ( Shop::on() ) {
			// Shop reports the order with the shopper's checkbox answer;
			// DigiMail adds only those who ticked it.
			return;
		}
		$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		self::add(
			$order->get_billing_email(),
			array(
				'name'    => $name,
				'phone'   => $order->get_billing_phone(),
				'company' => $order->get_billing_company(),
				'source'  => 'woocommerce',
				/* translators: %s: order number. */
				'form'    => sprintf( __( 'Order #%s', 'digimail-smtp' ), $order->get_order_number() ),
			)
		);
	}

	/**
	 * Added by custom code.
	 *
	 * @param string $email Email.
	 * @param array  $data  name, phone, company.
	 */
	public static function custom( $email, $data = array() ) {
		$data           = is_array( $data ) ? $data : array();
		$data['source'] = isset( $data['source'] ) ? $data['source'] : 'custom';
		self::add( (string) $email, $data );
	}

	// ---------- collecting ----------

	/**
	 * Picks email, name, phone and company out of a form's fields.
	 *
	 * @param string $source Plugin slug.
	 * @param string $form   Form title.
	 * @param array  $fields List of key, type, value.
	 */
	public static function from_fields( $source, $form, array $fields ) {
		$p = self::pick( $fields );
		if ( '' === $p['email'] ) {
			return;
		}
		self::add(
			$p['email'],
			array(
				'name'    => $p['name'],
				'phone'   => $p['phone'],
				'company' => $p['company'],
				'source'  => $source,
				'form'    => $form,
			)
		);
	}

	/**
	 * Sorts a form's fields into email, name, phone, company and the rest.
	 *
	 * @param array $fields List of key, type, value.
	 * @return array{email:string,name:string,phone:string,company:string,text:string}
	 */
	public static function pick( array $fields ) {
		$out   = array(
			'email'   => '',
			'name'    => '',
			'phone'   => '',
			'company' => '',
			'text'    => '',
		);
		$first = '';
		$last  = '';
		$rest  = array();
		foreach ( $fields as $f ) {
			$value = isset( $f['value'] ) ? $f['value'] : '';
			if ( is_array( $value ) ) {
				$value = implode( ' ', array_filter( array_map( 'strval', array_filter( $value, 'is_scalar' ) ) ) );
			}
			$value = trim( (string) $value );
			if ( '' === $value ) {
				continue;
			}
			$key  = strtolower( remove_accents( (string) ( isset( $f['key'] ) ? $f['key'] : '' ) ) );
			$type = strtolower( (string) ( isset( $f['type'] ) ? $f['type'] : '' ) );
			if ( strlen( $value ) > 200 ) {
				$rest[] = $value;
			} elseif ( '' === $out['email'] && ( 'email' === $type || is_email( $value ) ) ) {
				$out['email'] = $value;
			} elseif ( '' === $out['phone'] && ( in_array( $type, array( 'tel', 'phone' ), true ) || preg_match( '/phone|tel|sdt|so[-_ ]?dien[-_ ]?thoai|dien[-_ ]?thoai|mobile|zalo/', $key ) ) ) {
				$out['phone'] = $value;
			} elseif ( '' === $out['company'] && preg_match( '/company|cong[-_ ]?ty|doanh[-_ ]?nghiep|organi[sz]ation/', $key ) ) {
				$out['company'] = $value;
			} elseif ( preg_match( '/first[-_ ]?name|(^|[-_ ])ten$/', $key ) ) {
				$first = $value;
			} elseif ( preg_match( '/last[-_ ]?name|(^|[-_ ])ho$/', $key ) ) {
				$last = $value;
			} elseif ( '' === $out['name'] && ( 'name' === $type || preg_match( '/name|ho[-_ ]?ten|ho[-_ ]?va[-_ ]?ten|ten[-_ ]?khach|fullname/', $key ) ) ) {
				$out['name'] = $value;
			} elseif ( ! in_array( $type, array( 'hidden', 'checkbox', 'radio', 'select', 'file', 'acceptance', 'gdpr' ), true ) ) {
				$rest[] = $value;
			}
		}
		if ( '' === $out['name'] && ( $first || $last ) ) {
			$out['name'] = trim( $last . ' ' . $first );
		}
		$out['text'] = implode( "\n", $rest );
		return $out;
	}

	/**
	 * Keeps a contact to send on the next run.
	 *
	 * @param string $email Email.
	 * @param array  $data  name, phone, company, source, form.
	 */
	public static function add( $email, array $data ) {
		$email = sanitize_email( $email );
		if ( ! is_email( $email ) ) {
			return;
		}
		$fields = array();
		foreach ( array( 'phone', 'company' ) as $k ) {
			if ( ! empty( $data[ $k ] ) ) {
				$fields[ $k ] = sanitize_text_field( (string) $data[ $k ] );
			}
		}
		$page = wp_get_referer();
		$item = array(
			'email'        => $email,
			'name'         => isset( $data['name'] ) ? sanitize_text_field( (string) $data['name'] ) : '',
			'fields'       => (object) $fields,
			'source'       => isset( $data['source'] ) ? sanitize_key( $data['source'] ) : '',
			'form'         => isset( $data['form'] ) ? sanitize_text_field( (string) $data['form'] ) : '',
			'page'         => $page ? esc_url_raw( $page ) : '',
			'submitted_at' => gmdate( 'c' ),
		);
		if ( ! empty( $data['page'] ) ) {
			$item['page'] = esc_url_raw( (string) $data['page'] );
		}
		if ( ! empty( $data['list_id'] ) && preg_match( '/^[0-9a-f-]{36}$/', (string) $data['list_id'] ) ) {
			$item['list_id'] = (string) $data['list_id'];
		}
		if ( ! empty( $data['confirm'] ) ) {
			$item['confirm'] = true;
		}
		/**
		 * Filters a contact before it is sent to DigiMail. Return false to skip it.
		 *
		 * @param array|false $item Contact.
		 */
		$item = apply_filters( 'digimail_smtp_contact', $item );
		if ( ! is_array( $item ) ) {
			return;
		}
		$pending   = self::pending();
		$pending[] = $item;
		update_option( self::PENDING, array_slice( $pending, -self::MAX ), false );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + 10, self::CRON );
		}
	}

	/**
	 * Contacts not sent yet.
	 *
	 * @return array
	 */
	public static function pending() {
		$p = get_option( self::PENDING, array() );
		return is_array( $p ) ? $p : array();
	}

	/**
	 * Sends waiting contacts to DigiMail.
	 *
	 * @return array Result of the last batch.
	 */
	public static function flush() {
		$result = array();
		for ( $i = 0; $i < 10; $i++ ) {
			$pending = self::pending();
			if ( ! $pending || ! Options::connected() ) {
				break;
			}
			$batch = array_slice( $pending, 0, self::BATCH );
			$r     = Api::post( '/v1/wp/contacts', array( 'contacts' => $batch ) );
			if ( ! $r['ok'] && $r['retry'] ) {
				// DigiMail unreachable: keep them for later.
				wp_schedule_single_event( time() + 300, self::CRON );
				$result = array(
					'at'    => time(),
					'error' => $r['error'],
				);
				break;
			}
			// Sent, or refused for good (bad data): either way drop the batch.
			update_option( self::PENDING, array_slice( self::pending(), count( $batch ) ), false );
			$result = $r['ok']
				? array(
					'at'      => time(),
					'list'    => isset( $r['data']['list'] ) ? $r['data']['list'] : null,
					'added'   => isset( $r['data']['added'] ) ? (int) $r['data']['added'] : 0,
					'skipped' => isset( $r['data']['skipped'] ) ? (int) $r['data']['skipped'] : 0,
				)
				: array(
					'at'    => time(),
					'error' => $r['error'],
				);
			$last  = get_option( self::LAST, array() );
			$total = ( is_array( $last ) && isset( $last['total'] ) ? (int) $last['total'] : 0 ) + ( isset( $result['added'] ) ? $result['added'] : 0 );
			update_option( self::LAST, $result + array( 'total' => $total ), false );
		}
		return $result;
	}
}
