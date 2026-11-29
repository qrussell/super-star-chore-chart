<?php
/**
 * Runs when the plugin is deleted from the Plugins screen. Data is only removed
 * when "Delete all ... when the plugin is deleted" is ticked in Settings → Chore Chart.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;

$opts = get_option( 'sscc_settings', [] );
if ( empty( $opts['delete_on_uninstall'] ) ) return;

global $wpdb;
foreach ( [ 'sscc_users', 'sscc_families', 'sscc_members', 'sscc_chart_data', 'sscc_archives', 'sscc_magic_tokens' ] as $table ) {
    $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL
}
delete_option( 'sscc_settings' );
delete_option( 'sscc_db_version' );
