<?php
/**
 * WooCommerce orders and carts for the DigiMail automations.
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Adds an "email me news and offers" checkbox to the checkout, reports
 * orders and carts to DigiMail (thank-you, abandoned cart and review
 * request emails are sent from there) and restores a saved cart from the
 * link in the reminder email. Off until the site owner turns it on.
 */
final class Shop {

	const EVENTS   = 'digimail_smtp_shop_events';
	const LAST     = 'digimail_smtp_shop_last';
	const CRON     = 'digimail_smtp_shop';
	const BATCH    = 50;
	const MAX      = 500;
	const SNAPSHOT = 'digimail_cart_';
	const DAYS     = 30;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'flush' ) );
		if ( ! self::on() ) {
			return;
		}
		$s = self::settings();
		if ( $s['optin'] ) {
			add_action( 'woocommerce_review_order_before_submit', array( __CLASS__, 'checkbox' ) );
			add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_checkbox' ), 10, 2 );
			add_action( 'woocommerce_init', array( __CLASS__, 'block_checkbox' ) );
		}
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'placed' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'placed' ), 20, 1 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'changed' ), 20, 1 );
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'changed' ), 20, 1 );
		if ( $s['carts'] ) {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
			add_action( 'wp_ajax_digimail_cart', array( __CLASS__, 'capture' ) );
			add_action( 'wp_ajax_nopriv_digimail_cart', array( __CLASS__, 'capture' ) );
			add_action( 'woocommerce_cart_updated', array( __CLASS__, 'cart_updated' ) );
		}
		// The restore link keeps working after the feature is switched off.
		add_action( 'wp_loaded', array( __CLASS__, 'restore' ), 30 );
	}

	/**
	 * Settings with defaults.
	 *
	 * @return array{enabled:bool,optin:bool,optin_label:string,carts:bool}
	 */
	public static function settings() {
		$s = Options::get( 'shop' );
		$s = is_array( $s ) ? $s : array();
		$s = array_merge(
			array(
				'enabled'     => false,
				'optin'       => true,
				'optin_label' => '',
				'carts'       => true,
			),
			$s
		);
		if ( '' === trim( (string) $s['optin_label'] ) ) {
			$s['optin_label'] = self::default_label();
		}
		return $s;
	}

	/**
	 * The checkbox text when the owner keeps the default.
	 *
	 * @return string
	 */
	public static function default_label() {
		return __( 'Email me news and special offers', 'digimail-smtp' );
	}

	/**
	 * Turned on and connected.
	 *
	 * @return bool
	 */
	public static function on() {
		$s = Options::get( 'shop' );
		return is_array( $s ) && ! empty( $s['enabled'] ) && Options::connected();
	}

	// ---------- the checkbox ----------

	/**
	 * Classic checkout: the unticked checkbox above the order button.
	 */
	public static function checkbox() {
		if ( ! function_exists( 'woocommerce_form_field' ) ) {
			return;
		}
		woocommerce_form_field(
			'digimail_optin',
			array(
				'type'  => 'checkbox',
				'class' => array( 'form-row-wide', 'digimail-optin' ),
				'label' => esc_html( self::settings()['optin_label'] ),
			),
			0
		);
	}

	/**
	 * Classic checkout: keeps the answer on the order.
	 *
	 * @param object $order WC_Order.
	 */
	public static function save_checkbox( $order ) {
		// WooCommerce has checked its checkout nonce before this hook runs.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! empty( $_POST['digimail_optin'] ) && is_object( $order ) ) {
			$order->update_meta_data( '_digimail_optin', 'yes' );
		}
	}

	/**
	 * Block checkout: the same checkbox as an additional field.
	 */
	public static function block_checkbox() {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		$label = self::settings()['optin_label'];
		try {
			woocommerce_register_additional_checkout_field(
				array(
					'id'            => 'digimail/optin',
					'label'         => $label,
					'optionalLabel' => $label,
					'location'      => 'order',
					'type'          => 'checkbox',
				)
			);
		} catch ( \Throwable $e ) {
			// An older WooCommerce: the classic checkbox still works.
			return;
		}
	}

	/**
	 * Whether the shopper ticked the checkbox.
	 *
	 * @param object $order WC_Order.
	 * @return bool
	 */
	public static function opted_in( $order ) {
		if ( ! self::settings()['optin'] ) {
			return false;
		}
		foreach ( array( '_digimail_optin', '_wc_other/digimail/optin', '_wc_additional/digimail/optin' ) as $key ) {
			$v = $order->get_meta( $key );
			if ( in_array( $v, array( 'yes', '1', 1, true, 'true' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	// ---------- orders ----------

	/**
	 * A new order: report it and stop tracking the cart it came from.
	 *
	 * @param int|object $order Order or its ID.
	 */
	public static function placed( $order ) {
		$order = self::order( $order );
		if ( ! $order ) {
			return;
		}
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( 'digimail_cart', null );
		}
		self::queue( 'o' . $order->get_id(), array( 'type' => 'order', 'id' => $order->get_id() ) );
	}

	/**
	 * Paid, completed, cancelled, refunded…
	 *
	 * @param int|object $order Order or its ID.
	 */
	public static function changed( $order ) {
		$order = self::order( $order );
		if ( $order ) {
			self::queue( 'o' . $order->get_id(), array( 'type' => 'order', 'id' => $order->get_id() ) );
		}
	}

	/**
	 * A real order (not a refund).
	 *
	 * @param int|object $order Order or its ID.
	 * @return object|null WC_Order.
	 */
	private static function order( $order ) {
		if ( ! is_object( $order ) && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( absint( $order ) );
		}
		return is_object( $order ) && is_a( $order, 'WC_Order' ) && ! is_a( $order, 'WC_Order_Refund' ) ? $order : null;
	}

	/**
	 * What DigiMail needs about an order.
	 *
	 * @param object $order WC_Order.
	 * @return array|null
	 */
	public static function order_event( $order ) {
		$email = (string) $order->get_billing_email();
		if ( ! is_email( $email ) ) {
			return null;
		}
		$items = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! is_a( $item, 'WC_Order_Item_Product' ) ) {
				continue;
			}
			$items[] = self::item( $item->get_product_id(), $item->get_product(), $item->get_name(), $item->get_quantity(), (float) $item->get_total() + (float) $item->get_total_tax() );
		}
		$created = $order->get_date_created();
		$event   = array(
			'type'       => 'order',
			'ref'        => (string) $order->get_id(),
			'number'     => (string) $order->get_order_number(),
			'status'     => (string) $order->get_status(),
			'email'      => $email,
			'first_name' => (string) $order->get_billing_first_name(),
			'last_name'  => (string) $order->get_billing_last_name(),
			'total'      => (float) $order->get_total(),
			'currency'   => (string) $order->get_currency(),
			'items'      => array_slice( $items, 0, 30 ),
			'date'       => $created ? $created->date_i18n( 'd/m/Y' ) : '',
			// Guests have no account page: the thank-you page (with the order key) shows their order.
			'view_url'   => $order->get_customer_id() ? $order->get_view_order_url() : $order->get_checkout_order_received_url(),
			'opt_in'     => self::opted_in( $order ),
			'paid'       => $order->is_paid(),
		);
		/**
		 * Filters an order before it is sent to DigiMail. Return false to skip it.
		 *
		 * @param array|false $event Order data.
		 * @param object      $order WC_Order.
		 */
		return apply_filters( 'digimail_smtp_shop_order', $event, $order );
	}

	/**
	 * One product line, as shown in the emails.
	 *
	 * @param int         $product_id Product (the parent of a variation).
	 * @param object|null $product    WC_Product (maybe the variation).
	 * @param string      $name       Line name.
	 * @param int|float   $qty        Quantity.
	 * @param float       $total      Line total with tax.
	 * @return array
	 */
	private static function item( $product_id, $product, $name, $qty, $total ) {
		$image = '';
		if ( is_object( $product ) ) {
			$id = $product->get_image_id();
			if ( ! $id && $product->get_parent_id() ) {
				$id = get_post_thumbnail_id( $product->get_parent_id() );
			}
			$image = $id ? (string) wp_get_attachment_image_url( $id, 'woocommerce_thumbnail' ) : '';
		}
		$url = $product_id ? (string) get_permalink( $product_id ) : '';
		return array(
			'product_id' => (string) $product_id,
			'name'       => wp_strip_all_tags( (string) $name ),
			'qty'        => (int) $qty,
			'total'      => round( (float) $total, 2 ),
			'image'      => $image,
			'url'        => $url,
			'review_url' => $url && 'yes' === get_option( 'woocommerce_enable_reviews', 'yes' ) ? $url . '#reviews' : '',
		);
	}

	// ---------- carts ----------

	/**
	 * The checkout script: reports the email the shopper typed.
	 */
	public static function enqueue() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) ) {
			return;
		}
		wp_enqueue_script( 'digimail-smtp-shop', plugins_url( 'assets/shop.js', DIGIMAIL_SMTP_FILE ), array(), DIGIMAIL_SMTP_VERSION, array( 'in_footer' => true ) );
		wp_localize_script(
			'digimail-smtp-shop',
			'digimailShop',
			array(
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'nonce'  => wp_create_nonce( 'digimail_cart' ),
				'notice' => __( 'We keep your cart so you can finish your order later.', 'digimail-smtp' ),
			)
		);
	}

	/**
	 * AJAX: the shopper typed their email at checkout.
	 */
	public static function capture() {
		if ( ! check_ajax_referer( 'digimail_cart', 'nonce', false ) || ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->session ) {
			wp_send_json( array( 'ok' => false ) );
		}
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( ! is_email( $email ) || WC()->cart->is_empty() ) {
			wp_send_json( array( 'ok' => false ) );
		}
		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		$cur   = WC()->session->get( 'digimail_cart' );
		$cur   = is_array( $cur ) ? $cur : array();
		$token = isset( $cur['token'] ) && preg_match( '/^[A-Za-z0-9]{32}$/', $cur['token'] ) ? $cur['token'] : wp_generate_password( 32, false );
		WC()->session->set(
			'digimail_cart',
			array(
				'token'      => $token,
				'email'      => $email,
				'opt_in'     => ! empty( $_POST['optin'] ) && self::settings()['optin'],
				'first_name' => isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '',
			)
		);
		WC()->cart->calculate_totals();
		self::snapshot();
		wp_send_json( array( 'ok' => true ) );
	}

	/**
	 * The cart changed after the shopper gave their email.
	 */
	public static function cart_updated() {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		self::snapshot();
	}

	/**
	 * Saves the current cart under its token and reports it.
	 */
	private static function snapshot() {
		if ( ! function_exists( 'WC' ) || ! WC()->session || ! WC()->cart ) {
			return;
		}
		$s = WC()->session->get( 'digimail_cart' );
		if ( ! is_array( $s ) || empty( $s['token'] ) ) {
			return;
		}
		$lines = array();
		$items = array();
		foreach ( WC()->cart->get_cart() as $line ) {
			$product = isset( $line['data'] ) ? $line['data'] : null;
			$pid     = isset( $line['product_id'] ) ? (int) $line['product_id'] : 0;
			if ( ! $pid ) {
				continue;
			}
			$lines[] = array(
				'product_id'   => $pid,
				'variation_id' => isset( $line['variation_id'] ) ? (int) $line['variation_id'] : 0,
				'quantity'     => isset( $line['quantity'] ) ? (int) $line['quantity'] : 1,
				'variation'    => isset( $line['variation'] ) && is_array( $line['variation'] ) ? $line['variation'] : array(),
			);
			$items[] = self::item( $pid, $product, is_object( $product ) ? $product->get_name() : '', $line['quantity'], (float) $line['line_total'] + (float) $line['line_tax'] );
		}
		$data = array(
			'lines' => $lines,
			'event' => array(
				'type'        => 'cart',
				'token'       => $s['token'],
				'email'       => $s['email'],
				'first_name'  => isset( $s['first_name'] ) ? $s['first_name'] : '',
				'opt_in'      => ! empty( $s['opt_in'] ),
				'items'       => array_slice( $items, 0, 30 ),
				'total'       => (float) WC()->cart->get_total( 'edit' ),
				'currency'    => get_woocommerce_currency(),
				'restore_url' => add_query_arg( 'digimail_cart', $s['token'], home_url( '/' ) ),
			),
		);
		$key  = self::SNAPSHOT . $s['token'];
		$prev = get_transient( $key );
		if ( is_array( $prev ) && $prev['event'] == $data['event'] ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- same content, key order may differ.
			return;
		}
		set_transient( $key, $data, self::DAYS * DAY_IN_SECONDS );
		self::queue( 'c' . $s['token'], array( 'type' => 'cart', 'token' => $s['token'] ) );
	}

	/**
	 * The link in the reminder email: puts the products back and opens checkout.
	 */
	public static function restore() {
		// A link from an email: the long random token is the secret.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token = isset( $_GET['digimail_cart'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['digimail_cart'] ) ) : '';
		if ( 32 !== strlen( $token ) || ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->session ) {
			return;
		}
		$data = get_transient( self::SNAPSHOT . $token );
		if ( is_array( $data ) && ! empty( $data['lines'] ) ) {
			if ( ! WC()->session->has_session() ) {
				WC()->session->set_customer_session_cookie( true );
			}
			WC()->cart->empty_cart();
			foreach ( $data['lines'] as $l ) {
				try {
					WC()->cart->add_to_cart( (int) $l['product_id'], max( 1, (int) $l['quantity'] ), (int) $l['variation_id'], (array) $l['variation'] );
				} catch ( \Throwable $e ) {
					continue;
				}
			}
			$ev = isset( $data['event'] ) ? $data['event'] : array();
			WC()->session->set(
				'digimail_cart',
				array(
					'token'      => $token,
					'email'      => isset( $ev['email'] ) ? $ev['email'] : '',
					'opt_in'     => ! empty( $ev['opt_in'] ),
					'first_name' => isset( $ev['first_name'] ) ? $ev['first_name'] : '',
				)
			);
			if ( ! empty( $ev['email'] ) && WC()->customer && ! WC()->customer->get_billing_email() ) {
				WC()->customer->set_billing_email( $ev['email'] );
				WC()->customer->save();
			}
		}
		wp_safe_redirect( function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url( '/' ) );
		exit;
	}

	// ---------- sending ----------

	/**
	 * Events not sent yet, by key.
	 *
	 * @return array
	 */
	public static function pending() {
		$p = get_option( self::EVENTS, array() );
		return is_array( $p ) ? $p : array();
	}

	/**
	 * Keeps an event to send in a few seconds; the latest state wins.
	 *
	 * @param string $key   Order or cart key.
	 * @param array  $event Type and ID.
	 */
	private static function queue( $key, array $event ) {
		$p = self::pending();
		unset( $p[ $key ] );
		$event['at'] = microtime( true );
		$p[ $key ]   = $event;
		update_option( self::EVENTS, array_slice( $p, -self::MAX, null, true ), false );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + 10, self::CRON );
		}
	}

	/**
	 * Builds the data for waiting events.
	 *
	 * @param array $batch Keys => events.
	 * @return array
	 */
	private static function build( array $batch ) {
		$out = array();
		foreach ( $batch as $e ) {
			if ( 'order' === $e['type'] ) {
				$order = self::order( $e['id'] );
				$ev    = $order ? self::order_event( $order ) : null;
			} else {
				$data = get_transient( self::SNAPSHOT . $e['token'] );
				$ev   = is_array( $data ) && isset( $data['event'] ) ? $data['event'] : null;
			}
			if ( is_array( $ev ) ) {
				$out[] = $ev;
			}
		}
		return $out;
	}

	/**
	 * Sends waiting events to DigiMail.
	 *
	 * @return array Result.
	 */
	public static function flush() {
		$result = array();
		for ( $i = 0; $i < 10; $i++ ) {
			$pending = self::pending();
			if ( ! $pending || ! Options::connected() ) {
				break;
			}
			$batch = array_slice( $pending, 0, self::BATCH, true );
			$r     = Api::post(
				'/v1/wp/shop',
				array(
					'events'      => self::build( $batch ),
					'woocommerce' => true,
				)
			);
			if ( ! $r['ok'] && $r['retry'] ) {
				wp_schedule_single_event( time() + 300, self::CRON );
				$result = array(
					'at'    => time(),
					'error' => $r['error'],
				);
				break;
			}
			$left = self::pending();
			foreach ( array_keys( $batch ) as $k ) {
				if ( isset( $left[ $k ] ) && $left[ $k ] === $batch[ $k ] ) {
					unset( $left[ $k ] );
				}
			}
			update_option( self::EVENTS, $left, false );
			$result = $r['ok']
				? array(
					'at' => time(),
					'ok' => isset( $r['data']['ok'] ) ? (int) $r['data']['ok'] : 0,
				)
				: array(
					'at'    => time(),
					'error' => $r['error'],
				);
			update_option( self::LAST, $result, false );
		}
		return $result;
	}

	/**
	 * Tells DigiMail whether this site runs the shop features.
	 *
	 * @param bool $on On.
	 * @return array API result.
	 */
	public static function announce( $on ) {
		return Api::post(
			'/v1/wp/shop',
			array(
				'events'      => array(),
				'woocommerce' => (bool) $on,
			)
		);
	}
}
