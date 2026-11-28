<?php
/**
 * Wires everything together.
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin bootstrap.
 */
final class Plugin {

	const CRON_HEARTBEAT = 'digimail_smtp_heartbeat';
	const CRON_QUEUE     = 'digimail_smtp_queue';
	const DB_VERSION     = '2';

	/**
	 * Hooks the plugin into WordPress.
	 */
	public static function boot() {
		Mail::init();
		Design::init();
		Controls::init();
		Contacts::init();
		Shop::init();
		Forms::init();
		Guard::init();
		Queue::init();
		Rest::init();
		Health::init();
		if ( is_admin() ) {
			Admin::init();
			Widget::init();
			Review::init();
		}
		if ( file_exists( __DIR__ . '/Updater.php' ) ) {
			Updater::init();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'digimail', Cli::class );
		}
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ) );
		add_action( self::CRON_HEARTBEAT, array( Connect::class, 'heartbeat' ) );
	}

	/**
	 * Loads translations from /languages when present.
	 */
	public static function load_textdomain() {
	}

	/**
	 * On activation: tables, schedules, and a one-time redirect to setup.
	 */
	public static function activate() {
		Queue::install();
		update_option( 'digimail_smtp_db', self::DB_VERSION, false );
		if ( ! wp_next_scheduled( self::CRON_HEARTBEAT ) ) {
			wp_schedule_event( time() + 300, 'twicedaily', self::CRON_HEARTBEAT );
		}
		// Settings from the earlier DigiMail plugin carry over.
		Importer::import_legacy_digimail();
		set_transient( 'digimail_smtp_welcome', 1, 60 );
	}

	/**
	 * On deactivation: stop scheduled work. Data stays until uninstall.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HEARTBEAT );
		wp_clear_scheduled_hook( self::CRON_QUEUE );
		wp_clear_scheduled_hook( Contacts::CRON );
		wp_clear_scheduled_hook( Guard::TOR_CRON );
	}

	/**
	 * Keeps the table and schedules current after an update.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'digimail_smtp_db' ) !== self::DB_VERSION ) {
			Queue::install();
			update_option( 'digimail_smtp_db', self::DB_VERSION, false );
		}
		if ( Options::connected() && ! wp_next_scheduled( self::CRON_HEARTBEAT ) ) {
			wp_schedule_event( time() + 300, 'twicedaily', self::CRON_HEARTBEAT );
		}
	}
}
