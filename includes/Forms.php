<?php
/**
 * Signup forms: popup, slide-in, bar and inline.
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Newsletter signup forms built in the plugin. Signups go to a DigiMail
 * list (through the contacts queue), are checked by the spam guard, and can
 * ask people to confirm by email.
 */
final class Forms {

	const OPTION    = 'digimail_smtp_forms';
	const STATS     = 'digimail_smtp_form_stats';
	const MAX       = 30;
	const TYPES     = array( 'popup', 'slide', 'bar', 'inline' );
	const TEMPLATES = array( 'card', 'split', 'minimal', 'bold' );

	/**
	 * Forms rendered on this page, for the footer.
	 *
	 * @var array
	 */
	private static $page = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_shortcode( 'digimail_form', array( __CLASS__, 'shortcode' ) );
		if ( is_admin() || ! self::active() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 5 );
		add_filter( 'the_content', array( __CLASS__, 'after_post' ), 20 );
	}

	// ---------- storage ----------

	/**
	 * All forms, by ID.
	 *
	 * @return array
	 */
	public static function all() {
		$f = get_option( self::OPTION, array() );
		return is_array( $f ) ? $f : array();
	}

	/**
	 * One form with every setting filled in.
	 *
	 * @param string $id Form ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ $id ] ) ? array_merge( self::defaults( $all[ $id ]['type'] ?? 'popup' ), $all[ $id ] ) : null;
	}

	/**
	 * Forms that are switched on.
	 *
	 * @return array
	 */
	public static function active() {
		if ( ! Options::connected() ) {
			return array();
		}
		$out = array();
		foreach ( self::all() as $id => $f ) {
			if ( isset( $f['status'] ) && 'on' === $f['status'] ) {
				$out[ $id ] = array_merge( self::defaults( $f['type'] ?? 'popup' ), $f );
			}
		}
		return $out;
	}

	/**
	 * A new form of a type.
	 *
	 * @param string $type popup, slide, bar or inline.
	 * @return array
	 */
	public static function defaults( $type = 'popup' ) {
		$type   = in_array( $type, self::TYPES, true ) ? $type : 'popup';
		$design = class_exists( __NAMESPACE__ . '\Design' ) ? Design::get() : array();
		$color  = isset( $design['color'] ) && Design::usable_color( $design['color'] ) ? $design['color'] : '#1b2550';
		return array(
			'id'       => '',
			'name'     => __( 'Signup form', 'digimail-smtp' ),
			'status'   => 'off',
			'type'     => $type,
			'template' => 'bar' === $type ? 'minimal' : 'card',
			'title'    => __( 'Get our news and offers', 'digimail-smtp' ),
			'text'     => 'bar' === $type ? '' : __( 'Subscribe to hear first about new products and special offers.', 'digimail-smtp' ),
			'button'   => __( 'Subscribe', 'digimail-smtp' ),
			'email_ph' => __( 'Your email address', 'digimail-smtp' ),
			'ask_name' => false,
			'ask_phone' => false,
			'consent'  => __( 'We only send what you signed up for. Unsubscribe at any time.', 'digimail-smtp' ),
			'success'  => __( 'Thank you! You are on the list.', 'digimail-smtp' ),
			'pending'  => __( 'Almost done: open the email we just sent and click the button to confirm.', 'digimail-smtp' ),
			'color'    => $color,
			'image'    => '',
			'trigger'  => 'delay',
			'delay'    => 8,
			'scroll'   => 40,
			'position' => 'bar' === $type ? 'top' : 'right',
			'pages'    => 'all',
			'devices'  => 'all',
			'logged'   => true,
			'again'    => 7,
			'placement' => 'shortcode',
			'list_id'  => '',
			'confirm'  => false,
			'created'  => 0,
		);
	}

	/**
	 * Cleans a form sent by the settings screen.
	 *
	 * @param array $in Raw.
	 * @return array
	 */
	public static function clean( array $in ) {
		$type = isset( $in['type'] ) && in_array( $in['type'], self::TYPES, true ) ? $in['type'] : 'popup';
		$d    = self::defaults( $type );
		$txt  = static function ( $k, $max = 200 ) use ( $in, $d ) {
			$v = isset( $in[ $k ] ) ? sanitize_text_field( (string) $in[ $k ] ) : $d[ $k ];
			return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, $max ) : substr( $v, 0, $max );
		};
		$pick = static function ( $k, array $ok ) use ( $in, $d ) {
			return isset( $in[ $k ] ) && in_array( $in[ $k ], $ok, true ) ? $in[ $k ] : $d[ $k ];
		};
		$text = isset( $in['text'] ) ? sanitize_textarea_field( (string) $in['text'] ) : $d['text'];
		$list = isset( $in['list_id'] ) && preg_match( '/^[0-9a-f-]{36}$/', (string) $in['list_id'] ) ? (string) $in['list_id'] : '';
		$id   = isset( $in['id'] ) && preg_match( '/^[a-z0-9]{8}$/', (string) $in['id'] ) ? (string) $in['id'] : strtolower( wp_generate_password( 8, false ) );
		return array(
			'id'        => $id,
			'name'      => $txt( 'name', 80 ) ? $txt( 'name', 80 ) : $d['name'],
			'status'    => isset( $in['status'] ) && 'on' === $in['status'] ? 'on' : 'off',
			'type'      => $type,
			'template'  => $pick( 'template', self::TEMPLATES ),
			'title'     => $txt( 'title', 120 ),
			'text'      => function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 400 ) : substr( $text, 0, 400 ),
			'button'    => $txt( 'button', 40 ),
			'email_ph'  => $txt( 'email_ph', 60 ),
			'ask_name'  => ! empty( $in['ask_name'] ),
			'ask_phone' => ! empty( $in['ask_phone'] ),
			'consent'   => $txt( 'consent', 240 ),
			'success'   => $txt( 'success', 200 ),
			'pending'   => $txt( 'pending', 200 ),
			'color'     => isset( $in['color'] ) && sanitize_hex_color( (string) $in['color'] ) ? strtolower( (string) $in['color'] ) : $d['color'],
			'image'     => isset( $in['image'] ) ? esc_url_raw( (string) $in['image'] ) : '',
			'trigger'   => $pick( 'trigger', array( 'delay', 'scroll', 'exit' ) ),
			'delay'     => isset( $in['delay'] ) ? min( 300, absint( $in['delay'] ) ) : $d['delay'],
			'scroll'    => isset( $in['scroll'] ) ? max( 5, min( 100, absint( $in['scroll'] ) ) ) : $d['scroll'],
			'position'  => $pick( 'position', array( 'left', 'right', 'top', 'bottom' ) ),
			'pages'     => $pick( 'pages', array( 'all', 'home', 'posts', 'pages', 'shop' ) ),
			'devices'   => $pick( 'devices', array( 'all', 'desktop', 'mobile' ) ),
			'logged'    => ! empty( $in['logged'] ),
			'again'     => isset( $in['again'] ) ? min( 365, absint( $in['again'] ) ) : $d['again'],
			'placement' => $pick( 'placement', array( 'shortcode', 'after_post' ) ),
			'list_id'   => $list,
			'confirm'   => ! empty( $in['confirm'] ),
			'created'   => isset( $in['created'] ) && absint( $in['created'] ) ? absint( $in['created'] ) : time(),
		);
	}

	/**
	 * Views and signups per form.
	 *
	 * @return array
	 */
	public static function stats() {
		$s = get_option( self::STATS, array() );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Adds to a counter.
	 *
	 * @param string $id  Form ID.
	 * @param string $key views or signups.
	 */
	private static function count( $id, $key ) {
		$s = self::stats();
		if ( ! isset( $s[ $id ] ) ) {
			$s[ $id ] = array(
				'views'   => 0,
				'signups' => 0,
			);
		}
		++$s[ $id ][ $key ];
		update_option( self::STATS, $s, false );
	}

	// ---------- front end ----------

	/**
	 * Whether a form belongs on the current page.
	 *
	 * @param array $f Form.
	 * @return bool
	 */
	public static function matches( array $f ) {
		if ( ! $f['logged'] && is_user_logged_in() ) {
			return false;
		}
		// Never between a shopper and their order.
		if ( function_exists( 'is_checkout' ) && ( is_checkout() || is_cart() || is_account_page() ) ) {
			return false;
		}
		switch ( $f['pages'] ) {
			case 'home':
				return is_front_page() || is_home();
			case 'posts':
				return is_singular( 'post' ) || is_home() || is_category() || is_tag();
			case 'pages':
				return is_page();
			case 'shop':
				return function_exists( 'is_woocommerce' ) && is_woocommerce();
		}
		return true;
	}

	/**
	 * Forms floating over this page.
	 *
	 * @return array
	 */
	private static function floating() {
		$out = array();
		foreach ( self::active() as $id => $f ) {
			if ( 'inline' !== $f['type'] && self::matches( $f ) ) {
				$out[ $id ] = $f;
			}
		}
		return $out;
	}

	/**
	 * Script and styles, when a form may show.
	 */
	public static function enqueue() {
		$inline = false;
		foreach ( self::active() as $f ) {
			$inline = $inline || 'inline' === $f['type'];
		}
		if ( ! $inline && ! self::floating() ) {
			return;
		}
		self::assets();
	}

	/**
	 * Registers and loads the front-end files.
	 */
	private static function assets() {
		wp_enqueue_style( 'digimail-smtp-forms', plugins_url( 'assets/forms.css', DIGIMAIL_SMTP_FILE ), array(), DIGIMAIL_SMTP_VERSION );
		wp_enqueue_script( 'digimail-smtp-forms', plugins_url( 'assets/forms.js', DIGIMAIL_SMTP_FILE ), array(), DIGIMAIL_SMTP_VERSION, array( 'in_footer' => true ) );
		wp_localize_script(
			'digimail-smtp-forms',
			'digimailForms',
			array(
				'url'   => rest_url( Rest::NS . '/subscribe' ),
				'view'  => rest_url( Rest::NS . '/form-view' ),
				'error' => __( 'Something went wrong. Please try again.', 'digimail-smtp' ),
				'email' => __( 'Please enter a valid email address.', 'digimail-smtp' ),
			)
		);
	}

	/**
	 * Popups, slide-ins and bars, hidden until their moment.
	 */
	public static function footer() {
		foreach ( self::floating() as $f ) {
			// Markup is built from escaped parts in render().
			echo self::render( $f ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * [digimail_form id="abc12345"].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => '' ), $atts, 'digimail_form' );
		$f    = self::get( sanitize_key( $atts['id'] ) );
		if ( ! $f || 'on' !== $f['status'] || ! Options::connected() ) {
			return '';
		}
		self::assets();
		$f['type'] = 'inline';
		return self::render( $f );
	}

	/**
	 * Inline forms placed after each blog post.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function after_post( $content ) {
		if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		foreach ( self::active() as $f ) {
			if ( 'inline' === $f['type'] && 'after_post' === $f['placement'] && self::matches( $f ) ) {
				$content .= self::render( $f );
			}
		}
		return $content;
	}

	/**
	 * A colour that reads on top of another.
	 *
	 * @param string $hex Background.
	 * @return string
	 */
	private static function on( $hex ) {
		return Design::is_light( $hex ) ? '#14182b' : '#ffffff';
	}

	/**
	 * The form's HTML.
	 *
	 * @param array $f       Form.
	 * @param bool  $preview Shown in the settings screen.
	 * @return string
	 */
	public static function render( array $f, $preview = false ) {
		$id     = $f['id'] ? $f['id'] : 'preview';
		$type   = $f['type'];
		$tpl    = 'bar' === $type && 'split' === $f['template'] ? 'card' : $f['template'];
		$float  = 'inline' !== $type;
		$title  = 'dmf-title-' . $id;
		$color  = $f['color'];
		$style  = '--dmf-accent:' . $color . ';--dmf-on:' . self::on( $color ) . ';';
		$data   = array(
			'data-dmf'     => $id,
			'data-type'    => $type,
			'data-trigger' => $f['trigger'],
			'data-delay'   => (string) (int) $f['delay'],
			'data-scroll'  => (string) (int) $f['scroll'],
			'data-devices' => $f['devices'],
			'data-again'   => (string) (int) $f['again'],
		);
		$attrs = '';
		foreach ( $data as $k => $v ) {
			$attrs .= ' ' . $k . '="' . esc_attr( $v ) . '"';
		}
		$classes = 'dmf dmf-' . $type . ' dmf-t-' . $tpl . ' dmf-pos-' . $f['position'] . ( $preview ? ' dmf-preview' : '' );
		$h       = '<div class="' . esc_attr( $classes ) . '"' . $attrs . ' style="' . esc_attr( $style ) . '">';
		if ( 'popup' === $type ) {
			$h .= '<div class="dmf-overlay" data-dmf-close></div>';
		}
		$role = 'popup' === $type ? ' role="dialog" aria-modal="true" aria-labelledby="' . esc_attr( $title ) . '"' : ( $float ? ' role="region" aria-labelledby="' . esc_attr( $title ) . '"' : '' );
		$h   .= '<div class="dmf-box"' . $role . '>';
		if ( $float ) {
			$h .= '<button type="button" class="dmf-close" data-dmf-close aria-label="' . esc_attr__( 'Close', 'digimail-smtp' ) . '"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button>';
		}
		if ( 'split' === $tpl && 'bar' !== $type ) {
			$h .= $f['image']
				? '<div class="dmf-media"><img src="' . esc_url( $f['image'] ) . '" alt="" loading="lazy" decoding="async"></div>'
				: '<div class="dmf-media dmf-media-empty" aria-hidden="true"><svg viewBox="0 0 64 64" width="64" height="64"><rect x="8" y="16" width="48" height="34" rx="5" fill="none" stroke="currentColor" stroke-width="3"/><path d="M10 19l22 17 22-17" fill="none" stroke="currentColor" stroke-width="3" stroke-linejoin="round"/></svg></div>';
		}
		$h .= '<div class="dmf-body">';
		if ( '' !== $f['title'] ) {
			$h .= '<p class="dmf-title" id="' . esc_attr( $title ) . '">' . esc_html( $f['title'] ) . '</p>';
		}
		if ( '' !== $f['text'] && 'bar' !== $type ) {
			$h .= '<p class="dmf-text">' . nl2br( esc_html( $f['text'] ) ) . '</p>';
		}
		$h .= '<form class="dmf-form" data-dms-guard novalidate action="#" method="post">';
		$h .= '<input type="hidden" name="f" value="' . esc_attr( $id ) . '">';
		$h .= '<div class="dmf-fields">';
		if ( $f['ask_name'] && 'bar' !== $type ) {
			$h .= '<input class="dmf-input" type="text" name="name" autocomplete="name" placeholder="' . esc_attr__( 'Your name', 'digimail-smtp' ) . '" aria-label="' . esc_attr__( 'Your name', 'digimail-smtp' ) . '">';
		}
		if ( $f['ask_phone'] && 'bar' !== $type ) {
			$h .= '<input class="dmf-input" type="tel" name="phone" autocomplete="tel" placeholder="' . esc_attr__( 'Phone (optional)', 'digimail-smtp' ) . '" aria-label="' . esc_attr__( 'Phone', 'digimail-smtp' ) . '">';
		}
		$h .= '<input class="dmf-input" type="email" name="email" required autocomplete="email" inputmode="email" placeholder="' . esc_attr( $f['email_ph'] ) . '" aria-label="' . esc_attr( $f['email_ph'] ) . '">';
		$h .= '<button class="dmf-btn" type="submit">' . esc_html( $f['button'] ) . '</button>';
		$h .= '</div>';
		if ( '' !== $f['consent'] && 'bar' !== $type ) {
			$h .= '<p class="dmf-consent">' . esc_html( $f['consent'] ) . '</p>';
		}
		$h .= '<p class="dmf-msg" role="status" aria-live="polite" data-ok="' . esc_attr( $f['confirm'] ? $f['pending'] : $f['success'] ) . '"></p>';
		$h .= '</form></div></div></div>';
		return $h;
	}

	// ---------- REST ----------

	/**
	 * Public routes for visitors' browsers.
	 */
	public static function routes() {
		register_rest_route(
			Rest::NS,
			'/subscribe',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'subscribe' ),
				// Public on purpose: visitors sign up from the site's pages. The
				// spam guard checks each submission; nothing is read back.
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			Rest::NS,
			'/form-view',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'view' ),
				// Public on purpose: counts that a form was shown. Saves one number.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * A visitor signs up.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function subscribe( WP_REST_Request $req ) {
		nocache_headers();
		$f = self::get( sanitize_key( (string) $req->get_param( 'f' ) ) );
		if ( ! $f || 'on' !== $f['status'] || ! Options::connected() ) {
			return new WP_REST_Response( array( 'ok' => false, 'message' => __( 'This form is closed.', 'digimail-smtp' ) ), 404 );
		}
		$email = sanitize_email( (string) $req->get_param( 'email' ) );
		if ( ! is_email( $email ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'message' => __( 'Please enter a valid email address.', 'digimail-smtp' ) ), 400 );
		}
		$name  = sanitize_text_field( (string) $req->get_param( 'name' ) );
		$phone = sanitize_text_field( (string) $req->get_param( 'phone' ) );
		$ok    = $f['confirm'] ? $f['pending'] : $f['success'];
		if ( Guard::enabled() ) {
			$v = Guard::check(
				'digimail',
				$f['name'],
				array(
					array( 'key' => 'email', 'type' => 'email', 'value' => $email ),
					array( 'key' => 'name', 'type' => 'text', 'value' => $name ),
					array( 'key' => 'phone', 'type' => 'tel', 'value' => $phone ),
				),
				array(
					'content' => true,
					'post'    => (array) $req->get_body_params(),
				)
			);
			if ( $v['spam'] ) {
				// Bots learn nothing; the owner can put a real person back from the guard log.
				return new WP_REST_Response( array( 'ok' => true, 'message' => $ok ), 200 );
			}
		}
		$page = esc_url_raw( (string) $req->get_param( 'page' ) );
		Contacts::add(
			$email,
			array(
				'name'    => $name,
				'phone'   => $phone,
				'source'  => 'digimail',
				'form'    => $f['name'],
				'page'    => $page && 0 === strpos( $page, home_url() ) ? $page : '',
				'list_id' => $f['list_id'],
				'confirm' => $f['confirm'],
			)
		);
		self::count( $f['id'], 'signups' );
		/**
		 * Fires after a visitor signs up with a DigiMail form.
		 *
		 * @param string $email Email.
		 * @param array  $form  Form settings.
		 */
		do_action( 'digimail_smtp_form_signup', $email, $f );
		return new WP_REST_Response( array( 'ok' => true, 'message' => $ok ), 200 );
	}

	/**
	 * A form was shown.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function view( WP_REST_Request $req ) {
		$id  = sanitize_key( (string) $req->get_param( 'f' ) );
		$all = self::all();
		if ( isset( $all[ $id ] ) ) {
			self::count( $id, 'views' );
		}
		return new WP_REST_Response( null, 204 );
	}

	// ---------- settings screen ----------

	/**
	 * Forms with their numbers, and the account's lists.
	 *
	 * @return array
	 */
	public static function screen() {
		$stats = self::stats();
		$forms = array();
		foreach ( self::all() as $id => $f ) {
			$f            = array_merge( self::defaults( $f['type'] ?? 'popup' ), $f );
			$f['views']   = isset( $stats[ $id ]['views'] ) ? (int) $stats[ $id ]['views'] : 0;
			$f['signups'] = isset( $stats[ $id ]['signups'] ) ? (int) $stats[ $id ]['signups'] : 0;
			$forms[]      = $f;
		}
		usort(
			$forms,
			static function ( $a, $b ) {
				return $b['created'] <=> $a['created'];
			}
		);
		$lists = array();
		$site  = '';
		if ( Options::connected() ) {
			$r = Api::get( '/v1/wp/lists' );
			if ( $r['ok'] ) {
				$lists = isset( $r['data']['lists'] ) ? $r['data']['lists'] : array();
				$site  = isset( $r['data']['default_name'] ) ? $r['data']['default_name'] : '';
			}
		}
		return array(
			'forms'     => $forms,
			'lists'     => $lists,
			'site_list' => $site,
			'guard'     => Guard::enabled(),
			'defaults'  => array(
				'popup'  => self::defaults( 'popup' ),
				'slide'  => self::defaults( 'slide' ),
				'bar'    => self::defaults( 'bar' ),
				'inline' => self::defaults( 'inline' ),
			),
		);
	}

	/**
	 * Saves one form.
	 *
	 * @param array $in Raw form.
	 * @return array Saved form.
	 */
	public static function save( array $in ) {
		$f   = self::clean( $in );
		$all = self::all();
		if ( ! isset( $all[ $f['id'] ] ) && count( $all ) >= self::MAX ) {
			return array();
		}
		$all[ $f['id'] ] = $f;
		update_option( self::OPTION, $all, true );
		return $f;
	}

	/**
	 * Deletes one form.
	 *
	 * @param string $id Form ID.
	 */
	public static function delete( $id ) {
		$all = self::all();
		unset( $all[ $id ] );
		update_option( self::OPTION, $all, true );
		$s = self::stats();
		unset( $s[ $id ] );
		update_option( self::STATS, $s, false );
	}

	/**
	 * The theme's body font family, with a trailing comma, or nothing.
	 *
	 * @return string
	 */
	private static function theme_font() {
		if ( ! function_exists( 'wp_get_global_styles' ) ) {
			return '';
		}
		$font = wp_get_global_styles( array( 'typography', 'fontFamily' ) );
		if ( ! is_string( $font ) || '' === $font ) {
			return '';
		}
		// "var:preset|font-family|manrope" or "var(--wp--preset--font-family--manrope)".
		if ( preg_match( '/font-family(?:\||--)([a-z0-9-]+)/', $font, $m ) ) {
			$families = wp_get_global_settings( array( 'typography', 'fontFamilies' ) );
			$font     = '';
			foreach ( is_array( $families ) ? $families : array() as $origin ) {
				foreach ( is_array( $origin ) ? $origin : array() as $fam ) {
					if ( isset( $fam['slug'], $fam['fontFamily'] ) && $fam['slug'] === $m[1] ) {
						$font = $fam['fontFamily'];
					}
				}
			}
		}
		$font = preg_replace( '/[^A-Za-z0-9 ,\'"-]/', '', (string) $font );
		return '' === trim( $font ) ? '' : rtrim( trim( $font ), ',' ) . ', ';
	}

	/**
	 * A page showing the form over a sketch of a website.
	 *
	 * @param array  $in     Raw form.
	 * @param string $device desktop or mobile.
	 * @return string HTML document.
	 */
	public static function preview( array $in, $device = 'desktop' ) {
		$f       = self::clean( $in );
		$f['id'] = 'preview';
		$css     = plugins_url( 'assets/forms.css', DIGIMAIL_SMTP_FILE ) . '?ver=' . DIGIMAIL_SMTP_VERSION;
		$js      = plugins_url( 'assets/forms.js', DIGIMAIL_SMTP_FILE ) . '?ver=' . DIGIMAIL_SMTP_VERSION;
		$site    = get_bloginfo( 'name' );
		$lines   = str_repeat( '<span class="l"></span><span class="l"></span><span class="l s"></span>', 'mobile' === $device ? 3 : 4 );
		$inline  = 'inline' === $f['type'] ? self::render( $f, true ) : '';
		$float   = 'inline' !== $f['type'] ? self::render( $f, true ) : '';
		$font    = self::theme_font() . 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';
		// phpcs:disable WordPress.WP.EnqueuedResources -- a standalone page in an iframe, not a WordPress screen.
		return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
			. '<link rel="stylesheet" href="' . esc_url( $css ) . '">'
			. '<style>body{margin:0;font-family:' . $font . ';background:#fff;color:#1e2230}header{display:flex;justify-content:space-between;align-items:center;padding:18px 28px;border-bottom:1px solid #eceef2;font-weight:700}header i{display:flex;gap:18px}header i b{width:54px;height:8px;border-radius:4px;background:#e4e7ec}main{max-width:720px;margin:0 auto;padding:36px 28px}h1{margin:0 0 18px;font-size:30px;line-height:1.2}.hero{height:170px;border-radius:12px;background:linear-gradient(135deg,#eef1f5,#e2e6ec);margin:0 0 24px}.l{display:block;height:10px;border-radius:5px;background:#eceef2;margin:0 0 12px}.l.s{width:62%;margin-bottom:26px}@media(max-width:600px){header{padding:14px 18px}header i{display:none}main{padding:24px 18px}h1{font-size:24px}}</style>'
			. '</head><body><header>' . esc_html( $site ) . '<i><b></b><b></b><b></b></i></header><main><h1>' . esc_html__( 'A page on your website', 'digimail-smtp' ) . '</h1><div class="hero"></div>' . $lines . $inline . $lines . '</main>'
			. $float
			. '<script>window.digimailForms={preview:true};</script><script src="' . esc_url( $js ) . '"></script></body></html>';
		// phpcs:enable WordPress.WP.EnqueuedResources
	}
}
