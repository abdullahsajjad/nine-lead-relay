<?php
/**
 * Plugin Name: Nine Lead Relay for Gravity Forms and HighLevel
 * Plugin URI: https://wpleadrelay.com/
 * Description: Send Gravity Forms entries to your HighLevel CRM as contacts, with field mapping, tags and opportunities.
 * Version: 1.10.0
 * Author: Abdullah Sajjad
 * Author URI: https://www.abdullahsajjad.dev/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: nine-lead-relay
 * Domain Path: /languages
 * Requires at least: 6.2
 * Requires PHP: 7.4
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Currently plugin version.
 */
define( 'NINE_LEAD_RELAY_VERSION', '1.10.0' );

/**
 * Database schema version. Bump when tables change to trigger maybe_upgrade().
 */
define( 'NINE_LEAD_RELAY_DB_VERSION', '1.10.0' );

/**
 * Plugin directory path.
 */
define( 'NINE_LEAD_RELAY_PATH', plugin_dir_path( __FILE__ ) );

/**
 * Plugin directory URL.
 */
define( 'NINE_LEAD_RELAY_URL', plugin_dir_url( __FILE__ ) );

/**
 * Plugin basename.
 */
define( 'NINE_LEAD_RELAY_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Database table names.
 */
global $wpdb;
define( 'NINE_LEAD_RELAY_TABLE_CONNECTIONS', $wpdb->prefix . 'nine_lead_relay_connections' );
define( 'NINE_LEAD_RELAY_TABLE_MAPPINGS', $wpdb->prefix . 'nine_lead_relay_field_mappings' );
define( 'NINE_LEAD_RELAY_TABLE_LOGS', $wpdb->prefix . 'nine_lead_relay_logs' );
define( 'NINE_LEAD_RELAY_TABLE_FORM_SETTINGS', $wpdb->prefix . 'nine_lead_relay_form_settings' );

require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-retry.php';

/**
 * The code that runs during plugin activation.
 */
function nine_lead_relay_activate() {
	require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-activator.php';
	Nine_Lead_Relay_Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 */
function nine_lead_relay_deactivate() {
	require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-deactivator.php';
	Nine_Lead_Relay_Deactivator::deactivate();
}

register_activation_hook( __FILE__, 'nine_lead_relay_activate' );
register_deactivation_hook( __FILE__, 'nine_lead_relay_deactivate' );

/**
 * Upgrade the database schema when the plugin is updated without reactivation.
 */
function nine_lead_relay_maybe_upgrade() {
	require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-activator.php';
	Nine_Lead_Relay_Activator::maybe_upgrade();
}
add_action( 'admin_init', 'nine_lead_relay_maybe_upgrade' );

/**
 * Check for Gravity Forms dependency.
 */
function nine_lead_relay_check_dependencies() {
	if ( ! class_exists( 'GFForms' ) ) {
		add_action( 'admin_notices', 'nine_lead_relay_missing_gf_notice' );
		return false;
	}
	return true;
}

/**
 * Display admin notice if Gravity Forms is not active.
 */
function nine_lead_relay_missing_gf_notice() {
	?>
	<div class="notice notice-error">
		<p>
			<?php
			echo wp_kses_post(
				sprintf(
					/* translators: %s: Gravity Forms plugin name */
					__( '<strong>Nine Lead Relay for Gravity Forms and HighLevel</strong> requires %s to be installed and activated.', 'nine-lead-relay' ),
					'<a href="https://www.gravityforms.com/" target="_blank">Gravity Forms</a>'
				)
			);
			?>
		</p>
	</div>
	<?php
}

/**
 * Begin execution of the plugin.
 */
function nine_lead_relay_run() {
	// Check dependencies first.
	if ( ! nine_lead_relay_check_dependencies() ) {
		return;
	}

	// Load the admin class.
	require_once NINE_LEAD_RELAY_PATH . 'admin/class-nine-lead-relay-admin.php';

	// Initialize admin.
	$plugin_admin = new Nine_Lead_Relay_Admin();

	// Load and initialize form handler.
	require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-form-handler.php';
	$form_handler = new Nine_Lead_Relay_Form_Handler();

	// Automatic retries and failure emails.
	Nine_Lead_Relay_Retry::register();
}

add_action( 'plugins_loaded', 'nine_lead_relay_run' );

/**
 * Handle log cleanup cron event.
 *
 * Deletes log entries older than 90 days to prevent database bloat.
 *
 * @since 1.3.0
 */
function nine_lead_relay_log_cleanup() {
	global $wpdb;

	$table = NINE_LEAD_RELAY_TABLE_LOGS;
	$days  = apply_filters( 'nine_lead_relay_log_retention_days', 90 );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			'DELETE FROM %i WHERE created_at < %s',
			$table,
			gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) )
		)
	);

	// Safety net in case a retry or email event was lost.
	nine_lead_relay_maybe_upgrade();
	Nine_Lead_Relay_Retry::resume();
}
add_action( 'nine_lead_relay_log_cleanup', 'nine_lead_relay_log_cleanup' );
