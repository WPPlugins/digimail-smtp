<?php
/**
 * Removes the plugin's data unless "keep data" is on.
 *
 * @package DigiMailSMTP
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$digimail_smtp_settings = get_option( 'digimail_smtp_settings', array() );
if ( is_array( $digimail_smtp_settings ) && ! empty( $digimail_smtp_settings['keep_data'] ) ) {
	return;
}

global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}digimail_smtp_queue" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
foreach ( array( 'digimail_smtp_settings', 'digimail_smtp_token', 'digimail_smtp_status', 'digimail_smtp_db', 'digimail_smtp_revoked', 'digimail_smtp_last_failure', 'digimail_smtp_imported', 'digimail_smtp_contacts', 'digimail_smtp_contacts_last', 'digimail_smtp_guard_log', 'digimail_smtp_guard_stats', 'digimail_smtp_guard_seen', 'digimail_smtp_guard_secret', 'digimail_smtp_guard_allow', 'digimail_smtp_guard_tor', 'digimail_smtp_limit_hit', 'digimail_smtp_review', 'digimail_smtp_design', 'digimail_smtp_shop_events', 'digimail_smtp_shop_last', 'digimail_smtp_forms', 'digimail_smtp_form_stats' ) as $digimail_smtp_option ) {
	delete_option( $digimail_smtp_option );
}
delete_site_transient( 'digimail_smtp_manifest' );
wp_clear_scheduled_hook( 'digimail_smtp_heartbeat' );
wp_clear_scheduled_hook( 'digimail_smtp_queue' );
wp_clear_scheduled_hook( 'digimail_smtp_contacts' );
wp_clear_scheduled_hook( 'digimail_smtp_shop' );
wp_clear_scheduled_hook( 'digimail_smtp_guard_tor' );
