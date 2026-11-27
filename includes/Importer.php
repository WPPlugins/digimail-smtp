<?php
/**
 * One-click import from other SMTP plugins.
 *
 * The old SMTP server becomes the backup connection, so switching costs
 * nothing: DigiMail sends, the old server takes over if DigiMail cannot.
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Reads other plugins' saved settings.
 */
final class Importer {

	/**
	 * Supported sources and where their settings live.
	 */
	const SOURCES = array(
		'wp-mail-smtp' => array( 'WP Mail SMTP', 'wp_mail_smtp' ),
		'easy-wp-smtp' => array( 'Easy WP SMTP', 'swpsmtp_options' ),
		'easy-wp-smtp-2' => array( 'Easy WP SMTP', 'easy_wp_smtp' ),
		'post-smtp'    => array( 'Post SMTP', 'postman_options' ),
		'fluent-smtp'  => array( 'FluentSMTP', 'fluentmail-settings' ),
		'smtp-mailer'  => array( 'SMTP Mailer', 'smtp_mailer_options' ),
	);

	/**
	 * Sources with saved settings on this site.
	 *
	 * @return array<int, array{key:string,name:string,smtp:bool}>
	 */
	public static function available() {
		$out = array();
		foreach ( self::SOURCES as $key => $src ) {
			$data = self::read( $key );
			if ( $data ) {
				$out[] = array(
					'key'  => $key,
					'name' => $src[0],
					'smtp' => '' !== $data['host'],
				);
			}
		}
		return $out;
	}

	/**
	 * Imports one source.
	 *
	 * @param string $key Source.
	 * @return true|string
	 */
	public static function import( $key ) {
		$data = self::read( $key );
		if ( ! $data ) {
			return __( 'No settings found to import.', 'digimail-smtp' );
		}
		$values = array();
		if ( '' !== $data['from_name'] ) {
			$values['from_name'] = $data['from_name'];
		}
		if ( '' !== $data['host'] ) {
			$values['backup'] = array(
				'enabled'    => '' === $data['username'] || '' !== $data['password'],
				'host'       => $data['host'],
				'port'       => $data['port'] ? $data['port'] : 587,
				'encryption' => $data['encryption'],
				'username'   => $data['username'],
				'password'   => '' !== $data['password'] ? Options::seal( $data['password'] ) : '',
				'from_email' => $data['from_email'],
			);
		}
		if ( $data['controls'] ) {
			$values['controls'] = $data['controls'];
		}
		Options::update( $values );
		update_option( 'digimail_smtp_imported', array( 'from' => $key, 'at' => time() ), false );
		return true;
	}

	/**
	 * Normalized settings of a source, or null.
	 *
	 * @param string $key Source.
	 * @return array|null
	 */
	private static function read( $key ) {
		if ( ! isset( self::SOURCES[ $key ] ) ) {
			return null;
		}
		$o = get_option( self::SOURCES[ $key ][1] );
		if ( empty( $o ) || ! is_array( $o ) ) {
			return null;
		}
		$d = array(
			'from_email' => '',
			'from_name'  => '',
			'host'       => '',
			'port'       => 0,
			'encryption' => 'tls',
			'username'   => '',
			'password'   => '',
			'controls'   => array(),
		);
		$g   = static fn( $a, $path, $def = '' ) => self::dig( $a, $path, $def );
		$enc = static function ( $v ) {
			$v = strtolower( (string) $v );
			return in_array( $v, array( 'ssl', 'tls' ), true ) ? $v : 'none';
		};
		switch ( $key ) {
			case 'wp-mail-smtp':
			case 'easy-wp-smtp-2':
				$d['from_email'] = $g( $o, 'mail.from_email' );
				$d['from_name']  = $g( $o, 'mail.from_name' );
				if ( 'smtp' === $g( $o, 'mail.mailer' ) ) {
					$d['host']       = $g( $o, 'smtp.host' );
					$d['port']       = (int) $g( $o, 'smtp.port', 0 );
					$d['encryption'] = $enc( $g( $o, 'smtp.encryption' ) );
					$d['username']   = $g( $o, 'smtp.user' );
					// Newer versions encrypt the password with their own key.
					$pass          = (string) $g( $o, 'smtp.pass' );
					$d['password'] = self::looks_plain( $pass ) ? $pass : '';
				}
				$map = array(
					'dis_comments_awaiting_moderation' => 'comment_moderation',
					'dis_comments_published'           => 'comment_author',
					'dis_new_user_created_to_admin'    => 'new_user_admin',
					'dis_new_user_created_to_user'     => 'new_user_user',
					'dis_password_reset_admin'         => 'password_reset_admin',
					'dis_password_changed'             => 'password_changed',
					'dis_email_changed'                => 'email_changed',
					'dis_auto_updates_plugin_status'   => 'plugin_update_email',
					'dis_auto_updates_theme_status'    => 'theme_update_email',
					'dis_auto_updates_status'          => 'core_update_email',
				);
				foreach ( $map as $theirs => $ours ) {
					if ( $g( $o, 'control.' . $theirs, false ) ) {
						$d['controls'][ $ours ] = false;
					}
				}
				break;
			case 'easy-wp-smtp':
				$d['from_email'] = $g( $o, 'from_email_field' );
				$d['from_name']  = $g( $o, 'from_name_field' );
				$d['host']       = $g( $o, 'smtp_settings.host' );
				$d['port']       = (int) $g( $o, 'smtp_settings.port', 0 );
				$d['encryption'] = $enc( $g( $o, 'smtp_settings.type_encryption' ) );
				$d['username']   = $g( $o, 'smtp_settings.username' );
				$pass            = (string) $g( $o, 'smtp_settings.password' );
				$dec             = base64_decode( $pass, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- how Easy WP SMTP 1.x stored it.
				$d['password']   = false !== $dec && self::looks_plain( $dec ) ? $dec : '';
				break;
			case 'post-smtp':
				$d['from_email'] = $g( $o, 'sender_email' );
				$d['from_name']  = $g( $o, 'sender_name' );
				if ( in_array( $g( $o, 'transport_type' ), array( 'smtp', '' ), true ) ) {
					$d['host']       = $g( $o, 'hostname' );
					$d['port']       = (int) $g( $o, 'port', 0 );
					$d['encryption'] = $enc( $g( $o, 'enc_type' ) );
					$d['username']   = $g( $o, 'basic_auth_username' );
					$dec             = base64_decode( (string) $g( $o, 'basic_auth_password' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- how Post SMTP stores it.
					$d['password']   = false !== $dec && self::looks_plain( $dec ) ? $dec : '';
				}
				break;
			case 'fluent-smtp':
				$conns = isset( $o['connections'] ) && is_array( $o['connections'] ) ? $o['connections'] : array();
				foreach ( $conns as $c ) {
					$p = isset( $c['provider_settings'] ) ? $c['provider_settings'] : array();
					if ( '' === $d['from_email'] ) {
						$d['from_email'] = $g( $p, 'sender_email' );
						$d['from_name']  = $g( $p, 'sender_name' );
					}
					if ( 'smtp' === $g( $p, 'provider' ) && '' === $d['host'] ) {
						$d['host']       = $g( $p, 'host' );
						$d['port']       = (int) $g( $p, 'port', 0 );
						$d['encryption'] = $enc( $g( $p, 'encryption' ) );
						$d['username']   = $g( $p, 'username' );
						$pass            = (string) $g( $p, 'password' );
						$d['password']   = self::looks_plain( $pass ) ? $pass : '';
					}
				}
				break;
			case 'smtp-mailer':
				$d['from_email'] = $g( $o, 'from_email' );
				$d['from_name']  = $g( $o, 'from_name' );
				$d['host']       = $g( $o, 'smtp_host' );
				$d['port']       = (int) $g( $o, 'smtp_port', 0 );
				$d['encryption'] = $enc( $g( $o, 'type_of_encryption' ) );
				$d['username']   = $g( $o, 'smtp_username' );
				$dec             = base64_decode( (string) $g( $o, 'smtp_password' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- how SMTP Mailer stores it.
				$d['password']   = false !== $dec && self::looks_plain( $dec ) ? $dec : '';
				break;
		}
		$d['host'] = trim( (string) $d['host'] );
		if ( '' === $d['host'] && '' === $d['from_name'] && ! $d['controls'] ) {
			return null;
		}
		return $d;
	}

	/**
	 * A value from nested arrays by "a.b.c".
	 *
	 * @param array  $a    Data.
	 * @param string $path Path.
	 * @param mixed  $def  Default.
	 * @return mixed
	 */
	private static function dig( $a, $path, $def = '' ) {
		foreach ( explode( '.', $path ) as $k ) {
			if ( ! is_array( $a ) || ! array_key_exists( $k, $a ) ) {
				return $def;
			}
			$a = $a[ $k ];
		}
		return is_string( $a ) ? trim( $a ) : $a;
	}

	/**
	 * Whether a decoded password looks like real text, not ciphertext.
	 *
	 * @param string $s Value.
	 * @return bool
	 */
	private static function looks_plain( $s ) {
		return '' !== $s && strlen( $s ) < 200 && (bool) preg_match( '/^[\x20-\x7E]+$/', $s );
	}

	/**
	 * Carries over the sender name of the earlier DigiMail plugin (1.x).
	 */
	public static function import_legacy_digimail() {
		$old = get_option( 'digimail_settings' );
		if ( ! is_array( $old ) || get_option( Options::KEY ) ) {
			return;
		}
		if ( ! empty( $old['from_name'] ) ) {
			Options::update( array( 'from_name' => sanitize_text_field( $old['from_name'] ) ) );
		}
	}
}
