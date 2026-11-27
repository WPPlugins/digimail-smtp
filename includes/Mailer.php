<?php
/**
 * PHPMailer that hands the finished message to DigiMail.
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

defined( 'ABSPATH' ) || exit;

/**
 * PHPMailer builds the MIME message as usual (attachments, HTML, headers
 * from any plugin); for Mailer = "digimail", PHPMailer calls
 * digimailSend() instead of mail() or SMTP.
 */
class Mailer extends PHPMailer {

	// phpcs:disable WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- PHPMailer calls "{$Mailer}Send".

	/**
	 * Sends through DigiMail; queues for retry when DigiMail cannot be
	 * reached, or uses the backup SMTP server.
	 *
	 * @param string $header MIME headers.
	 * @param string $body   MIME body.
	 * @return bool
	 * @throws MailException When the message cannot be sent at all.
	 */
	protected function digimailSend( $header, $body ) {
		$raw        = rtrim( $header, "\r\n" ) . static::$LE . static::$LE . $body;
		$recipients = array();
		foreach ( array( $this->getToAddresses(), $this->getCcAddresses(), $this->getBccAddresses() ) as $list ) {
			foreach ( $list as $item ) {
				$recipients[] = strtolower( $item[0] );
			}
		}
		$recipients = array_values( array_unique( $recipients ) );
		$item       = array(
			'raw'        => $raw,
			'recipients' => $recipients,
			'subject'    => (string) $this->Subject,
			'source'     => Mail::$source,
			'origin'     => Mail::$origin,
		);

		if ( ! Mail::active() ) {
			// Not connected: only the backup server can send.
			$r = Backup::send( $raw, $recipients, $this->From );
			if ( true === $r ) {
				Queue::record( $item, 'backup', '' );
				return true;
			}
			Queue::record( $item, 'failed', $r );
			throw new MailException( esc_html( $r ) );
		}

		// Background sending: answer at once, send from the queue.
		if ( Options::get( 'queue' ) && ! Queue::$processing && ! ( defined( 'WP_CLI' ) && WP_CLI ) && ! apply_filters( 'digimail_smtp_send_now', false, $item ) ) {
			Queue::record( $item, 'queued', '' );
			Queue::kick();
			return true;
		}

		$r = Queue::deliver( $item );
		if ( $r['ok'] ) {
			return true;
		}
		if ( $r['blocked'] ) {
			// DigiMail refused a recipient a bot most likely typed in: nothing
			// to retry, and the visitor's form should not show an error.
			Queue::record( $item, 'blocked', $r['error'] );
			return true;
		}
		$backup = Options::get( 'backup' );
		if ( $r['retry'] || $r['limit'] ) {
			if ( $backup['enabled'] ) {
				$b = Backup::send( $raw, $recipients, $this->From );
				if ( true === $b ) {
					Queue::record( $item, 'backup', $r['error'] );
					return true;
				}
			}
			if ( $r['retry'] ) {
				// DigiMail unreachable or busy: keep it and try again shortly.
				Queue::record( $item, 'queued', $r['error'] );
				Queue::kick( 60 );
				return true;
			}
		}
		Queue::record( $item, 'failed', $r['error'] );
		throw new MailException( esc_html( $r['error'] ) );
	}
}
