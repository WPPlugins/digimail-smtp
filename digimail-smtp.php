<?php
/**
 * Plugin Name:       DigiMail SMTP – Email Log & Form Spam Guard
 * Plugin URI:        https://digimail.vn
 * Description:       Send WordPress email without setting up SMTP: activate, enter your email, and your site sends mail right away. Email log with real delivery status, background sending, backup connection, email controls, and many sites managed on digimail.vn.
 * Version:           2.8.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            DIGITECH
 * Author URI:        https://digitechvietnam.vn
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       digimail-smtp
 *
 * @package DigiMailSMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DIGIMAIL_SMTP_VERSION', '2.8.0' );
define( 'DIGIMAIL_SMTP_FILE', __FILE__ );
define( 'DIGIMAIL_SMTP_DIR', plugin_dir_path( __FILE__ ) );
define( 'DIGIMAIL_SMTP_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'DigiMailSMTP\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$file = DIGIMAIL_SMTP_DIR . 'includes/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'DigiMailSMTP\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'DigiMailSMTP\\Plugin', 'deactivate' ) );

DigiMailSMTP\Plugin::boot();
