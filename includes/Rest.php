<?php
/**
 * REST API for the admin screen (wp-json/digimail-smtp/v1).
 *
 * The site key never reaches the browser: logs and stats are fetched here.
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Admin endpoints.
 */
final class Rest {

	const NS = 'digimail-smtp/v1';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Only administrators.
	 *
	 * @return bool
	 */
	public static function allowed() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Registers routes.
	 */
	public static function routes() {
		$r = array(
			array( 'state', 'GET', 'state' ),
			array( 'connect/start', 'POST', 'connect_start' ),
			array( 'connect/verify', 'POST', 'connect_verify' ),
			array( 'connect/url', 'GET', 'connect_url' ),
			array( 'disconnect', 'POST', 'disconnect' ),
			array( 'logs', 'GET', 'logs' ),
			array( 'logs/(?P<id>[0-9a-f-]{36})', 'GET', 'log' ),
			array( 'logs/(?P<id>[0-9a-f-]{36})/resend', 'POST', 'resend' ),
			array( 'design', 'GET', 'design' ),
			array( 'design/save', 'POST', 'design_save' ),
			array( 'design/preview', 'POST', 'design_preview' ),
			array( 'design/test', 'POST', 'design_test' ),
			array( 'stats', 'GET', 'stats' ),
			array( 'test', 'POST', 'test' ),
			array( 'settings', 'POST', 'save_settings' ),
			array( 'sender', 'POST', 'sender' ),
			array( 'queue', 'GET', 'queue' ),
			array( 'queue/retry', 'POST', 'queue_retry' ),
			array( 'queue/delete', 'POST', 'queue_delete' ),
			array( 'queue/run', 'POST', 'queue_run' ),
			array( 'import', 'POST', 'import' ),
			array( 'backup/test', 'POST', 'backup_test' ),
			array( 'lists', 'GET', 'lists' ),
			array( 'list', 'POST', 'set_list' ),
			array( 'contacts/sync', 'POST', 'contacts_sync' ),
			array( 'entries', 'GET', 'entries' ),
			array( 'entries/export', 'GET', 'entries_export' ),
			array( 'guard/log', 'GET', 'guard_log' ),
			array( 'guard/restore', 'POST', 'guard_restore' ),
			array( 'domain', 'GET', 'domain' ),
			array( 'domain/add', 'POST', 'domain_add' ),
			array( 'domain/check', 'POST', 'domain_check' ),
			array( 'domain/cloudflare', 'POST', 'domain_cloudflare' ),
			array( 'domain/zonefile', 'GET', 'domain_zonefile' ),
			array( 'alerts', 'GET', 'alerts' ),
			array( 'alerts/prefs', 'POST', 'alerts_prefs' ),
			array( 'alerts/telegram', 'POST', 'alerts_telegram' ),
			array( 'alerts/telegram/remove', 'POST', 'alerts_telegram_remove' ),
			array( 'alerts/test', 'POST', 'alerts_test' ),
			array( 'forms', 'GET', 'forms' ),
			array( 'forms/save', 'POST', 'forms_save' ),
			array( 'forms/delete', 'POST', 'forms_delete' ),
			array( 'forms/preview', 'POST', 'forms_preview' ),
			array( 'shop', 'GET', 'shop' ),
			array( 'shop/save', 'POST', 'shop_save' ),
			array( 'shop/sync', 'POST', 'shop_sync' ),
		);
		foreach ( $r as $route ) {
			register_rest_route(
				self::NS,
				'/' . $route[0],
				array(
					'methods'             => $route[1],
					'callback'            => array( __CLASS__, $route[2] ),
					'permission_callback' => array( __CLASS__, 'allowed' ),
				)
			);
		}
	}

	/**
	 * Error response.
	 *
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return WP_REST_Response
	 */
	private static function fail( $message, $status = 400 ) {
		return new WP_REST_Response( array( 'error' => $message ), $status );
	}

	/**
	 * Proxies an API result.
	 *
	 * @param array $r API result.
	 * @return WP_REST_Response
	 */
	private static function relay( array $r ) {
		return $r['ok'] ? new WP_REST_Response( $r['data'] ) : self::fail( $r['error'], $r['code'] >= 400 ? $r['code'] : 502 );
	}

	/**
	 * Everything the screen needs at load.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function state( WP_REST_Request $req ) {
		$status = Options::status();
		if ( Options::connected() && ( $req->get_param( 'refresh' ) || empty( $status['fetched_at'] ) || $status['fetched_at'] < time() - 120 ) ) {
			Api::refresh_status();
			$status = Options::status();
		}
		$s = Options::all();
		$b = $s['backup'];
		$b['password'] = '' !== $b['password'] ? '••••••••' : '';
		$s['backup']   = $b;
		$pending       = get_transient( 'digimail_smtp_pending_' . get_current_user_id() );
		$user          = wp_get_current_user();
		return new WP_REST_Response(
			array(
				'connected'      => Options::connected(),
				'revoked'        => (bool) get_option( 'digimail_smtp_revoked' ),
				'token_constant' => Options::token_from_constant(),
				'status'         => $status,
				'settings'       => $s,
				'controls'       => Controls::all(),
				'queue'          => array(
					'queued' => Queue::count( 'queued' ),
					'failed' => Queue::count( 'failed' ),
					'backup' => Queue::count( 'backup' ),
				),
				'last_failure'   => get_option( 'digimail_smtp_last_failure', null ),
				'conflicts'      => Admin::conflicts(),
				'interceptors'   => Mail::interceptors(),
				'capture'        => array(
					'forms'       => Contacts::detected(),
					'woocommerce' => Contacts::has_woocommerce(),
					'pending'     => count( Contacts::pending() ),
					'last'        => get_option( Contacts::LAST, null ),
				),
				'guard'          => Guard::summary(),
				'importable'     => Importer::available(),
				'pending'        => is_array( $pending ) ? $pending['email'] : null,
				'site'           => array(
					'url'         => home_url(),
					'name'        => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
					'admin_email' => get_option( 'admin_email' ),
					'user_email'  => $user->user_email,
				),
				'env'            => array(
					'plugin'    => DIGIMAIL_SMTP_VERSION,
					'wordpress' => get_bloginfo( 'version' ),
					'php'       => PHP_VERSION,
					'cron'      => ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ),
					'app'       => Options::app_base(),
				),
			)
		);
	}

	/**
	 * Quick start, step 1: email a code.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function connect_start( WP_REST_Request $req ) {
		$email = sanitize_email( (string) $req->get_param( 'email' ) );
		if ( ! is_email( $email ) ) {
			return self::fail( __( 'That email address is not valid.', 'digimail-smtp' ) );
		}
		return self::relay( Connect::start( $email ) );
	}

	/**
	 * Quick start, step 2: the code.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function connect_verify( WP_REST_Request $req ) {
		$code = preg_replace( '/\D/', '', (string) $req->get_param( 'code' ) );
		$r    = Connect::verify( $code );
		if ( empty( $r['ok'] ) ) {
			return self::fail( $r['error'] );
		}
		return new WP_REST_Response( array( 'ok' => true, 'new_account' => ! empty( $r['data']['new_account'] ) ) );
	}

	/**
	 * Approval page address for an existing account.
	 *
	 * @return WP_REST_Response
	 */
	public static function connect_url() {
		return new WP_REST_Response( array( 'url' => Connect::approval_url() ) );
	}

	/**
	 * Disconnects.
	 *
	 * @return WP_REST_Response
	 */
	public static function disconnect() {
		Connect::disconnect();
		return new WP_REST_Response( array( 'ok' => true ) );
	}

	/**
	 * Log from DigiMail.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function logs( WP_REST_Request $req ) {
		$q = array();
		foreach ( array( 'page', 'status', 'q', 'source' ) as $k ) {
			$v = $req->get_param( $k );
			if ( null !== $v && '' !== $v ) {
				$q[ $k ] = sanitize_text_field( (string) $v );
			}
		}
		return self::relay( Api::get( '/v1/wp/logs', $q ) );
	}

	/**
	 * One message.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function log( WP_REST_Request $req ) {
		return self::relay( Api::get( '/v1/wp/logs/' . $req['id'] ) );
	}

	/**
	 * Email design: settings, what the website suggests, and the email types.
	 *
	 * @return WP_REST_Response
	 */
	public static function design() {
		return new WP_REST_Response(
			array(
				'settings'    => Design::saved(),
				'defaults'    => Design::defaults(),
				'detected'    => Design::detect(),
				'types'       => Design::types(),
				'woocommerce' => class_exists( 'WooCommerce' ),
				'conflicts'   => Design::conflicts(),
			)
		);
	}

	/**
	 * Saves the email design.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function design_save( WP_REST_Request $req ) {
		$in = $req->get_param( 'settings' );
		return new WP_REST_Response( array( 'settings' => Design::save( is_array( $in ) ? $in : array() ) ) );
	}

	/**
	 * Renders one email with unsaved settings.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function design_preview( WP_REST_Request $req ) {
		$in = $req->get_param( 'settings' );
		$r  = Design::preview( sanitize_text_field( (string) $req->get_param( 'type' ) ), is_array( $in ) ? $in : array() );
		if ( is_wp_error( $r ) ) {
			return self::fail( $r->get_error_message() );
		}
		return new WP_REST_Response( $r );
	}

	/**
	 * Sends the previewed email to an address.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function design_test( WP_REST_Request $req ) {
		$to = sanitize_email( (string) $req->get_param( 'to' ) );
		if ( ! is_email( $to ) ) {
			return self::fail( __( 'The recipient email address is not valid.', 'digimail-smtp' ) );
		}
		$in = $req->get_param( 'settings' );
		$r  = Design::preview( sanitize_text_field( (string) $req->get_param( 'type' ) ), is_array( $in ) ? $in : array() );
		if ( is_wp_error( $r ) ) {
			return self::fail( $r->get_error_message() );
		}
		/* translators: %s: email subject. */
		$subject = sprintf( __( '[Test] %s', 'digimail-smtp' ), wp_specialchars_decode( $r['subject'], ENT_QUOTES ) );
		$ok      = wp_mail( $to, $subject, $r['html'], array( 'Content-Type: text/html; charset=UTF-8' ) );
		if ( ! $ok ) {
			return self::fail( __( 'The test email was not sent.', 'digimail-smtp' ) );
		}
		return new WP_REST_Response( array( 'ok' => true ) );
	}

	/**
	 * Sends a logged email again, to its recipient or to `to`.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function resend( WP_REST_Request $req ) {
		$raw = trim( (string) $req->get_param( 'to' ) );
		$to  = sanitize_email( $raw );
		if ( '' !== $raw && ! is_email( $to ) ) {
			return self::fail( __( 'The recipient email address is not valid.', 'digimail-smtp' ), 400 );
		}
		return self::relay( Api::post( '/v1/wp/logs/' . $req['id'] . '/resend', '' !== $to ? array( 'to' => $to ) : array() ) );
	}

	/**
	 * Daily stats.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function stats( WP_REST_Request $req ) {
		return self::relay( Api::get( '/v1/wp/stats', array( 'days' => absint( $req->get_param( 'days' ) ? $req->get_param( 'days' ) : 14 ) ) ) );
	}

	/**
	 * Sends a test email through wp_mail(), exactly like the site does.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function test( WP_REST_Request $req ) {
		$to = sanitize_email( (string) $req->get_param( 'to' ) );
		if ( ! is_email( $to ) ) {
			return self::fail( __( 'The recipient email address is not valid.', 'digimail-smtp' ) );
		}
		$html = 'text' !== $req->get_param( 'format' );
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name. */
		$subject = sprintf( __( 'Test email from %s', 'digimail-smtp' ), $site );
		$body    = $html ? self::test_html( $site ) : __( "Hello,\n\nThis is a test email from the DigiMail SMTP plugin. If you can read it, your website sent email through DigiMail successfully.\n\nDigiMail SMTP", 'digimail-smtp' );
		$headers = $html ? array( 'Content-Type: text/html; charset=UTF-8' ) : array();
		add_filter( 'digimail_smtp_send_now', '__return_true' );
		$started = microtime( true );
		$ok      = wp_mail( $to, $subject, $body, $headers );
		remove_filter( 'digimail_smtp_send_now', '__return_true' );
		if ( ! $ok && Mail::$last_error ) {
			return self::fail( Mail::$last_error );
		}
		if ( ! $ok ) {
			// wp_mail() gave up without a reason: something stopped it before
			// DigiMail. Send straight through DigiMail to tell which side fails.
			$blockers = Mail::interceptors();
			$direct   = Mail::send_direct( $to, $subject, $body, $html );
			if ( true === $direct ) {
				$msg = $blockers
					/* translators: %s: plugin names. */
					? sprintf( __( 'The test email went out straight through DigiMail, but wp_mail() is blocked by %s, so your website’s own emails do not reach DigiMail. Deactivate it, then send the test again.', 'digimail-smtp' ), implode( ', ', $blockers ) )
					: __( 'The test email went out straight through DigiMail, but WordPress’s wp_mail() stopped without a reason, so your website’s own emails do not reach DigiMail. Another plugin is probably blocking it: deactivate other email or SMTP plugins, then send the test again.', 'digimail-smtp' );
			} else {
				/* translators: %s: error message. */
				$msg = sprintf( __( 'DigiMail could not send the email: %s', 'digimail-smtp' ), $direct );
			}
			return self::fail( $msg );
		}
		return new WP_REST_Response(
			array(
				'ok'       => true,
				'via'      => Mail::active() ? 'digimail' : 'backup',
				'queued'   => Queue::count( 'queued' ) > 0 && Mail::active(),
				'took_ms'  => (int) round( ( microtime( true ) - $started ) * 1000 ),
				'from'     => Options::sender(),
			)
		);
	}

	/**
	 * Body of the HTML test email.
	 *
	 * @param string $site Site name.
	 * @return string
	 */
	private static function test_html( $site ) {
		$intro = esc_html__( 'This is a test email from the DigiMail SMTP plugin. If you can read it, your website sent email through DigiMail successfully.', 'digimail-smtp' );
		$next  = esc_html__( 'From now on, order emails, contact forms, password resets and every other email from the website go through DigiMail. See the status of each email (delivered, bounced, opened) on the DigiMail SMTP page in WordPress admin.', 'digimail-smtp' );
		return '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><body style="margin:0;background:#eef1f5;padding:28px 12px;font-family:\'Segoe UI\',Roboto,Arial,sans-serif">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">'
			. '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#fff;border-radius:14px">'
			. '<tr><td style="padding:30px 36px 8px"><div style="display:inline-block;width:44px;height:44px;border-radius:12px;background:#16a34a;color:#fff;font-size:24px;line-height:44px;text-align:center">&#10003;</div>'
			. '<h1 style="margin:16px 0 8px;font-size:22px;color:#0f172a">' . esc_html__( 'Email sent successfully', 'digimail-smtp' ) . '</h1>'
			. '<p style="margin:0 0 14px;font-size:15px;line-height:1.65;color:#334155">' . $intro . '</p>'
			. '<p style="margin:0 0 22px;font-size:15px;line-height:1.65;color:#334155">' . $next . '</p></td></tr>'
			. '<tr><td style="padding:16px 36px 28px;border-top:1px solid #e2e8f0;font-size:13px;color:#64748b">' . esc_html( $site ) . ' &middot; ' . esc_html( home_url() ) . '</td></tr>'
			. '</table></td></tr></table></body></html>';
	}

	/**
	 * Saves local settings.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function save_settings( WP_REST_Request $req ) {
		$in  = (array) $req->get_json_params();
		$cur = Options::all();
		$out = array();
		if ( isset( $in['from_name'] ) ) {
			$out['from_name'] = sanitize_text_field( (string) $in['from_name'] );
		}
		foreach ( array( 'force_from_name', 'queue', 'keep_data', 'debug', 'diagnostics' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$out[ $k ] = (bool) $in[ $k ];
			}
		}
		if ( isset( $in['capture'] ) && is_array( $in['capture'] ) ) {
			$out['capture'] = array(
				'enabled'     => ! empty( $in['capture']['enabled'] ),
				'forms'       => ! empty( $in['capture']['forms'] ),
				'woocommerce' => ! empty( $in['capture']['woocommerce'] ),
			);
		}
		if ( isset( $in['guard'] ) && is_array( $in['guard'] ) ) {
			$out['guard'] = array(
				'enabled' => ! empty( $in['guard']['enabled'] ),
				'akismet' => ! empty( $in['guard']['akismet'] ),
				'core'    => ! empty( $in['guard']['core'] ),
				'badge'   => ! empty( $in['guard']['badge'] ),
			);
		}
		if ( isset( $in['controls'] ) && is_array( $in['controls'] ) ) {
			$controls = array();
			foreach ( array_keys( Controls::all() ) as $k ) {
				if ( isset( $in['controls'][ $k ] ) && false === (bool) $in['controls'][ $k ] ) {
					$controls[ $k ] = false;
				}
			}
			$out['controls'] = $controls;
		}
		if ( isset( $in['backup'] ) && is_array( $in['backup'] ) ) {
			$b    = $in['backup'];
			$prev = $cur['backup'];
			$enc  = isset( $b['encryption'] ) && in_array( $b['encryption'], array( 'none', 'ssl', 'tls' ), true ) ? $b['encryption'] : 'tls';
			$pass = isset( $b['password'] ) ? (string) $b['password'] : '';
			$nb   = array(
				'enabled'    => ! empty( $b['enabled'] ),
				'host'       => sanitize_text_field( isset( $b['host'] ) ? $b['host'] : '' ),
				'port'       => max( 1, min( 65535, absint( isset( $b['port'] ) ? $b['port'] : 587 ) ) ),
				'encryption' => $enc,
				'username'   => sanitize_text_field( isset( $b['username'] ) ? $b['username'] : '' ),
				// "••••" means unchanged.
				'password'   => ( '' === $pass || false !== strpos( $pass, '•' ) ) ? ( '' === $pass ? '' : $prev['password'] ) : Options::seal( $pass ),
				'from_email' => sanitize_email( isset( $b['from_email'] ) ? $b['from_email'] : '' ),
			);
			if ( $nb['enabled'] && '' === $nb['host'] ) {
				return self::fail( __( 'Enter the backup SMTP server.', 'digimail-smtp' ) );
			}
			$out['backup'] = $nb;
		}
		Options::update( $out );
		if ( Options::connected() ) {
			Connect::heartbeat();
		}
		return self::state( $req );
	}

	/**
	 * Changes the sender address on DigiMail.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function sender( WP_REST_Request $req ) {
		$r = Api::post(
			'/v1/wp/sender',
			array(
				'from_email' => sanitize_email( (string) $req->get_param( 'from_email' ) ),
				'from_name'  => sanitize_text_field( (string) $req->get_param( 'from_name' ) ),
			)
		);
		if ( ! $r['ok'] ) {
			return self::fail( $r['error'] );
		}
		Api::refresh_status();
		return self::state( $req );
	}

	/**
	 * Local queue and failures.
	 *
	 * @return WP_REST_Response
	 */
	public static function queue() {
		return new WP_REST_Response( array( 'items' => Queue::items() ) );
	}

	/**
	 * Retries one or all.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function queue_retry( WP_REST_Request $req ) {
		$n = Queue::retry( $req->get_param( 'id' ) ? absint( $req->get_param( 'id' ) ) : null );
		$r = Queue::process();
		return new WP_REST_Response( array_merge( $r, array( 'queued' => $n, 'items' => Queue::items() ) ) );
	}

	/**
	 * Deletes one or all finished.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function queue_delete( WP_REST_Request $req ) {
		Queue::remove( $req->get_param( 'id' ) ? absint( $req->get_param( 'id' ) ) : null );
		return new WP_REST_Response( array( 'items' => Queue::items() ) );
	}

	/**
	 * Sends what is waiting now.
	 *
	 * @return WP_REST_Response
	 */
	public static function queue_run() {
		$r = Queue::process();
		return new WP_REST_Response( array_merge( $r, array( 'items' => Queue::items() ) ) );
	}

	/**
	 * Imports settings from another SMTP plugin.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function import( WP_REST_Request $req ) {
		$r = Importer::import( sanitize_key( (string) $req->get_param( 'from' ) ) );
		if ( true !== $r ) {
			return self::fail( $r );
		}
		return self::state( $req );
	}

	/**
	 * Checks the backup server with a test email.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function backup_test( WP_REST_Request $req ) {
		$to = sanitize_email( (string) $req->get_param( 'to' ) );
		if ( ! is_email( $to ) ) {
			return self::fail( __( 'The recipient email address is not valid.', 'digimail-smtp' ) );
		}
		$b    = Options::get( 'backup' );
		$from = is_email( $b['from_email'] ) ? $b['from_email'] : ( is_email( $b['username'] ) ? $b['username'] : get_option( 'admin_email' ) );
		$raw  = 'From: ' . $from . "\r\nTo: " . $to . "\r\nSubject: =?UTF-8?B?" . base64_encode( __( 'DigiMail SMTP backup connection test', 'digimail-smtp' ) ) . "?=\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nDate: " . gmdate( 'D, d M Y H:i:s' ) . " +0000\r\n\r\n" . __( 'The backup SMTP server works.', 'digimail-smtp' ) . "\r\n"; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$r    = Backup::send( $raw, array( $to ), $from );
		return true === $r ? new WP_REST_Response( array( 'ok' => true ) ) : self::fail( $r );
	}

	/**
	 * Contact lists in the DigiMail account.
	 *
	 * @return WP_REST_Response
	 */
	public static function lists() {
		return self::relay( Api::get( '/v1/wp/lists' ) );
	}

	/**
	 * Chooses the list form contacts go to.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function set_list( WP_REST_Request $req ) {
		return self::relay( Api::post( '/v1/wp/list', array( 'list_id' => sanitize_text_field( (string) $req->get_param( 'list_id' ) ) ) ) );
	}

	/**
	 * Sends waiting form contacts now.
	 *
	 * @return WP_REST_Response
	 */
	public static function contacts_sync() {
		$r = Contacts::flush();
		return new WP_REST_Response(
			array(
				'result'  => $r,
				'pending' => count( Contacts::pending() ),
				'last'    => get_option( Contacts::LAST, null ),
			)
		);
	}

	/**
	 * Query string for the entries endpoints.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return string
	 */
	private static function entries_query( WP_REST_Request $req ) {
		$q = array_filter(
			array(
				'form' => sanitize_text_field( (string) $req->get_param( 'form' ) ),
				'q'    => sanitize_text_field( (string) $req->get_param( 'q' ) ),
				'page' => max( 1, absint( $req->get_param( 'page' ) ) ),
			)
		);
		return $q ? '?' . http_build_query( $q ) : '';
	}

	/**
	 * People who filled in forms on this site.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function entries( WP_REST_Request $req ) {
		return self::relay( Api::get( '/v1/wp/entries' . self::entries_query( $req ) ) );
	}

	/**
	 * The same, as CSV text.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function entries_export( WP_REST_Request $req ) {
		$r = Api::request( 'GET', '/v1/wp/entries/export' . self::entries_query( $req ), null, true, 60 );
		if ( ! $r['ok'] ) {
			return self::relay( $r );
		}
		return new WP_REST_Response( array( 'csv' => isset( $r['body'] ) ? $r['body'] : '' ) );
	}

	/**
	 * Submissions the spam guard blocked.
	 *
	 * @return WP_REST_Response
	 */
	public static function guard_log() {
		return new WP_REST_Response(
			array(
				'items'   => Guard::log(),
				'summary' => Guard::summary(),
			)
		);
	}

	/**
	 * "Not spam": puts a blocked submission back.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function guard_restore( WP_REST_Request $req ) {
		$id = preg_replace( '/[^A-Za-z0-9]/', '', (string) $req->get_param( 'id' ) );
		$e  = Guard::restore( $id );
		if ( ! $e ) {
			return self::fail( __( 'This entry is no longer in the list.', 'digimail-smtp' ), 404 );
		}
		return new WP_REST_Response( array( 'ok' => true ) );
	}

	// ---------- domain ----------

	/**
	 * The website's domain and its DNS records.
	 *
	 * @return WP_REST_Response
	 */
	public static function domain() {
		return self::relay( Api::request( 'GET', '/v1/wp/domain', null, true, 30 ) );
	}

	/**
	 * Starts verifying the website's domain.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function domain_add( WP_REST_Request $req ) {
		$domain = sanitize_text_field( (string) $req->get_param( 'domain' ) );
		$r      = Api::request( 'POST', '/v1/wp/domain', '' !== $domain ? array( 'domain' => $domain ) : (object) array(), true, 45 );
		if ( $r['ok'] ) {
			Api::refresh_status();
		}
		return self::relay( $r );
	}

	/**
	 * Checks the DNS records again.
	 *
	 * @return WP_REST_Response
	 */
	public static function domain_check() {
		$r = Api::request( 'POST', '/v1/wp/domain/check', (object) array(), true, 30 );
		if ( $r['ok'] ) {
			Api::refresh_status();
		}
		return self::relay( $r );
	}

	/**
	 * Adds the records through Cloudflare.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function domain_cloudflare( WP_REST_Request $req ) {
		$token = preg_replace( '/\s+/', '', (string) $req->get_param( 'token' ) );
		return self::relay( Api::request( 'POST', '/v1/wp/domain/cloudflare', array( 'token' => $token ), true, 60 ) );
	}

	/**
	 * The records as a zone file to import at the DNS provider.
	 *
	 * @return WP_REST_Response
	 */
	public static function domain_zonefile() {
		$r = Api::request( 'GET', '/v1/wp/domain/zonefile', null, true, 30 );
		if ( ! $r['ok'] ) {
			return self::relay( $r );
		}
		return new WP_REST_Response( array( 'text' => isset( $r['body'] ) ? $r['body'] : '' ) );
	}

	// ---------- alerts ----------

	/**
	 * Alert channels, linked Telegram chats and recent alerts.
	 *
	 * @return WP_REST_Response
	 */
	public static function alerts() {
		return self::relay( Api::get( '/v1/wp/alerts' ) );
	}

	/**
	 * Turns email and Telegram alerts on or off.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function alerts_prefs( WP_REST_Request $req ) {
		return self::relay(
			Api::post(
				'/v1/wp/alerts',
				array(
					'email'    => (bool) $req->get_param( 'email' ),
					'telegram' => (bool) $req->get_param( 'telegram' ),
				) + ( null !== $req->get_param( 'weekly' ) ? array( 'weekly' => (bool) $req->get_param( 'weekly' ) ) : array() )
			)
		);
	}

	/**
	 * A one-time link that connects a Telegram chat.
	 *
	 * @return WP_REST_Response
	 */
	public static function alerts_telegram() {
		return self::relay( Api::post( '/v1/wp/alerts/telegram' ) );
	}

	/**
	 * Removes a linked Telegram chat.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function alerts_telegram_remove( WP_REST_Request $req ) {
		$id = (string) $req->get_param( 'id' );
		if ( ! preg_match( '/^[0-9a-f-]{36}$/', $id ) ) {
			return self::fail( __( 'Unknown chat.', 'digimail-smtp' ) );
		}
		return self::relay( Api::post( '/v1/wp/alerts/telegram/' . $id . '/delete' ) );
	}

	/**
	 * Sends a test alert.
	 *
	 * @return WP_REST_Response
	 */
	public static function alerts_test() {
		return self::relay( Api::post( '/v1/wp/alerts/test' ) );
	}

	/**
	 * Shop settings and what the automations brought in.
	 *
	 * @return WP_REST_Response
	 */
	public static function shop() {
		$s       = Shop::settings();
		$summary = null;
		$error   = '';
		if ( $s['enabled'] && Options::connected() ) {
			$r = Api::get( '/v1/wp/shop' );
			if ( $r['ok'] ) {
				$summary = $r['data'];
			} else {
				$error = $r['error'];
			}
		}
		return new WP_REST_Response(
			array(
				'settings'      => $s,
				'default_label' => Shop::default_label(),
				'woocommerce'   => Contacts::has_woocommerce(),
				'blocks'        => function_exists( 'woocommerce_register_additional_checkout_field' ),
				'pending'       => count( Shop::pending() ),
				'last'          => get_option( Shop::LAST, null ),
				'summary'       => $summary,
				'error'         => $error,
				'app'           => Options::app_base(),
			)
		);
	}

	/**
	 * Saves the shop settings.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function shop_save( WP_REST_Request $req ) {
		$in    = (array) $req->get_json_params();
		$was   = Shop::settings();
		$label = isset( $in['optin_label'] ) ? sanitize_text_field( (string) $in['optin_label'] ) : '';
		$new   = array(
			'enabled'     => ! empty( $in['enabled'] ),
			'optin'       => ! empty( $in['optin'] ),
			'optin_label' => $label === Shop::default_label() ? '' : mb_substr( $label, 0, 200 ),
			'carts'       => ! empty( $in['carts'] ),
		);
		Options::update( array( 'shop' => $new ) );
		if ( $new['enabled'] !== $was['enabled'] ) {
			$r = Shop::announce( $new['enabled'] );
			if ( ! $r['ok'] ) {
				return self::fail( $r['error'], $r['code'] >= 400 ? $r['code'] : 502 );
			}
		}
		return self::shop();
	}

	/**
	 * Sends waiting orders and carts now.
	 *
	 * @return WP_REST_Response
	 */
	public static function shop_sync() {
		Shop::flush();
		return self::shop();
	}

	/**
	 * Signup forms.
	 *
	 * @return WP_REST_Response
	 */
	public static function forms() {
		return new WP_REST_Response( Forms::screen() );
	}

	/**
	 * Saves a signup form.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function forms_save( WP_REST_Request $req ) {
		$f = Forms::save( (array) $req->get_json_params() );
		if ( ! $f ) {
			return self::fail( __( 'You have reached the limit of 30 forms. Delete one first.', 'digimail-smtp' ) );
		}
		$out         = Forms::screen();
		$out['form'] = $f;
		return new WP_REST_Response( $out );
	}

	/**
	 * Deletes a signup form.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function forms_delete( WP_REST_Request $req ) {
		Forms::delete( sanitize_key( (string) $req->get_param( 'id' ) ) );
		return new WP_REST_Response( Forms::screen() );
	}

	/**
	 * The preview page of a signup form.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function forms_preview( WP_REST_Request $req ) {
		$in     = (array) $req->get_json_params();
		$device = isset( $in['device'] ) && 'mobile' === $in['device'] ? 'mobile' : 'desktop';
		$form   = isset( $in['form'] ) && is_array( $in['form'] ) ? $in['form'] : array();
		return new WP_REST_Response( array( 'html' => Forms::preview( $form, $device ) ) );
	}
}
