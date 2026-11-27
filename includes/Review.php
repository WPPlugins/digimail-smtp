<?php
/**
 * Asks for a review on WordPress.org once the plugin has proved itself: after
 * 50 emails delivered through DigiMail. One notice, on the Dashboard and the
 * plugin's own screen only; "Maybe later" brings it back in 30 days, the other
 * two buttons end it for good.
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Review request.
 */
final class Review {

	const OPTION    = 'digimail_smtp_review';
	const THRESHOLD = 50;
	const URL       = 'https://wordpress.org/support/plugin/digimail-smtp/reviews/#new-post';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_digimail_smtp_review', array( __CLASS__, 'answer' ) );
	}

	/**
	 * State: emails counted, and done / later (with the date it may show again).
	 *
	 * @return array
	 */
	private static function state() {
		$s = get_option( self::OPTION );
		return wp_parse_args(
			is_array( $s ) ? $s : array(),
			array(
				'sent'  => 0,
				'state' => '',
				'until' => 0,
			)
		);
	}

	/**
	 * Counts one email that reached DigiMail. Stops writing once the threshold is reached.
	 */
	public static function count() {
		$s = self::state();
		if ( 'done' === $s['state'] || $s['sent'] >= self::THRESHOLD ) {
			return;
		}
		++$s['sent'];
		update_option( self::OPTION, $s, false );
	}

	/**
	 * Whether to ask now.
	 *
	 * @return bool
	 */
	private static function due() {
		$s = self::state();
		if ( 'done' === $s['state'] || $s['sent'] < self::THRESHOLD ) {
			return false;
		}
		return 'later' !== $s['state'] || time() >= (int) $s['until'];
	}

	/**
	 * The notice.
	 */
	public static function notice() {
		if ( ! current_user_can( 'manage_options' ) || ! Options::connected() || ! self::due() ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'toplevel_page_' . Admin::PAGE ), true ) ) {
			return;
		}
		$link = function ( $answer ) {
			return wp_nonce_url( admin_url( 'admin-post.php?action=digimail_smtp_review&answer=' . $answer ), 'digimail_smtp_review' );
		};
		echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'DigiMail SMTP has delivered 50 emails for this website.', 'digimail-smtp' ) . '</strong> '
			. esc_html__( 'If it saves you trouble, a short review on WordPress.org helps other site owners find it. It takes a minute.', 'digimail-smtp' ) . '</p><p>'
			. '<a class="button button-primary" href="' . esc_url( $link( 'review' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Write a review', 'digimail-smtp' ) . '</a> '
			. '<a class="button" href="' . esc_url( $link( 'later' ) ) . '">' . esc_html__( 'Maybe later', 'digimail-smtp' ) . '</a> '
			. '<a class="button-link" style="margin-left:8px" href="' . esc_url( $link( 'done' ) ) . '">' . esc_html__( 'I already did', 'digimail-smtp' ) . '</a>'
			. '</p></div>';
	}

	/**
	 * Records the answer, then opens the review form or goes back.
	 */
	public static function answer() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'digimail-smtp' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'digimail_smtp_review' );
		$answer = isset( $_GET['answer'] ) ? sanitize_key( wp_unslash( $_GET['answer'] ) ) : '';
		$s      = self::state();
		if ( 'later' === $answer ) {
			$s['state'] = 'later';
			$s['until'] = time() + 30 * DAY_IN_SECONDS;
		} else {
			$s['state'] = 'done';
		}
		update_option( self::OPTION, $s, false );
		if ( 'review' === $answer ) {
			wp_redirect( self::URL ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- WordPress.org review form.
			exit;
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
