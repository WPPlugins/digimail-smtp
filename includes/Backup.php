<?php
/**
 * Backup connection: the site's own SMTP server.
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

use PHPMailer\PHPMailer\SMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Sends the already-built MIME message over SMTP when DigiMail cannot.
 */
final class Backup {

	/**
	 * Sends a raw message.
	 *
	 * @param string   $raw        MIME message.
	 * @param string[] $recipients Envelope recipients.
	 * @param string   $from       Envelope sender fallback.
	 * @return true|string True, or why it failed.
	 */
	public static function send( $raw, array $recipients, $from ) {
		$b = Options::get( 'backup' );
		if ( empty( $b['enabled'] ) || '' === trim( $b['host'] ) ) {
			return __( 'The backup connection is not set up.', 'digimail-smtp' );
		}
		require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
		$smtp = new SMTP();
		$smtp->setTimeout( 20 );
		$host = ( 'ssl' === $b['encryption'] ? 'ssl://' : '' ) . trim( $b['host'] );
		try {
			if ( ! $smtp->connect( $host, (int) $b['port'] ) ) {
				return self::err( $smtp, __( 'Could not connect to the backup SMTP server.', 'digimail-smtp' ) );
			}
			$helo = wp_parse_url( home_url(), PHP_URL_HOST );
			$smtp->hello( $helo ? $helo : 'localhost' );
			if ( 'tls' === $b['encryption'] ) {
				if ( ! $smtp->startTLS() ) {
					return self::err( $smtp, __( 'The backup server could not start TLS.', 'digimail-smtp' ) );
				}
				$smtp->hello( $helo ? $helo : 'localhost' );
			}
			if ( '' !== $b['username'] && ! $smtp->authenticate( $b['username'], Options::unseal( $b['password'] ) ) ) {
				return self::err( $smtp, __( 'Wrong backup SMTP username or password.', 'digimail-smtp' ) );
			}
			$envelope = is_email( $b['from_email'] ) ? $b['from_email'] : ( is_email( $b['username'] ) ? $b['username'] : $from );
			if ( ! $smtp->mail( $envelope ) ) {
				return self::err( $smtp, __( 'The backup server refused the sender.', 'digimail-smtp' ) );
			}
			$accepted = 0;
			foreach ( $recipients as $to ) {
				if ( $smtp->recipient( $to ) ) {
					++$accepted;
				}
			}
			if ( 0 === $accepted ) {
				return self::err( $smtp, __( 'The backup server refused the recipient.', 'digimail-smtp' ) );
			}
			if ( ! $smtp->data( $raw ) ) {
				return self::err( $smtp, __( 'The backup server did not accept the email.', 'digimail-smtp' ) );
			}
			$smtp->quit();
			return true;
		} catch ( \Exception $e ) {
			return $e->getMessage();
		} finally {
			$smtp->close();
		}
	}

	/**
	 * Error with the server's own reply.
	 *
	 * @param SMTP   $smtp SMTP connection.
	 * @param string $what What failed.
	 * @return string
	 */
	private static function err( SMTP $smtp, $what ) {
		$e = $smtp->getError();
		$detail = trim( ( isset( $e['smtp_code'] ) ? $e['smtp_code'] . ' ' : '' ) . ( isset( $e['detail'] ) ? $e['detail'] : ( isset( $e['error'] ) ? $e['error'] : '' ) ) );
		return $detail ? $what . ' (' . $detail . ')' : $what;
	}
}
