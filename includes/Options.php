<?php
/**
 * Settings, the site key, and the sender DigiMail assigned.
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin settings.
 *
 * Constants in wp-config.php win over saved values, so agencies can keep the
 * key out of the database:
 *   define( 'DIGIMAIL_SMTP_TOKEN', 'dm_...' );
 */
final class Options {

	const KEY    = 'digimail_smtp_settings';
	const TOKEN  = 'digimail_smtp_token';
	const STATUS = 'digimail_smtp_status';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'from_name'       => '',
			'force_from_name' => false,
			'queue'           => false,
			'backup'          => array(
				'enabled'    => false,
				'host'       => '',
				'port'       => 587,
				'encryption' => 'tls',
				'username'   => '',
				'password'   => '',
				'from_email' => '',
			),
			'controls'        => array(),
			'capture'         => array(
				'enabled'     => false,
				'forms'       => true,
				'woocommerce' => true,
			),
			'shop'            => array(
				'enabled'     => false,
				'optin'       => true,
				'optin_label' => '',
				'carts'       => true,
			),
			'guard'           => array(
				'enabled' => true,
				'akismet' => false,
				'core'    => true,
				'badge'   => true,
			),
			'keep_data'       => false,
			'diagnostics'     => false,
			'debug'           => false,
		);
	}

	/**
	 * All settings, merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::KEY, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$out   = array_merge( self::defaults(), $saved );
		$out['backup'] = array_merge( self::defaults()['backup'], is_array( $out['backup'] ) ? $out['backup'] : array() );
		$out['controls'] = is_array( $out['controls'] ) ? $out['controls'] : array();
		$out['capture']  = array_merge( self::defaults()['capture'], is_array( $out['capture'] ) ? $out['capture'] : array() );
		$out['guard']    = array_merge( self::defaults()['guard'], is_array( $out['guard'] ) ? $out['guard'] : array() );
		return $out;
	}

	/**
	 * One setting.
	 *
	 * @param string $name Setting name.
	 * @return mixed
	 */
	public static function get( $name ) {
		$all = self::all();
		return isset( $all[ $name ] ) ? $all[ $name ] : null;
	}

	/**
	 * Saves settings (already sanitized).
	 *
	 * @param array $values New values.
	 */
	public static function update( array $values ) {
		update_option( self::KEY, array_merge( self::all(), $values ), false );
	}

	/**
	 * The site key.
	 *
	 * @return string
	 */
	public static function token() {
		if ( defined( 'DIGIMAIL_SMTP_TOKEN' ) && DIGIMAIL_SMTP_TOKEN ) {
			return (string) DIGIMAIL_SMTP_TOKEN;
		}
		return (string) get_option( self::TOKEN, '' );
	}

	/**
	 * Whether the key comes from wp-config.php.
	 *
	 * @return bool
	 */
	public static function token_from_constant() {
		return defined( 'DIGIMAIL_SMTP_TOKEN' ) && DIGIMAIL_SMTP_TOKEN;
	}

	/**
	 * Saves the site key.
	 *
	 * @param string $token Key.
	 */
	public static function set_token( $token ) {
		update_option( self::TOKEN, $token, false );
	}

	/**
	 * Whether the site is connected to DigiMail.
	 *
	 * @return bool
	 */
	public static function connected() {
		return 0 === strpos( self::token(), 'dm_' );
	}

	/**
	 * DigiMail API address (overridable for development).
	 *
	 * @return string
	 */
	public static function api_base() {
		$base = defined( 'DIGIMAIL_SMTP_API' ) ? DIGIMAIL_SMTP_API : 'https://api.digimail.vn';
		return untrailingslashit( (string) apply_filters( 'digimail_smtp_api_base', $base ) );
	}

	/**
	 * DigiMail web app address.
	 *
	 * @return string
	 */
	public static function app_base() {
		$base = defined( 'DIGIMAIL_SMTP_APP' ) ? DIGIMAIL_SMTP_APP : 'https://digimail.vn';
		return untrailingslashit( (string) apply_filters( 'digimail_smtp_app_base', $base ) );
	}

	/**
	 * Last status DigiMail returned (sender, quota, links).
	 *
	 * @return array
	 */
	public static function status() {
		$s = get_option( self::STATUS, array() );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Caches the status.
	 *
	 * @param array $status Status from DigiMail.
	 */
	public static function set_status( array $status ) {
		$status['fetched_at'] = time();
		update_option( self::STATUS, $status, false );
	}

	/**
	 * The sender to use: {mode, email, name, reply_to}.
	 *
	 * @return array
	 */
	public static function sender() {
		$s = self::status();
		return isset( $s['sender'] ) && is_array( $s['sender'] ) ? $s['sender'] : array();
	}

	/**
	 * Encrypts a secret with the site's salts (backup SMTP password).
	 *
	 * @param string $plain Secret.
	 * @return string
	 */
	public static function seal( $plain ) {
		if ( '' === $plain || ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return $plain;
		}
		$key   = sodium_crypto_generichash( wp_salt( 'auth' ) . 'digimail-smtp', '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return 'enc:' . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, $key ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Reverses seal().
	 *
	 * @param string $sealed Stored value.
	 * @return string
	 */
	public static function unseal( $sealed ) {
		if ( 0 !== strpos( (string) $sealed, 'enc:' ) || ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
			return (string) $sealed;
		}
		$raw   = base64_decode( substr( $sealed, 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$key   = sodium_crypto_generichash( wp_salt( 'auth' ) . 'digimail-smtp', '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
		$nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $nonce, $key );
		return false === $plain ? '' : $plain;
	}
}
