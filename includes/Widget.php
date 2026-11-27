<?php
/**
 * The DigiMail SMTP box on the WordPress Dashboard: emails sent in the last
 * 7 days, how many arrived, failures, and how much of the month's quota is used.
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Dashboard widget. The numbers load after the page, so the Dashboard never
 * waits for DigiMail.
 */
final class Widget {

	const ID = 'digimail_smtp_widget';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Adds the widget for people who can manage the plugin.
	 */
	public static function register() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget( self::ID, esc_html__( 'Website email (DigiMail SMTP)', 'digimail-smtp' ), array( __CLASS__, 'render' ) );
	}

	/**
	 * Script and styles, on the Dashboard only.
	 *
	 * @param string $hook Admin page.
	 */
	public static function assets( $hook ) {
		if ( 'index.php' !== $hook || ! current_user_can( 'manage_options' ) || ! Options::connected() ) {
			return;
		}
		wp_enqueue_script( 'digimail-smtp-widget', DIGIMAIL_SMTP_URL . 'assets/widget.js', array( 'wp-api-fetch' ), DIGIMAIL_SMTP_VERSION, true );
		wp_localize_script(
			'digimail-smtp-widget',
			'digimailSmtpWidget',
			array(
				'locale' => str_replace( '_', '-', get_user_locale() ),
				/* translators: 1: emails used this month, 2: monthly limit. */
				'used'   => __( '%1$s of %2$s emails', 'digimail-smtp' ),
				'near'   => __( 'Most of this month’s emails are used. When the limit is reached, emails stop going through DigiMail until next month.', 'digimail-smtp' ),
				'full'   => __( 'This month’s emails are used up. New emails will not go through DigiMail until next month or until you upgrade.', 'digimail-smtp' ),
				'error'  => __( 'Could not load the numbers from DigiMail. Try again later.', 'digimail-smtp' ),
			)
		);
		wp_register_style( 'digimail-smtp-widget', false, array(), DIGIMAIL_SMTP_VERSION );
		wp_enqueue_style( 'digimail-smtp-widget' );
		wp_add_inline_style(
			'digimail-smtp-widget',
			'#digimail_smtp_widget .dms-w-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:4px 0 14px}'
			. '#digimail_smtp_widget .dms-w-stats div{background:#f6f7f9;border-radius:8px;padding:10px 12px}'
			. '#digimail_smtp_widget .dms-w-stats b{display:block;font-size:20px;line-height:1.2;font-weight:600;color:#1d2327;font-variant-numeric:tabular-nums}'
			. '#digimail_smtp_widget .dms-w-stats span{color:#50575e;font-size:12px}'
			. '#digimail_smtp_widget .dms-w-row{display:flex;justify-content:space-between;gap:8px;font-size:13px;margin-bottom:6px}'
			. '#digimail_smtp_widget .dms-w-row b{font-variant-numeric:tabular-nums}'
			. '#digimail_smtp_widget .dms-w-bar{height:8px;border-radius:4px;background:#e9ecef;overflow:hidden}'
			. '#digimail_smtp_widget .dms-w-bar i{display:block;height:100%;width:0;background:#2271b1;border-radius:4px;transition:width .4s}'
			. '#digimail_smtp_widget .is-near .dms-w-bar i{background:#dba617}'
			. '#digimail_smtp_widget .is-full .dms-w-bar i{background:#d63638}'
			. '#digimail_smtp_widget .dms-w-note{margin:8px 0 0;color:#50575e}'
			. '#digimail_smtp_widget .dms-w-fail{margin:0 0 12px;padding:8px 10px;border-left:4px solid #d63638;background:#fcf0f1}'
			. '#digimail_smtp_widget .dms-w-links{margin:14px 0 0;padding-top:10px;border-top:1px solid #f0f0f1;display:flex;flex-wrap:wrap;gap:6px 16px}'
		);
	}

	/**
	 * The widget body.
	 */
	public static function render() {
		$page = admin_url( 'admin.php?page=' . Admin::PAGE );
		if ( ! Options::connected() ) {
			echo '<p>' . esc_html__( 'This website is not connected to DigiMail yet, so its emails go out the default way and often end up in spam.', 'digimail-smtp' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( $page ) . '">' . esc_html__( 'Connect DigiMail', 'digimail-smtp' ) . '</a></p>';
			return;
		}
		$status  = Options::status();
		$billing = isset( $status['links']['billing'] ) ? $status['links']['billing'] : 'https://digimail.vn/app/thanh-toan';
		$failed  = Queue::count( 'failed' );
		if ( $failed > 0 ) {
			echo '<p class="dms-w-fail">' . esc_html(
				sprintf(
					/* translators: %d: number of emails. */
					_n( '%d email from this website was not sent.', '%d emails from this website were not sent.', $failed, 'digimail-smtp' ),
					$failed
				)
			) . ' <a href="' . esc_url( $page . '#logs' ) . '">' . esc_html__( 'View and resend', 'digimail-smtp' ) . '</a></p>';
		}
		?>
		<div class="dms-w-stats">
			<div><b data-dms="sent">–</b><span><?php esc_html_e( 'Sent, last 7 days', 'digimail-smtp' ); ?></span></div>
			<div><b data-dms="rate">–</b><span><?php esc_html_e( 'Delivered', 'digimail-smtp' ); ?></span></div>
			<div><b data-dms="failed">–</b><span><?php esc_html_e( 'Bounced or failed', 'digimail-smtp' ); ?></span></div>
		</div>
		<div class="dms-w-quota" data-dms="quota" hidden>
			<div class="dms-w-row"><span><?php esc_html_e( 'This month, whole DigiMail account', 'digimail-smtp' ); ?></span><b data-dms="used"></b></div>
			<div class="dms-w-bar"><i></i></div>
			<p class="dms-w-note" data-dms="note" hidden></p>
		</div>
		<p class="dms-w-note" data-dms="error" hidden></p>
		<p class="dms-w-links">
			<a href="<?php echo esc_url( $page . '#logs' ); ?>"><?php esc_html_e( 'Email log', 'digimail-smtp' ); ?></a>
			<a href="<?php echo esc_url( $page . '#overview' ); ?>"><?php esc_html_e( 'Statistics', 'digimail-smtp' ); ?></a>
			<a href="<?php echo esc_url( $billing ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Plans and quota', 'digimail-smtp' ); ?></a>
		</p>
		<?php
	}
}
