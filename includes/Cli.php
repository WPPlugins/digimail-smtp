<?php
/**
 * WP-CLI commands: wp digimail …
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Manage DigiMail SMTP from the command line.
 */
class Cli {

	/**
	 * Shows the connection and the sender.
	 *
	 * ## EXAMPLES
	 *
	 *     wp digimail status
	 */
	public function status() {
		if ( ! Options::connected() ) {
			WP_CLI::warning( __( 'Not connected to DigiMail. Use: wp digimail connect <email>', 'digimail-smtp' ) );
			return;
		}
		$r = Api::refresh_status();
		if ( ! $r['ok'] ) {
			WP_CLI::error( $r['error'] );
		}
		$s = $r['data'];
		/* translators: 1: site name, 2: site URL. */
		WP_CLI::line( sprintf( __( 'Website: %1$s (%2$s)', 'digimail-smtp' ), $s['site']['name'], $s['site']['url'] ) );
		/* translators: 1: account name, 2: account status. */
		WP_CLI::line( sprintf( __( 'Account: %1$s [%2$s]', 'digimail-smtp' ), $s['account']['name'], $s['account']['status'] ) );
		/* translators: 1: sender name, 2: sender email, 3: sender type. */
		WP_CLI::line( sprintf( __( 'From: %1$s <%2$s> (%3$s)', 'digimail-smtp' ), $s['sender']['name'], $s['sender']['email'], $s['sender']['mode'] ) );
		/* translators: 1: emails sent today, 2: daily limit. */
		WP_CLI::line( sprintf( __( 'Today: %1$d / %2$d', 'digimail-smtp' ), $s['account']['sent_today'], $s['account']['daily_limit'] ) );
		/* translators: 1: emails waiting, 2: emails failed. */
		WP_CLI::line( sprintf( __( 'Waiting: %1$d, failed: %2$d', 'digimail-smtp' ), Queue::count( 'queued' ), Queue::count( 'failed' ) ) );
	}

	/**
	 * Connects with an email address: a code is emailed, then typed here.
	 *
	 * ## OPTIONS
	 *
	 * <email>
	 * : Email that receives the code.
	 *
	 * ## EXAMPLES
	 *
	 *     wp digimail connect you@company.com
	 *
	 * @param array $args Arguments.
	 */
	public function connect( $args ) {
		$r = Connect::start( $args[0] );
		if ( ! $r['ok'] ) {
			WP_CLI::error( $r['error'] );
		}
		/* translators: %s: email address. */
		WP_CLI::line( sprintf( __( 'A 6-digit code was sent to %s.', 'digimail-smtp' ), $args[0] ) );
		$code = trim( (string) readline( __( 'Enter the code: ', 'digimail-smtp' ) ) );
		$v    = Connect::verify( $code );
		if ( empty( $v['ok'] ) ) {
			WP_CLI::error( $v['error'] );
		}
		WP_CLI::success( __( 'Connected to DigiMail.', 'digimail-smtp' ) );
	}

	/**
	 * Sends a test email through wp_mail().
	 *
	 * ## OPTIONS
	 *
	 * <to>
	 * : Recipient.
	 *
	 * @param array $args Arguments.
	 */
	public function test( $args ) {
		$ok = wp_mail( $args[0], __( 'DigiMail SMTP test email', 'digimail-smtp' ), __( 'Your website sent this email through DigiMail.', 'digimail-smtp' ) . "\n" );
		if ( ! $ok ) {
			WP_CLI::error( Mail::$last_error ? Mail::$last_error : __( 'The email was not sent.', 'digimail-smtp' ) );
		}
		/* translators: %s: email address. */
		WP_CLI::success( sprintf( __( 'Sent to %s.', 'digimail-smtp' ), $args[0] ) );
	}

	/**
	 * Sends emails waiting in the local queue now.
	 *
	 * ## OPTIONS
	 *
	 * [--retry-failed]
	 * : Also retry failed ones.
	 *
	 * @param array $args  Arguments.
	 * @param array $assoc Options.
	 */
	public function queue( $args, $assoc ) {
		if ( ! empty( $assoc['retry-failed'] ) ) {
			Queue::retry();
		}
		$r = Queue::process();
		/* translators: 1: sent, 2: failed, 3: still waiting. */
		WP_CLI::success( sprintf( __( 'Sent %1$d, failed %2$d, still waiting %3$d.', 'digimail-smtp' ), $r['sent'], $r['failed'], $r['left'] ) );
	}

	/**
	 * Disconnects the site from DigiMail.
	 */
	public function disconnect() {
		Connect::disconnect();
		WP_CLI::success( __( 'Disconnected.', 'digimail-smtp' ) );
	}
}
