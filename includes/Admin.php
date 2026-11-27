<?php
/**
 * Admin screen, notices and plugin links.
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

defined( 'ABSPATH' ) || exit;

/**
 * wp-admin integration.
 */
final class Admin {

	const PAGE = 'digimail-smtp';

	/**
	 * Other plugins that also take over wp_mail().
	 */
	const CONFLICTS = array(
		'wp-mail-smtp/wp_mail_smtp.php'                       => 'WP Mail SMTP',
		'wp-mail-smtp-pro/wp_mail_smtp.php'                   => 'WP Mail SMTP Pro',
		'easy-wp-smtp/easy-wp-smtp.php'                       => 'Easy WP SMTP',
		'post-smtp/postman-smtp.php'                          => 'Post SMTP',
		'fluent-smtp/fluent-smtp.php'                         => 'FluentSMTP',
		'smtp-mailer/main.php'                                => 'SMTP Mailer',
		'wp-smtp/wp-smtp.php'                                 => 'WP SMTP',
		'gmail-smtp/main.php'                                 => 'Gmail SMTP',
		'mailgun/mailgun.php'                                 => 'Mailgun',
		'sendgrid-email-delivery-simplified/wpsendgrid.php'   => 'SendGrid',
		'digimail/digimail.php'                               => 'DigiMail (old version)',
	);

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_return' ) );
		add_action( 'admin_init', array( __CLASS__, 'welcome_redirect' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( DIGIMAIL_SMTP_FILE ), array( __CLASS__, 'links' ) );
	}

	/**
	 * Active plugins that conflict.
	 *
	 * @return array<int, array{file:string,name:string}>
	 */
	public static function conflicts() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$out = array();
		foreach ( self::CONFLICTS as $file => $name ) {
			if ( in_array( $file, $active, true ) ) {
				$out[] = array(
					'file' => $file,
					'name' => $name,
				);
			}
		}
		return $out;
	}

	/**
	 * Menu entry.
	 */
	public static function menu() {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#a7aaad" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="3"/><path d="m22 7-10 6L2 7"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		add_menu_page(
			__( 'DigiMail SMTP', 'digimail-smtp' ),
			__( 'DigiMail SMTP', 'digimail-smtp' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' ),
			$icon,
			81
		);
	}

	/**
	 * Container for the React app.
	 */
	public static function render() {
		echo '<div class="wrap dms-wrap"><h1 class="screen-reader-text">' . esc_html__( 'DigiMail SMTP', 'digimail-smtp' ) . '</h1><div id="digimail-smtp-app"><p class="dms-loading">' . esc_html__( 'Loading…', 'digimail-smtp' ) . '</p></div></div>';
	}

	/**
	 * Script and styles on our page only.
	 *
	 * @param string $hook Screen.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::PAGE !== $hook ) {
			return;
		}
		$asset_file = DIGIMAIL_SMTP_DIR . 'build/index.asset.php';
		$asset      = file_exists( $asset_file ) ? require $asset_file : array(
			'dependencies' => array( 'wp-element', 'wp-api-fetch', 'wp-i18n' ),
			'version'      => DIGIMAIL_SMTP_VERSION,
		);
		wp_enqueue_media();
		wp_enqueue_script( 'digimail-smtp', DIGIMAIL_SMTP_URL . 'build/index.js', $asset['dependencies'], $asset['version'], true );
		wp_enqueue_style( 'digimail-smtp', DIGIMAIL_SMTP_URL . 'build/style-index.css', array(), $asset['version'] );
		wp_set_script_translations( 'digimail-smtp', 'digimail-smtp', DIGIMAIL_SMTP_DIR . 'languages' );
		$flash = get_transient( 'digimail_smtp_flash_' . get_current_user_id() );
		delete_transient( 'digimail_smtp_flash_' . get_current_user_id() );
		wp_add_inline_script(
			'digimail-smtp',
			'window.digimailSmtp = ' . wp_json_encode(
				array(
					'flash'   => $flash ? $flash : null,
					'logo'    => DIGIMAIL_SMTP_URL . 'assets/logo.svg',
					'version' => DIGIMAIL_SMTP_VERSION,
					'locale'  => str_replace( '_', '-', get_user_locale() ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Back from the approval page on digimail.vn.
	 */
	public static function handle_return() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- PKCE state is checked instead.
		if ( ! isset( $_GET['page'], $_GET['digimail_code'] ) || self::PAGE !== $_GET['page'] || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$code  = sanitize_text_field( wp_unslash( $_GET['digimail_code'] ) );
		$state = isset( $_GET['digimail_state'] ) ? sanitize_text_field( wp_unslash( $_GET['digimail_state'] ) ) : '';
		// phpcs:enable
		$r = Connect::finish_approval( $code, $state );
		set_transient(
			'digimail_smtp_flash_' . get_current_user_id(),
			true === $r ? array( 'ok' => true, 'message' => __( 'This website is now connected to your DigiMail account.', 'digimail-smtp' ) ) : array( 'ok' => false, 'message' => $r ),
			60
		);
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * After activation, open the setup screen once.
	 */
	public static function welcome_redirect() {
		if ( ! get_transient( 'digimail_smtp_welcome' ) ) {
			return;
		}
		delete_transient( 'digimail_smtp_welcome' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || Options::connected() ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * Notices outside our screen.
	 */
	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && 'toplevel_page_' . self::PAGE === $screen->id ) {
			return;
		}
		$url = esc_url( admin_url( 'admin.php?page=' . self::PAGE ) );
		if ( get_option( 'digimail_smtp_revoked' ) ) {
			echo '<div class="notice notice-error"><p><strong>DigiMail SMTP:</strong> ' . esc_html__( 'This website was disconnected on digimail.vn, so email is not going through DigiMail.', 'digimail-smtp' ) . ' <a href="' . $url . '">' . esc_html__( 'Reconnect', 'digimail-smtp' ) . '</a></p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}
		if ( ! Options::connected() ) {
			if ( $screen && in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
				echo '<div class="notice notice-warning"><p><strong>DigiMail SMTP:</strong> ' . esc_html__( 'Enter your email and this website can send email right away, no SMTP setup.', 'digimail-smtp' ) . ' <a class="button button-primary" style="margin-left:6px" href="' . $url . '">' . esc_html__( 'Get started', 'digimail-smtp' ) . '</a></p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			return;
		}
		$conflicts = self::conflicts();
		if ( $conflicts && $screen && in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
			echo '<div class="notice notice-warning"><p><strong>DigiMail SMTP:</strong> ' . esc_html(
				sprintf(
					/* translators: %s: plugin names. */
					__( '%s is also active. Two plugins sending email get in each other’s way; deactivate the other one.', 'digimail-smtp' ),
					implode( ', ', wp_list_pluck( $conflicts, 'name' ) )
				)
			) . '</p></div>';
		}
		$status  = Options::status();
		$billing = isset( $status['links']['billing'] ) ? esc_url( $status['links']['billing'] ) : $url;
		$hit     = get_option( 'digimail_smtp_limit_hit' );
		$hit     = is_array( $hit ) && $hit['at'] > time() - DAY_IN_SECONDS;
		$failed  = Queue::count( 'failed' );
		$fail    = get_option( 'digimail_smtp_last_failure' );
		if ( $failed > 0 && is_array( $fail ) && $fail['at'] > time() - DAY_IN_SECONDS ) {
			echo '<div class="notice notice-error"><p><strong>DigiMail SMTP:</strong> ' . esc_html(
				sprintf(
					/* translators: 1: count, 2: error. */
					_n( '%1$d email was not sent. Last error: %2$s', '%1$d emails were not sent. Last error: %2$s', $failed, 'digimail-smtp' ),
					$failed,
					$fail['error']
				)
			) . ' <a href="' . $url . '#logs">' . esc_html__( 'View and resend', 'digimail-smtp' ) . '</a>' . ( $hit ? ' · <a href="' . $billing . '" target="_blank" rel="noopener">' . esc_html__( 'Upgrade your plan', 'digimail-smtp' ) . '</a>' : '' ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}
		// Most of the month's emails used: say so before they run out. Only on
		// the Dashboard and Plugins screens; it goes away by itself next month.
		$acc = isset( $status['account'] ) && is_array( $status['account'] ) ? $status['account'] : array();
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || empty( $acc['monthly_limit'] ) || ! isset( $acc['sent_month'] ) ) {
			return;
		}
		$fresh = isset( $status['fetched_at'] ) && $status['fetched_at'] > time() - 2 * DAY_IN_SECONDS
			&& wp_date( 'Y-m', (int) $status['fetched_at'], new \DateTimeZone( 'Asia/Ho_Chi_Minh' ) ) === wp_date( 'Y-m', null, new \DateTimeZone( 'Asia/Ho_Chi_Minh' ) );
		$used  = (int) $acc['sent_month'];
		$limit = (int) $acc['monthly_limit'];
		if ( $fresh && $used * 100 >= $limit * 80 ) {
			if ( $used >= $limit ) {
				/* translators: 1: emails sent, 2: monthly limit. */
				$text = __( 'Your DigiMail account has used all %2$s emails for this month (%1$s sent). New emails will not go through DigiMail until next month or until you upgrade.', 'digimail-smtp' );
			} else {
				/* translators: 1: emails sent, 2: monthly limit. */
				$text = __( 'Your DigiMail account has sent %1$s of its %2$s emails this month. When the limit is reached, emails stop going through DigiMail until next month.', 'digimail-smtp' );
			}
			echo '<div class="notice notice-warning"><p><strong>DigiMail SMTP:</strong> ' . esc_html( sprintf( $text, number_format_i18n( $used ), number_format_i18n( $limit ) ) ) . ' <a href="' . $billing . '" target="_blank" rel="noopener">' . esc_html__( 'Upgrade your plan', 'digimail-smtp' ) . '</a></p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'digimail-smtp' ) . '</a>' );
		return $links;
	}
}
