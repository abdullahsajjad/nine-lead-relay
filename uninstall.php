<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * Cleans up all plugin data including database tables, options, and transients.
 *
 * @package    Nine_Lead_Relay
 * @since      1.3.0
 */

// If uninstall not called from WordPress, abort.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// Drop custom database tables.
$nine_lead_relay_tables = array(
	$wpdb->prefix . 'nine_lead_relay_connections',
	$wpdb->prefix . 'nine_lead_relay_field_mappings',
	$wpdb->prefix . 'nine_lead_relay_logs',
	$wpdb->prefix . 'nine_lead_relay_form_settings',
);

foreach ( $nine_lead_relay_tables as $nine_lead_relay_table ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $nine_lead_relay_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing plugin tables on uninstall.
}

// Delete plugin options.
$nine_lead_relay_options = array(
	'nine_lead_relay_settings',
	'nine_lead_relay_db_version',
	'nine_lead_relay_last_alert',
);

foreach ( $nine_lead_relay_options as $nine_lead_relay_option ) {
	delete_option( $nine_lead_relay_option );
}

// Delete transients.
delete_transient( 'nine_lead_relay_fields_cache' );
delete_transient( 'nine_lead_relay_tags_cache' );
delete_transient( 'nine_lead_relay_pipelines_cache' );

// Delete any transients matching our prefix pattern.
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk-removing plugin transients on uninstall.
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_nine_lead_relay_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_nine_lead_relay_' ) . '%'
	)
);

// Clear any scheduled cron events.
$nine_lead_relay_log_cleanup_timestamp = wp_next_scheduled( 'nine_lead_relay_log_cleanup' );
if ( $nine_lead_relay_log_cleanup_timestamp ) {
	wp_unschedule_event( $nine_lead_relay_log_cleanup_timestamp, 'nine_lead_relay_log_cleanup' );
}

wp_clear_scheduled_hook( 'nine_lead_relay_process_retries' );
wp_clear_scheduled_hook( 'nine_lead_relay_send_alerts' );

// Flush rewrite rules.
flush_rewrite_rules();
