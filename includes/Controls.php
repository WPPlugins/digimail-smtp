<?php
/**
 * Email controls: turn off WordPress's default notification emails.
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Each control is on (the email is sent) unless switched off.
 */
final class Controls {

	/**
	 * The controls, grouped for the settings screen.
	 *
	 * @return array<string, array{group:string,label:string,hint:string}>
	 */
	public static function all() {
		return array(
			'comment_author'       => array(
				'group' => __( 'Comments', 'digimail-smtp' ),
				'label' => __( 'Tell post authors about new comments', 'digimail-smtp' ),
				'hint'  => '',
			),
			'comment_moderation'   => array(
				'group' => __( 'Comments', 'digimail-smtp' ),
				'label' => __( 'Tell administrators about comments awaiting moderation', 'digimail-smtp' ),
				'hint'  => '',
			),
			'new_user_admin'       => array(
				'group' => __( 'Accounts', 'digimail-smtp' ),
				'label' => __( 'Tell administrators about new user registrations', 'digimail-smtp' ),
				'hint'  => '',
			),
			'new_user_user'        => array(
				'group' => __( 'Accounts', 'digimail-smtp' ),
				'label' => __( 'Send login details to new users', 'digimail-smtp' ),
				'hint'  => __( 'If off, new users must use Lost your password themselves.', 'digimail-smtp' ),
			),
			'password_changed'     => array(
				'group' => __( 'Accounts', 'digimail-smtp' ),
				'label' => __( 'Tell users when their password changes', 'digimail-smtp' ),
				'hint'  => __( 'Recommended: helps spot hijacked accounts.', 'digimail-smtp' ),
			),
			'password_reset_admin' => array(
				'group' => __( 'Accounts', 'digimail-smtp' ),
				'label' => __( 'Tell administrators when a user resets their password', 'digimail-smtp' ),
				'hint'  => '',
			),
			'email_changed'        => array(
				'group' => __( 'Accounts', 'digimail-smtp' ),
				'label' => __( 'Tell users when their account email changes', 'digimail-smtp' ),
				'hint'  => __( 'Recommended: helps spot hijacked accounts.', 'digimail-smtp' ),
			),
			'admin_email_changed'  => array(
				'group' => __( 'Accounts', 'digimail-smtp' ),
				'label' => __( 'Notify when the site admin email changes', 'digimail-smtp' ),
				'hint'  => '',
			),
			'core_update_email'     => array(
				'group' => __( 'Automatic updates', 'digimail-smtp' ),
				'label' => __( 'Notify when WordPress updates itself', 'digimail-smtp' ),
				'hint'  => __( 'Emails about failed updates are still sent.', 'digimail-smtp' ),
			),
			'plugin_update_email'   => array(
				'group' => __( 'Automatic updates', 'digimail-smtp' ),
				'label' => __( 'Notify when plugins update themselves', 'digimail-smtp' ),
				'hint'  => '',
			),
			'theme_update_email'    => array(
				'group' => __( 'Automatic updates', 'digimail-smtp' ),
				'label' => __( 'Notify when themes update themselves', 'digimail-smtp' ),
				'hint'  => '',
			),
		);
	}

	/**
	 * Whether an email is switched off.
	 *
	 * @param string $key Control.
	 * @return bool
	 */
	public static function off( $key ) {
		$c = Options::get( 'controls' );
		return isset( $c[ $key ] ) && false === $c[ $key ];
	}

	/**
	 * Applies the switches.
	 */
	public static function init() {
		$no = '__return_false';
		if ( self::off( 'comment_author' ) ) {
			add_filter( 'notify_post_author', $no, PHP_INT_MAX );
		}
		if ( self::off( 'comment_moderation' ) ) {
			add_filter( 'notify_moderator', $no, PHP_INT_MAX );
		}
		if ( self::off( 'new_user_admin' ) ) {
			add_filter( 'wp_send_new_user_notification_to_admin', $no, PHP_INT_MAX );
		}
		if ( self::off( 'new_user_user' ) ) {
			add_filter( 'wp_send_new_user_notification_to_user', $no, PHP_INT_MAX );
		}
		if ( self::off( 'password_changed' ) ) {
			add_filter( 'send_password_change_email', $no, PHP_INT_MAX );
		}
		if ( self::off( 'password_reset_admin' ) ) {
			add_action(
				'init',
				static function () {
					remove_action( 'after_password_reset', 'wp_password_change_notification' );
				}
			);
		}
		if ( self::off( 'email_changed' ) ) {
			add_filter( 'send_email_change_email', $no, PHP_INT_MAX );
		}
		if ( self::off( 'admin_email_changed' ) ) {
			add_filter( 'send_site_admin_email_change_email', $no, PHP_INT_MAX );
		}
		if ( self::off( 'core_update_email' ) ) {
			add_filter(
				'auto_core_update_send_email',
				static function ( $send, $type ) {
					return in_array( $type, array( 'fail', 'critical' ), true ) ? $send : false;
				},
				PHP_INT_MAX,
				2
			);
		}
		if ( self::off( 'plugin_update_email' ) ) {
			add_filter( 'auto_plugin_update_send_email', $no, PHP_INT_MAX );
		}
		if ( self::off( 'theme_update_email' ) ) {
			add_filter( 'auto_theme_update_send_email', $no, PHP_INT_MAX );
		}
	}
}
