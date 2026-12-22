<?php
/**
 * Fired during plugin deactivation.
 *
 * @package    Nine_Lead_Relay
 * @subpackage Nine_Lead_Relay/includes
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fired during plugin deactivation.
 *
 * This class defines all code necessary to run during the plugin's deactivation.
 */
class Nine_Lead_Relay_Deactivator {

	/**
	 * Deactivate the plugin.
	 *
	 * Cleans up scheduled events only. Database tables and data are preserved
	 * so user doesn't lose their connections and mappings.
	 *
	 * @since 1.0.0
	 */
	public static function deactivate() {
		// Clear any scheduled cron events.
		$cron_events = array( 'nine_lead_relay_log_cleanup' );
		foreach ( $cron_events as $event ) {
			$timestamp = wp_next_scheduled( $event );
			if ( $timestamp ) {
				wp_unschedule_event( $timestamp, $event );
			}
		}

		// Clear transient caches.
		delete_transient( 'nine_lead_relay_fields_cache' );
		delete_transient( 'nine_lead_relay_tags_cache' );

		// Clear the callback rewrite rule left by earlier versions.
		flush_rewrite_rules();
	}
}
