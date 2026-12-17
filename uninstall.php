<?php
/**
 * Uninstall: removes data only if the site owner asked for it (Settings → Consent log → Uninstall).
 * The consent log is legal evidence, so it is kept by default.
 *
 * @package Crumbgate
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'crumbgate_purge_log' );

$crumbgate_settings = get_option( 'crumbgate_settings', array() );
if ( empty( $crumbgate_settings['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;
foreach ( array( 'crumbgate_log', 'crumbgate_snapshots' ) as $crumbgate_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $crumbgate_table ) );
}
foreach ( array( 'crumbgate_settings', 'crumbgate_db_version', 'crumbgate_salt', 'crumbgate_snapshots_known', 'crumbgate_last_scan' ) as $crumbgate_option ) {
	delete_option( $crumbgate_option );
}
delete_transient( 'crumbgate_activation_redirect' );
