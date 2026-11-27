<?php
/**
 * Branded email design: one look (logo, colours, font, footer) for
 * WooCommerce emails and, optionally, the other plain emails WordPress sends.
 *
 * WooCommerce keeps writing the content (order table, addresses); this class
 * replaces the frame around it (email-header.php, email-footer.php and
 * email-styles.php) and adds an order summary, a progress bar and a button.
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Email design.
 */
final class Design {

	const OPTION    = 'digimail_smtp_design';
	const TEMPLATES = array( 'modern', 'minimal', 'bold' );
	const FONTS     = array(
		'sans'    => "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif",
		'serif'   => "Georgia, 'Times New Roman', Times, serif",
		'rounded' => "'Trebuchet MS', 'Lucida Grande', Verdana, Arial, sans-serif",
	);
	const SOCIALS   = array( 'facebook', 'zalo', 'tiktok', 'instagram', 'youtube' );

	/**
	 * Settings used while rendering a preview instead of the saved ones.
	 *
	 * @var array|null
	 */
	private static $draft = null;

	/**
	 * The WooCommerce email being rendered, caught from woocommerce_email_header.
	 *
	 * @var \WC_Email|null
	 */
	private static $email = null;

	/**
	 * True while reading WooCommerce's own styles.
	 *
	 * @var bool
	 */
	private static $original = false;

	/**
	 * Plain text of a WordPress email being wrapped, for the text alternative.
	 *
	 * @var string|null
	 */
	private static $alt = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_email_header', array( __CLASS__, 'capture' ), 1, 2 );
		add_filter( 'wc_get_template', array( __CLASS__, 'template' ), 20, 2 );
		add_filter( 'woocommerce_email_order_items_args', array( __CLASS__, 'item_args' ) );
		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'button' ), 20, 4 );
		add_filter( 'wp_mail', array( __CLASS__, 'wrap_wp_mail' ), 20 );
		add_action( 'phpmailer_init', array( __CLASS__, 'alt_body' ), 5 );
	}

	// ---------- settings ----------

	/**
	 * Defaults, partly read from the website.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'    => false,
			'template'   => 'modern',
			'logo'       => '',
			'logo_width' => 140,
			'color'      => '#1b2550',
			'bg'         => '#f3f4f6',
			'text'       => '#1f2937',
			'font'       => 'sans',
			'radius'     => 12,
			'company'    => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'address'    => '',
			'phone'      => '',
			'email'      => '',
			'socials'    => array_fill_keys( self::SOCIALS, '' ),
			'note'       => '',
			'woo'        => true,
			'wp'         => false,
			'tracker'    => true,
			'cta'        => true,
			'images'     => true,
		);
	}

	/**
	 * Saved settings.
	 *
	 * @return array
	 */
	public static function saved() {
		$s = get_option( self::OPTION );
		return self::clean( is_array( $s ) ? $s : array() );
	}

	/**
	 * Settings in effect (the draft while previewing).
	 *
	 * @return array
	 */
	public static function get() {
		return null !== self::$draft ? self::$draft : self::saved();
	}

	/**
	 * Saves settings.
	 *
	 * @param array $in Settings.
	 * @return array
	 */
	public static function save( array $in ) {
		$s = self::clean( $in );
		update_option( self::OPTION, $s, false );
		return $s;
	}

	/**
	 * Renders with these settings until end_draft().
	 *
	 * @param array $in Settings.
	 */
	public static function begin_draft( array $in ) {
		self::$draft = self::clean( $in );
	}

	/**
	 * Back to the saved settings.
	 */
	public static function end_draft() {
		self::$draft = null;
	}

	/**
	 * Validates settings, filling gaps with defaults.
	 *
	 * @param array $in Raw.
	 * @return array
	 */
	public static function clean( array $in ) {
		$d   = self::defaults();
		$s   = array();
		$hex = static function ( $v, $fallback ) {
			$v = sanitize_hex_color( is_string( $v ) ? trim( $v ) : '' );
			return $v ? strtolower( $v ) : $fallback;
		};
		foreach ( array( 'enabled', 'woo', 'wp', 'tracker', 'cta', 'images' ) as $k ) {
			$s[ $k ] = array_key_exists( $k, $in ) ? (bool) $in[ $k ] : $d[ $k ];
		}
		$s['template']   = isset( $in['template'] ) && in_array( $in['template'], self::TEMPLATES, true ) ? $in['template'] : $d['template'];
		$s['font']       = isset( $in['font'] ) && isset( self::FONTS[ $in['font'] ] ) ? $in['font'] : $d['font'];
		$s['logo']       = isset( $in['logo'] ) ? esc_url_raw( (string) $in['logo'], array( 'http', 'https' ) ) : $d['logo'];
		$s['logo_width'] = isset( $in['logo_width'] ) ? max( 40, min( 300, (int) $in['logo_width'] ) ) : $d['logo_width'];
		$s['radius']     = isset( $in['radius'] ) ? max( 0, min( 24, (int) $in['radius'] ) ) : $d['radius'];
		$s['color']      = $hex( $in['color'] ?? '', $d['color'] );
		$s['bg']         = $hex( $in['bg'] ?? '', $d['bg'] );
		$s['text']       = $hex( $in['text'] ?? '', $d['text'] );
		foreach ( array( 'company', 'address', 'phone' ) as $k ) {
			$s[ $k ] = isset( $in[ $k ] ) ? sanitize_text_field( (string) $in[ $k ] ) : $d[ $k ];
		}
		$s['email']   = isset( $in['email'] ) ? sanitize_email( (string) $in['email'] ) : $d['email'];
		$s['note']    = isset( $in['note'] ) ? sanitize_textarea_field( (string) $in['note'] ) : $d['note'];
		$s['socials'] = array();
		foreach ( self::SOCIALS as $k ) {
			$v                = isset( $in['socials'][ $k ] ) ? esc_url_raw( (string) $in['socials'][ $k ], array( 'http', 'https' ) ) : '';
			$s['socials'][ $k ] = $v;
		}
		return $s;
	}

	/**
	 * Logo, colour and contact details found on the website, to start from.
	 *
	 * @return array
	 */
	public static function detect() {
		$out  = array();
		$logo = get_theme_mod( 'custom_logo' );
		$url  = $logo ? wp_get_attachment_image_url( (int) $logo, 'medium' ) : '';
		if ( ! $url ) {
			$img = get_option( 'woocommerce_email_header_image' );
			$url = $img ? $img : get_site_icon_url( 256 );
		}
		if ( $url ) {
			$out['logo'] = $url;
		}
		$colors = array();
		if ( function_exists( 'wp_get_global_settings' ) ) {
			$palette = wp_get_global_settings( array( 'color', 'palette', 'theme' ) );
			foreach ( is_array( $palette ) ? $palette : array() as $p ) {
				if ( ! empty( $p['color'] ) && sanitize_hex_color( $p['color'] ) ) {
					$colors[ strtolower( (string) ( $p['slug'] ?? '' ) ) ] = strtolower( $p['color'] );
				}
			}
		}
		$base = sanitize_hex_color( (string) get_option( 'woocommerce_email_base_color' ) );
		foreach ( array( 'primary', 'accent', 'accent-1', 'secondary', 'contrast' ) as $slug ) {
			if ( isset( $colors[ $slug ] ) && ! self::is_light( $colors[ $slug ] ) ) {
				$out['color'] = $colors[ $slug ];
				break;
			}
		}
		if ( empty( $out['color'] ) && $base && '#720eec' !== strtolower( $base ) && '#7f54b3' !== strtolower( $base ) ) {
			$out['color'] = strtolower( $base );
		}
		$out['company'] = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$from           = get_option( 'woocommerce_email_from_address' );
		$out['email']   = is_email( $from ) ? $from : get_option( 'admin_email' );
		$address        = array_filter( array( get_option( 'woocommerce_store_address' ), get_option( 'woocommerce_store_city' ) ) );
		if ( $address ) {
			$out['address'] = implode( ', ', $address );
		}
		$out['palette'] = array_values( array_unique( array_filter( $colors, array( __CLASS__, 'usable_color' ) ) ) );
		return $out;
	}

	/**
	 * Whether a palette colour can carry white text.
	 *
	 * @param string $hex Colour.
	 * @return bool
	 */
	public static function usable_color( $hex ) {
		return ! self::is_light( $hex );
	}

	/**
	 * Other active plugins that also redesign WooCommerce emails.
	 *
	 * @return string[]
	 */
	public static function conflicts() {
		$known  = array(
			'yaymail/yaymail.php'                                => 'YayMail',
			'yaymail-pro/yaymail.php'                            => 'YayMail Pro',
			'kadence-woocommerce-email-designer/kadence-woocommerce-email-designer.php' => 'Kadence WooCommerce Email Designer',
			'email-template-customizer-for-woo/email-template-customizer-for-woo.php' => 'Email Template Customizer for WooCommerce',
			'decorator-woocommerce-email-customizer/decorator.php' => 'Decorator',
			'woo-email-customizer-by-villatheme/woo-email-customizer-by-villatheme.php' => 'WooCommerce Email Customizer',
			'wp-html-mail/wp-html-mail.php'                      => 'WP HTML Mail',
			'email-templates/email-templates.php'                => 'Email Templates',
		);
		$active = (array) get_option( 'active_plugins', array() );
		return array_values( array_intersect_key( $known, array_flip( $active ) ) );
	}

	// ---------- colour helpers ----------

	/**
	 * RGB of a hex colour.
	 *
	 * @param string $hex Colour.
	 * @return int[]
	 */
	private static function rgb( $hex ) {
		$h = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $h ) ) {
			$h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
		}
		$h = str_pad( substr( $h, 0, 6 ), 6, '0' );
		return array( hexdec( substr( $h, 0, 2 ) ), hexdec( substr( $h, 2, 2 ) ), hexdec( substr( $h, 4, 2 ) ) );
	}

	/**
	 * Light enough for dark text on it.
	 *
	 * @param string $hex Colour.
	 * @return bool
	 */
	public static function is_light( $hex ) {
		list( $r, $g, $b ) = self::rgb( $hex );
		return ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) > 170;
	}

	/**
	 * Mixes a colour with white (amount 0..1 of white).
	 *
	 * @param string $hex    Colour.
	 * @param float  $amount White share.
	 * @return string
	 */
	public static function tint( $hex, $amount ) {
		list( $r, $g, $b ) = self::rgb( $hex );
		$mix               = static function ( $c ) use ( $amount ) {
			return (int) round( $c + ( 255 - $c ) * $amount );
		};
		return sprintf( '#%02x%02x%02x', $mix( $r ), $mix( $g ), $mix( $b ) );
	}

	/**
	 * Text colour that reads on a background.
	 *
	 * @param string $hex Background.
	 * @return string
	 */
	public static function on( $hex ) {
		return self::is_light( $hex ) ? '#111827' : '#ffffff';
	}

	// ---------- WooCommerce ----------

	/**
	 * Whether WooCommerce emails get the design.
	 *
	 * @return bool
	 */
	public static function woo_active() {
		$s = self::get();
		return $s['enabled'] && $s['woo'] && class_exists( 'WooCommerce' );
	}

	/**
	 * Remembers which email is being rendered.
	 *
	 * @param string    $heading Heading.
	 * @param \WC_Email $email   Email.
	 */
	public static function capture( $heading, $email = null ) {
		self::$email = is_object( $email ) ? $email : null;
	}

	/**
	 * Swaps WooCommerce's email frame for ours.
	 *
	 * @param string $template Template path.
	 * @param string $name     Template name.
	 * @return string
	 */
	public static function template( $template, $name ) {
		if ( self::$original || ! self::woo_active() ) {
			return $template;
		}
		if ( in_array( $name, array( 'emails/email-header.php', 'emails/email-footer.php', 'emails/email-styles.php' ), true ) ) {
			return DIGIMAIL_SMTP_DIR . 'templates/' . $name;
		}
		return $template;
	}

	/**
	 * Product pictures in the order table.
	 *
	 * @param array $args Arguments.
	 * @return array
	 */
	public static function item_args( $args ) {
		$s = self::get();
		if ( self::woo_active() && $s['images'] ) {
			$args['show_image'] = true;
			$args['image_size'] = array( 56, 56 );
		}
		return $args;
	}

	/**
	 * The order of the email being rendered, if any.
	 *
	 * @return \WC_Order|null
	 */
	private static function order() {
		$o = self::$email && isset( self::$email->object ) ? self::$email->object : null;
		return $o instanceof \WC_Order ? $o : null;
	}

	/**
	 * Button under the order table: pay, view the order, or open it (shop staff).
	 *
	 * @param \WC_Order $order         Order.
	 * @param bool      $sent_to_admin To the shop.
	 * @param bool      $plain_text    Plain text email.
	 * @param \WC_Email $email         Email.
	 */
	public static function button( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
		$s = self::get();
		if ( $plain_text || ! self::woo_active() || ! $s['cta'] || ! $order instanceof \WC_Order ) {
			return;
		}
		// A real order, or WooCommerce's preview order (id 0).
		if ( ! $order->get_id() && ! apply_filters( 'woocommerce_is_email_preview', false ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's filter.
			return;
		}
		if ( $sent_to_admin ) {
			$label = __( 'Open the order', 'digimail-smtp' );
			$url   = $order->get_edit_order_url();
		} elseif ( $order->needs_payment() ) {
			$label = __( 'Pay for this order', 'digimail-smtp' );
			$url   = $order->get_checkout_payment_url();
		} else {
			$label = __( 'View your order', 'digimail-smtp' );
			$url   = $order->get_customer_id() ? $order->get_view_order_url() : $order->get_checkout_order_received_url();
		}
		echo self::cta( $label, $url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_url / esc_html.
	}

	/**
	 * A button that works in Outlook too.
	 *
	 * @param string $label Text.
	 * @param string $url   Link.
	 * @param string $align left|center.
	 * @return string
	 */
	public static function cta( $label, $url, $align = 'left' ) {
		$s  = self::get();
		$fg = self::on( $s['color'] );
		$r  = min( 10, (int) $s['radius'] );
		return '<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" class="dm-cta-wrap" style="margin:28px 0 24px"><tr><td align="' . esc_attr( $align ) . '" style="padding:0;border:0">'
			. '<table role="presentation" border="0" cellpadding="0" cellspacing="0" class="dm-cta"><tr><td bgcolor="' . esc_attr( $s['color'] ) . '" style="padding:0;border:0;border-radius:' . $r . 'px;background:' . esc_attr( $s['color'] ) . '">'
			. '<a href="' . esc_url( $url ) . '" target="_blank" style="display:inline-block;padding:14px 28px;font-family:' . esc_attr( self::FONTS[ $s['font'] ] ) . ';font-size:15px;font-weight:600;line-height:1;color:' . esc_attr( $fg ) . ';text-decoration:none;border-radius:' . $r . 'px">' . esc_html( $label ) . '</a>'
			. '</td></tr></table></td></tr></table>';
	}

	/**
	 * WooCommerce's own styles followed by ours.
	 *
	 * @return string
	 */
	public static function css() {
		self::$original = true;
		$woo            = function_exists( 'wc_get_template_html' ) ? wc_get_template_html( 'emails/email-styles.php' ) : '';
		self::$original = false;
		$s              = self::get();
		$font           = self::FONTS[ $s['font'] ];
		$muted          = self::tint( $s['text'], 0.4 );
		$line           = self::tint( $s['text'], 0.88 );
		$soft           = self::tint( $s['color'], 0.94 );
		$css            = "
body, #outer_wrapper { background-color: {$s['bg']}; }
#body_content_inner, #body_content_inner p, #body_content table td, #body_content table th, .td, .address, .text, .font-family { color: {$s['text']}; font-family: {$font}; }
#body_content { background-color: transparent; }
#body_content_inner { font-size: 15px; line-height: 1.6; }
#body_content p { margin: 0 0 14px; }
h1, h2, h3, .email-order-detail-heading { color: {$s['text']}; font-family: {$font}; }
h2 { font-size: 17px; font-weight: 700; margin: 28px 0 12px; line-height: 1.35; }
h3 { font-size: 15px; font-weight: 600; }
h2.email-order-detail-heading span { color: {$muted}; font-size: 13px; font-weight: 400; }
a, .link, #body_content a { color: {$s['color']}; }
.td { border-color: {$line}; }
table.td, #body_content table.email-order-details { border: 0; border-collapse: collapse; }
#body_content table.td th, #body_content table.td td { border: 0; border-bottom: 1px solid {$line}; padding: 12px 6px; font-size: 14px; }
#body_content table.td thead th { color: {$muted}; font-size: 12px; font-weight: 600; text-transform: none; padding-top: 0; }
#body_content table.td tr.order-totals th, #body_content table.td tr.order-totals td { border-bottom: 0; padding-top: 6px; padding-bottom: 6px; }
#body_content table.td tr.order-totals-total th, #body_content table.td tr.order-totals-total td { font-size: 17px; font-weight: 700; border-top: 1px solid {$line}; padding-top: 14px; }
#body_content table.dm-cta td, #body_content table.dm-cta-wrap td { padding: 0; border: 0; }
#body_content td img, .email-order-item-thumbnail img { border-radius: 8px; }
.order-item-data h3, .wc-product-name { font-size: 14px; font-weight: 600; margin: 0; }
ul.wc-item-meta, .email-order-item-meta { color: {$muted}; font-size: 13px; }
hr { border: 0; border-top: 1px solid {$line}; margin: 8px 0; }
.address { border: 1px solid {$line}; border-radius: 10px; padding: 14px 16px; background: {$soft}; font-style: normal; }
#addresses td { padding: 0 6px 0 0; }
.email-additional-content, .email-additional-content p { color: {$muted}; font-size: 14px; text-align: left; }
#body_content table td td.email-additional-content, #body_content table td.email-additional-content { padding: 16px 0 0; }
.button, a.button { color: {$s['color']}; }
";
		return $woo . $css;
	}

	// ---------- the frame ----------

	/**
	 * Logo, or the shop name in bold.
	 *
	 * @param string $color Text colour when there is no logo.
	 * @param string $align left|center.
	 * @return string
	 */
	private static function logo( $color, $align = 'left' ) {
		$s    = self::get();
		$name = '' !== $s['company'] ? $s['company'] : get_bloginfo( 'name' );
		$home = home_url( '/' );
		if ( $s['logo'] ) {
			$img = '<img src="' . esc_url( $s['logo'] ) . '" alt="' . esc_attr( $name ) . '" width="' . (int) $s['logo_width'] . '" style="display:block;width:' . (int) $s['logo_width'] . 'px;max-width:100%;height:auto;border:0;' . ( 'center' === $align ? 'margin:0 auto;' : '' ) . '">';
		} else {
			$img = '<span style="font-size:20px;font-weight:700;letter-spacing:-0.2px;color:' . esc_attr( $color ) . '">' . esc_html( $name ) . '</span>';
		}
		return '<a href="' . esc_url( $home ) . '" target="_blank" style="text-decoration:none;display:inline-block">' . $img . '</a>';
	}

	/**
	 * Order number, date and status under the heading.
	 *
	 * @param \WC_Order $order Order.
	 * @return string
	 */
	private static function order_meta( $order ) {
		$s      = self::get();
		$muted  = self::tint( $s['text'], 0.4 );
		$date   = $order->get_date_created() ? wc_format_datetime( $order->get_date_created() ) : '';
		$status = wc_get_order_status_name( $order->get_status() );
		$tone   = in_array( $order->get_status(), array( 'cancelled', 'failed', 'refunded' ), true ) ? array( '#fde8e8', '#9b1c1c' ) : array( self::tint( $s['color'], 0.9 ), self::is_light( self::tint( $s['color'], 0.9 ) ) ? self::darken( $s['color'] ) : '#ffffff' );
		/* translators: %s: order number. */
		$number = sprintf( __( 'Order #%s', 'digimail-smtp' ), $order->get_order_number() );
		return '<p style="margin:10px 0 0;font-family:' . esc_attr( self::FONTS[ $s['font'] ] ) . ';font-size:14px;line-height:1.5;color:' . esc_attr( $muted ) . '">'
			. '<span style="font-weight:600;color:' . esc_attr( $s['text'] ) . '">' . esc_html( $number ) . '</span>'
			. ( $date ? ' &nbsp;·&nbsp; ' . esc_html( $date ) : '' )
			. ' &nbsp;<span style="display:inline-block;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:600;background:' . esc_attr( $tone[0] ) . ';color:' . esc_attr( $tone[1] ) . '">' . esc_html( $status ) . '</span></p>';
	}

	/**
	 * A colour dark enough for text on its own tint.
	 *
	 * @param string $hex Colour.
	 * @return string
	 */
	private static function darken( $hex ) {
		list( $r, $g, $b ) = self::rgb( $hex );
		$f                 = self::is_light( $hex ) ? 0.45 : 1;
		return sprintf( '#%02x%02x%02x', (int) ( $r * $f ), (int) ( $g * $f ), (int) ( $b * $f ) );
	}

	/**
	 * Progress bar: placed → processing → completed.
	 *
	 * @param string $email_id WooCommerce email id.
	 * @return string
	 */
	private static function tracker( $email_id ) {
		$steps = array(
			'customer_on_hold_order'    => 1,
			'customer_processing_order' => 2,
			'customer_completed_order'  => 3,
		);
		if ( ! isset( $steps[ $email_id ] ) ) {
			return '';
		}
		$at     = $steps[ $email_id ];
		$s      = self::get();
		$muted  = self::tint( $s['text'], 0.45 );
		$off    = self::tint( $s['text'], 0.88 );
		$labels = array(
			1 => 1 === $at ? __( 'Awaiting confirmation', 'digimail-smtp' ) : __( 'Order placed', 'digimail-smtp' ),
			2 => __( 'Processing', 'digimail-smtp' ),
			3 => __( 'Completed', 'digimail-smtp' ),
		);
		$html = '<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" class="dm-tracker" style="margin:22px 0 0"><tr>';
		foreach ( $labels as $i => $label ) {
			$done  = $i <= $at;
			$html .= '<td width="33%" valign="top" style="padding:0 ' . ( 3 === $i ? '0' : '4px' ) . ' 0 ' . ( 1 === $i ? '0' : '4px' ) . '">'
				. '<div style="height:6px;border-radius:3px;background:' . esc_attr( $done ? $s['color'] : $off ) . ';font-size:0;line-height:0">&nbsp;</div>'
				. '<div style="margin-top:8px;font-family:' . esc_attr( self::FONTS[ $s['font'] ] ) . ';font-size:12px;line-height:1.3;font-weight:' . ( $i === $at ? '700' : '500' ) . ';color:' . esc_attr( $done ? $s['text'] : $muted ) . '">' . esc_html( $label ) . '</div></td>';
		}
		return $html . '</tr></table>';
	}

	/**
	 * Hidden text shown next to the subject in the inbox.
	 *
	 * @param string $heading Heading.
	 * @return string
	 */
	private static function preheader( $heading ) {
		$order = self::order();
		$text  = $heading;
		if ( $order ) {
			$parts = array(
				/* translators: %s: order number. */
				sprintf( __( 'Order #%s', 'digimail-smtp' ), $order->get_order_number() ),
				wp_strip_all_tags( html_entity_decode( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ), ENT_QUOTES, 'UTF-8' ) ),
				wc_get_order_status_name( $order->get_status() ),
			);
			$text = implode( ' · ', $parts );
		}
		return '<div class="dm-preheader" style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all">' . esc_html( $text ) . str_repeat( '&#8204;&nbsp;', 60 ) . '</div>';
	}

	/**
	 * Top of the email, up to where the content starts.
	 *
	 * @param string $heading Heading.
	 * @param string $title   Document title.
	 * @return string
	 */
	public static function open( $heading, $title = '' ) {
		$s        = self::get();
		$font     = self::FONTS[ $s['font'] ];
		$r        = (int) $s['radius'];
		$tpl      = $s['template'];
		$order    = self::order();
		$email_id = self::$email && isset( self::$email->id ) ? self::$email->id : '';
		$card_bg  = '#ffffff';
		$on_brand = self::on( $s['color'] );
		$bg       = 'minimal' === $tpl ? '#ffffff' : $s['bg'];
		$title    = '' !== $title ? $title : $heading;
		$align    = 'minimal' === $tpl ? 'center' : 'left';

		$h1_color = 'bold' === $tpl ? $on_brand : $s['text'];
		$h1       = '<h1 style="margin:0;font-family:' . esc_attr( $font ) . ';font-size:26px;line-height:1.25;font-weight:700;letter-spacing:-0.3px;color:' . esc_attr( $h1_color ) . ';text-align:' . $align . '">' . esc_html( $heading ) . '</h1>';

		$meta    = $order ? self::order_meta( $order ) : '';
		$tracker = $order && $s['tracker'] ? self::tracker( $email_id ) : '';

		ob_start();
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<title><?php echo esc_html( $title ); ?></title>
<style>
@media only screen and (max-width: 620px) {
	.dm-container { width: 100% !important; }
	.dm-pad { padding-left: 22px !important; padding-right: 22px !important; }
	.dm-outer { padding: 12px 8px !important; }
	h1 { font-size: 22px !important; }
	.dm-cta, .dm-cta td { width: 100% !important; }
	.dm-cta a { display: block !important; text-align: center !important; }
	body #body_content_inner, body #body_content_inner p { font-size: 15px !important; }
}
@media (prefers-color-scheme: dark) {
	body, .dm-bg { background-color: #0f1115 !important; }
	.dm-card { background-color: #1a1d23 !important; border-color: #2a2e36 !important; }
	.dm-card h1, .dm-card h2, .dm-card h3, .dm-card p, .dm-card td, .dm-card th, .dm-card span, .dm-card div { color: #e5e7eb !important; }
	.dm-foot, .dm-foot p, .dm-foot a { color: #9ca3af !important; }
	.address { background-color: #22262e !important; border-color: #2a2e36 !important; }
}
</style>
</head>
<body class="dm-bg" style="margin:0;padding:0;background-color:<?php echo esc_attr( $bg ); ?>;font-family:<?php echo esc_attr( $font ); ?>;-webkit-text-size-adjust:100%">
		<?php
		echo self::preheader( $heading ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		?>
<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" id="outer_wrapper" class="dm-bg" bgcolor="<?php echo esc_attr( $bg ); ?>" style="background-color:<?php echo esc_attr( $bg ); ?>">
<tr><td align="center" class="dm-outer" style="padding:32px 12px;font-family:<?php echo esc_attr( $font ); ?>">
<table role="presentation" width="600" border="0" cellpadding="0" cellspacing="0" class="dm-container" style="width:600px;max-width:600px">
		<?php if ( 'modern' === $tpl ) : ?>
<tr><td style="padding:4px 4px 20px;font-family:<?php echo esc_attr( $font ); ?>" align="left"><?php echo self::logo( $s['text'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td></tr>
		<?php endif; ?>
<tr><td class="dm-card" bgcolor="<?php echo esc_attr( $card_bg ); ?>" style="background-color:<?php echo esc_attr( $card_bg ); ?>;border-radius:<?php echo (int) $r; ?>px;<?php echo 'modern' === $tpl ? 'border-top:4px solid ' . esc_attr( $s['color'] ) . ';box-shadow:0 1px 3px rgba(16,24,40,0.06);' : ''; ?><?php echo 'minimal' === $tpl ? 'border:1px solid ' . esc_attr( self::tint( $s['text'], 0.9 ) ) . ';' : ''; ?>overflow:hidden;font-family:<?php echo esc_attr( $font ); ?>">
<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="font-family:<?php echo esc_attr( $font ); ?>">
		<?php if ( 'bold' === $tpl ) : ?>
<tr><td class="dm-pad" bgcolor="<?php echo esc_attr( $s['color'] ); ?>" style="background-color:<?php echo esc_attr( $s['color'] ); ?>;font-family:<?php echo esc_attr( $font ); ?>;padding:28px 40px 30px;border-radius:<?php echo (int) $r; ?>px <?php echo (int) $r; ?>px 0 0">
			<?php echo self::logo( $on_brand ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<div style="height:26px;line-height:26px;font-size:0">&nbsp;</div>
			<?php echo $h1; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</td></tr>
<tr><td class="dm-pad" style="font-family:<?php echo esc_attr( $font ); ?>;padding:<?php echo $meta || $tracker ? '22px' : '8px'; ?> 40px 0"><?php echo $meta . $tracker; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td></tr>
		<?php else : ?>
<tr><td class="dm-pad" style="font-family:<?php echo esc_attr( $font ); ?>;padding:<?php echo 'minimal' === $tpl ? '36px' : '34px'; ?> 40px 0" align="<?php echo esc_attr( $align ); ?>">
			<?php if ( 'minimal' === $tpl ) : ?>
				<?php echo self::logo( $s['text'], 'center' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<div style="height:28px;line-height:28px;font-size:0">&nbsp;</div>
			<?php endif; ?>
			<?php echo $h1 . $meta . $tracker; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</td></tr>
		<?php endif; ?>
<tr><td id="body_content" class="dm-pad" style="padding:26px 40px 36px;font-family:<?php echo esc_attr( $font ); ?>">
<div id="body_content_inner" style="font-family:<?php echo esc_attr( $font ); ?>;font-size:15px;line-height:1.6;color:<?php echo esc_attr( $s['text'] ); ?>">
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Bottom of the email: company details, links and the note.
	 *
	 * @return string
	 */
	public static function close() {
		$s     = self::get();
		$muted = self::tint( $s['text'], 0.45 );
		$font  = self::FONTS[ $s['font'] ];
		$names = array(
			'facebook'  => 'Facebook',
			'zalo'      => 'Zalo',
			'tiktok'    => 'TikTok',
			'instagram' => 'Instagram',
			'youtube'   => 'YouTube',
		);
		$links = array();
		foreach ( $s['socials'] as $k => $url ) {
			if ( $url ) {
				$links[] = '<a href="' . esc_url( $url ) . '" target="_blank" style="display:inline-block;margin:0 3px 6px;padding:6px 12px;border:1px solid ' . esc_attr( self::tint( $s['text'], 0.85 ) ) . ';border-radius:999px;font-size:12px;font-weight:600;color:' . esc_attr( $s['text'] ) . ';text-decoration:none">' . esc_html( $names[ $k ] ) . '</a>';
			}
		}
		$contact = array();
		if ( $s['phone'] ) {
			$contact[] = '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $s['phone'] ) ) . '" style="color:' . esc_attr( $muted ) . ';text-decoration:none">' . esc_html( $s['phone'] ) . '</a>';
		}
		if ( $s['email'] ) {
			$contact[] = '<a href="mailto:' . esc_attr( $s['email'] ) . '" style="color:' . esc_attr( $muted ) . ';text-decoration:none">' . esc_html( $s['email'] ) . '</a>';
		}
		$contact[] = '<a href="' . esc_url( home_url( '/' ) ) . '" target="_blank" style="color:' . esc_attr( $muted ) . ';text-decoration:none">' . esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ) . '</a>';
		ob_start();
		?>
</div>
</td></tr>
</table>
</td></tr>
<tr><td class="dm-foot" align="center" style="padding:26px 16px 8px;font-family:<?php echo esc_attr( $font ); ?>;font-size:12px;line-height:1.7;color:<?php echo esc_attr( $muted ); ?>">
		<?php if ( $links ) : ?>
<p style="margin:0 0 10px"><?php echo implode( '', $links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
		<?php endif; ?>
		<?php if ( $s['company'] ) : ?>
<p style="margin:0;font-weight:600;color:<?php echo esc_attr( $s['text'] ); ?>"><?php echo esc_html( $s['company'] ); ?></p>
		<?php endif; ?>
		<?php if ( $s['address'] ) : ?>
<p style="margin:0"><?php echo esc_html( $s['address'] ); ?></p>
		<?php endif; ?>
<p style="margin:0"><?php echo implode( ' &nbsp;·&nbsp; ', $contact ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
		<?php if ( $s['note'] ) : ?>
<p style="margin:12px 0 0"><?php echo nl2br( esc_html( $s['note'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
		<?php endif; ?>
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
		<?php
		return (string) ob_get_clean();
	}

	// ---------- other WordPress emails ----------

	/**
	 * Whether a wp_mail() call is plain text.
	 *
	 * @param array $args wp_mail arguments.
	 * @return bool
	 */
	private static function is_plain( array $args ) {
		$headers = $args['headers'] ?? array();
		$headers = is_array( $headers ) ? implode( "\n", $headers ) : (string) $headers;
		if ( preg_match( '/content-type:\s*text\/html/i', $headers ) ) {
			return false;
		}
		if ( 'text/html' === apply_filters( 'wp_mail_content_type', 'text/plain' ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
			return false;
		}
		return ! preg_match( '/<(html|body|table|div|p|br)[\s>\/]/i', (string) $args['message'] );
	}

	/**
	 * A plain text email in the design.
	 *
	 * @param string $subject Subject (the heading).
	 * @param string $text    Plain text.
	 * @return string
	 */
	public static function wrap( $subject, $text ) {
		$text = preg_replace( '/<(https?:\/\/[^>\s]+)>/', '$1', (string) $text );
		$html = wpautop( make_clickable( esc_html( trim( $text ) ) ) );
		// Links in WordPress's own emails are long: let them break.
		$html = str_replace( '<a href=', '<a style="color:' . esc_attr( self::get()['color'] ) . ';word-break:break-all" href=', $html );
		self::$email = null;
		return self::open( $subject ) . $html . self::close();
	}

	/**
	 * Wraps plain text WordPress emails (password resets, form notifications…).
	 *
	 * @param array $args wp_mail arguments.
	 * @return array
	 */
	public static function wrap_wp_mail( $args ) {
		$s = self::get();
		if ( ! $s['enabled'] || ! $s['wp'] || ! is_array( $args ) || empty( $args['message'] ) || ! self::is_plain( $args ) ) {
			return $args;
		}
		$subject  = wp_specialchars_decode( (string) ( $args['subject'] ?? '' ), ENT_QUOTES );
		self::$alt = (string) $args['message'];
		$args['message'] = self::wrap( preg_replace( '/^\[[^\]]+\]\s*/', '', $subject ), $args['message'] );
		$headers         = $args['headers'] ?? array();
		if ( ! is_array( $headers ) ) {
			$headers = '' === trim( (string) $headers ) ? array() : explode( "\n", str_replace( "\r\n", "\n", (string) $headers ) );
		}
		$headers         = array_filter( $headers, static function ( $h ) {
			return ! preg_match( '/^content-type:/i', (string) $h );
		} );
		$headers[]       = 'Content-Type: text/html; charset=UTF-8';
		$args['headers'] = array_values( $headers );
		return $args;
	}

	/**
	 * Keeps the original text as the plain alternative of a wrapped email.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailer Mailer.
	 */
	public static function alt_body( $mailer ) {
		if ( null !== self::$alt ) {
			$mailer->AltBody = self::$alt; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			self::$alt       = null;
		}
	}

	// ---------- preview ----------

	/**
	 * Emails that can be previewed: WooCommerce's, then a WordPress one.
	 *
	 * @return array[]
	 */
	public static function types() {
		$out = array();
		if ( class_exists( 'WooCommerce' ) && function_exists( 'WC' ) ) {
			foreach ( WC()->mailer()->get_emails() as $class => $email ) {
				if ( ! $email instanceof \WC_Email || ( method_exists( $email, 'is_enabled' ) && ! $email->is_enabled() && ! in_array( $email->id, array( 'customer_on_hold_order', 'customer_processing_order', 'customer_completed_order', 'new_order' ), true ) ) ) {
					continue;
				}
				$out[] = array(
					'id'       => get_class( $email ),
					'title'    => wp_strip_all_tags( $email->get_title() ),
					'customer' => $email->is_customer_email(),
				);
			}
		}
		$out[] = array(
			'id'       => 'wp_password_reset',
			'title'    => __( 'WordPress: password reset', 'digimail-smtp' ),
			'customer' => true,
		);
		return $out;
	}

	/**
	 * Renders one email with the given settings.
	 *
	 * @param string $type     Type id.
	 * @param array  $settings Settings (draft).
	 * @return array{html: string, subject: string}|\WP_Error
	 */
	public static function preview( $type, array $settings ) {
		self::begin_draft( $settings );
		try {
			if ( 'wp_password_reset' === $type ) {
				$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
				/* translators: %s: site name. */
				$subject = sprintf( __( '[%s] Password Reset', 'digimail-smtp' ), $site );
				$text    = __( 'Someone has requested a password reset for the following account:', 'digimail-smtp' ) . "\n\n"
					/* translators: %s: site name. */
					. sprintf( __( 'Site Name: %s', 'digimail-smtp' ), $site ) . "\n\n"
					/* translators: %s: user name. */
					. sprintf( __( 'Username: %s', 'digimail-smtp' ), 'emma' ) . "\n\n"
					. __( 'If this was a mistake, ignore this email and nothing will happen.', 'digimail-smtp' ) . "\n\n"
					. __( 'To reset your password, visit the following address:', 'digimail-smtp' ) . "\n\n"
					. '<' . wp_login_url() . '?action=rp&key=abc123&login=emma>' . "\n";
				$s = self::get();
				if ( ! $s['enabled'] || ! $s['wp'] ) {
					return array(
						'html'    => '<pre style="font-family:monospace;white-space:pre-wrap;padding:24px;margin:0">' . esc_html( $text ) . '</pre>',
						'subject' => $subject,
					);
				}
				return array(
					'html'    => self::wrap( preg_replace( '/^\[[^\]]+\]\s*/', '', $subject ), $text ),
					'subject' => $subject,
				);
			}
			if ( ! class_exists( 'WooCommerce' ) ) {
				return new \WP_Error( 'no_woocommerce', __( 'WooCommerce is not active on this website.', 'digimail-smtp' ) );
			}
			$preview_class = 'Automattic\\WooCommerce\\Internal\\Admin\\EmailPreview\\EmailPreview';
			if ( class_exists( $preview_class ) && function_exists( 'wc_get_container' ) ) {
				$p = wc_get_container()->get( $preview_class );
				$p->set_email_type( $type );
				$html    = $p->render();
				$subject = $p->get_subject();
				self::$email = null;
				return array(
					'html'    => $html,
					'subject' => $subject,
				);
			}
			return self::preview_with_order( $type );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'preview_failed', $e->getMessage() );
		} finally {
			self::end_draft();
		}
	}

	/**
	 * Older WooCommerce: preview with the latest real order.
	 *
	 * @param string $type Email class.
	 * @return array|\WP_Error
	 */
	private static function preview_with_order( $type ) {
		$emails = WC()->mailer()->get_emails();
		$email  = $emails[ $type ] ?? null;
		$orders = wc_get_orders(
			array(
				'limit'   => 1,
				'orderby' => 'date',
				'order'   => 'DESC',
			)
		);
		if ( ! $email || ! $orders ) {
			return new \WP_Error( 'no_order', __( 'Place a test order first: this version of WooCommerce previews emails with a real order.', 'digimail-smtp' ) );
		}
		$email->object = $orders[0];
		if ( isset( $email->placeholders ) ) {
			$email->placeholders['{order_number}'] = $orders[0]->get_order_number();
			$email->placeholders['{order_date}']   = wc_format_datetime( $orders[0]->get_date_created() );
		}
		$html = $email->style_inline( $email->get_content_html() );
		return array(
			'html'    => $html,
			'subject' => $email->get_subject(),
		);
	}
}
