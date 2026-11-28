<?php
/**
 * Connecting the site to DigiMail.
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Quick start (email + code), approval on digimail.vn, heartbeat, disconnect.
 */
final class Connect {

	/**
	 * Site address and name sent to DigiMail.
	 *
	 * @return array{site_url:string,site_name:string}
	 */
	private static function site() {
		return array(
			'site_url'  => home_url(),
			'site_name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
	}

	/**
	 * Asks DigiMail to email a code.
	 *
	 * @param string $email Address.
	 * @return array API result.
	 */
	public static function start( $email ) {
		$r = Api::request( 'POST', '/v1/wp/start', array_merge( array( 'email' => $email ), self::site() ), false );
		if ( $r['ok'] ) {
			set_transient(
				'digimail_smtp_pending_' . get_current_user_id(),
				array(
					'request_id' => $r['data']['request_id'],
					'email'      => $email,
				),
				15 * MINUTE_IN_SECONDS
			);
		}
		return $r;
	}

	/**
	 * Sends the code back; on success the site is connected.
	 *
	 * @param string $code Six digits.
	 * @return array API result.
	 */
	public static function verify( $code ) {
		$pending = get_transient( 'digimail_smtp_pending_' . get_current_user_id() );
		if ( ! is_array( $pending ) ) {
			return array(
				'ok'    => false,
				'error' => __( 'The code has expired. Enter your email again to get a new one.', 'digimail-smtp' ),
			);
		}
		$r = Api::request(
			'POST',
			'/v1/wp/verify',
			array(
				'request_id' => $pending['request_id'],
				'code'       => $code,
			),
			false
		);
		if ( $r['ok'] ) {
			delete_transient( 'digimail_smtp_pending_' . get_current_user_id() );
			self::connected( $r['data']['token'] );
		}
		return $r;
	}

	/**
	 * Address of the approval page on digimail.vn (PKCE: the secret stays here).
	 *
	 * @return string
	 */
	public static function approval_url() {
		$verifier = wp_generate_password( 64, false, false );
		$state    = wp_generate_password( 24, false, false );
		set_transient(
			'digimail_smtp_pkce_' . get_current_user_id(),
			array(
				'verifier' => $verifier,
				'state'    => $state,
			),
			20 * MINUTE_IN_SECONDS
		);
		$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE.
		$site      = self::site();
		return add_query_arg(
			array(
				'site'      => rawurlencode( $site['site_url'] ),
				'name'      => rawurlencode( $site['site_name'] ),
				'return'    => rawurlencode( admin_url( 'admin.php?page=digimail-smtp' ) ),
				'challenge' => $challenge,
				'state'     => $state,
			),
			Options::app_base() . '/ket-noi-website'
		);
	}

	/**
	 * Back from digimail.vn with a code: trade it for the site key.
	 *
	 * @param string $code  Code.
	 * @param string $state State we sent.
	 * @return true|string True, or why it failed.
	 */
	public static function finish_approval( $code, $state ) {
		$pkce = get_transient( 'digimail_smtp_pkce_' . get_current_user_id() );
		if ( ! is_array( $pkce ) || ! hash_equals( $pkce['state'], (string) $state ) ) {
			return __( 'The connection session expired. Click Reconnect.', 'digimail-smtp' );
		}
		delete_transient( 'digimail_smtp_pkce_' . get_current_user_id() );
		$r = Api::request(
			'POST',
			'/v1/wp/exchange',
			array(
				'code'     => $code,
				'verifier' => $pkce['verifier'],
				'site_url' => home_url(),
			),
			false
		);
		if ( ! $r['ok'] ) {
			return $r['error'];
		}
		self::connected( $r['data']['token'] );
		return true;
	}

	/**
	 * Saves the key and loads the sender.
	 *
	 * @param string $token Site key.
	 */
	private static function connected( $token ) {
		Options::set_token( $token );
		delete_option( 'digimail_smtp_revoked' );
		Api::refresh_status();
		self::heartbeat();
		if ( ! wp_next_scheduled( Plugin::CRON_HEARTBEAT ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'twicedaily', Plugin::CRON_HEARTBEAT );
		}
		// Anything that waited for a connection can go now.
		if ( Queue::count( 'queued' ) > 0 ) {
			Queue::kick();
		}
	}

	/**
	 * Disconnects and forgets the key.
	 */
	public static function disconnect() {
		if ( Options::connected() ) {
			Api::post( '/v1/wp/disconnect' );
		}
		delete_option( Options::TOKEN );
		delete_option( Options::STATUS );
		delete_option( 'digimail_smtp_revoked' );
		wp_clear_scheduled_hook( Plugin::CRON_HEARTBEAT );
	}

	/**
	 * Tells DigiMail the site's versions and settings; refreshes the sender.
	 */
	public static function heartbeat() {
		if ( ! Options::connected() ) {
			return;
		}
		if ( Guard::enabled() ) {
			Guard::refresh_tor();
		}
		global $wp_version;
		$s = Options::all();
		// What the service needs: the plugin version (update notices), mail
		// stuck on the site (failure alerts) and the spam guard's counts.
		$info = array(
			'plugin' => DIGIMAIL_SMTP_VERSION,
			'queued' => Queue::count( 'queued' ),
			'failed' => Queue::count( 'failed' ),
			'guard'  => array_intersect_key( Guard::summary(), array_flip( array( 'enabled', 'blocked', 'checked', 'blocked_7d', 'checked_7d' ) ) ),
		);
		// Diagnostics for DigiMail support, only when the site owner turns them on.
		if ( ! empty( $s['diagnostics'] ) ) {
			$info += array(
				'wordpress'   => $wp_version,
				'php'         => PHP_VERSION,
				'multisite'   => is_multisite(),
				'locale'      => get_locale(),
				'woocommerce' => defined( 'WC_VERSION' ) ? WC_VERSION : null,
				'background'  => (bool) $s['queue'],
				'backup'      => (bool) $s['backup']['enabled'],
				'controls'    => array_keys( array_filter( $s['controls'], static fn( $v ) => false === $v ) ),
				'conflicts'   => Admin::conflicts(),
			);
		}
		$r = Api::post(
			'/v1/wp/heartbeat',
			array(
				'site_name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'info'      => $info,
			)
		);
		if ( $r['ok'] && isset( $r['data']['sender'] ) ) {
			$status           = Options::status();
			$status['sender'] = $r['data']['sender'];
			if ( isset( $r['data']['account'] ) && is_array( $r['data']['account'] ) ) {
				// Emails sent and the limits, for the "limit nearly used" notice.
				$status['account'] = $r['data']['account'];
			}
			Options::set_status( $status );
		}
	}
}
