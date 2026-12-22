<?php
/**
 * Fired during plugin activation.
 *
 * @package    Nine_Lead_Relay
 * @subpackage Nine_Lead_Relay/includes
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 */
class Nine_Lead_Relay_Activator {

	/**
	 * Activate the plugin.
	 *
	 * Creates database tables and sets up initial options.
	 *
	 * @since 1.0.0
	 */
	public static function activate() {
		self::create_tables();
		self::set_default_options();
		self::schedule_cron_events();
		update_option( 'nine_lead_relay_db_version', NINE_LEAD_RELAY_DB_VERSION );
	}

	/**
	 * Run database upgrades when the plugin is updated without reactivation.
	 *
	 * @since 1.5.0
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'nine_lead_relay_db_version' ) === NINE_LEAD_RELAY_DB_VERSION ) {
			return;
		}

		self::create_tables();
		update_option( 'nine_lead_relay_db_version', NINE_LEAD_RELAY_DB_VERSION );
	}

	/**
	 * Schedule cron events.
	 *
	 * @since 1.3.0
	 */
	private static function schedule_cron_events() {
		if ( ! wp_next_scheduled( 'nine_lead_relay_log_cleanup' ) ) {
			wp_schedule_event( time(), 'daily', 'nine_lead_relay_log_cleanup' );
		}
	}

	/**
	 * Create or update the plugin's database tables.
	 *
	 * Uses dbDelta(), which creates missing tables and adds missing columns
	 * and indexes, so the same SQL also upgrades older installs. The SQL
	 * follows dbDelta's format: "CREATE TABLE name (", one column per line,
	 * and two spaces after PRIMARY KEY.
	 *
	 * @since 1.0.0
	 */
	private static function create_tables() {
		global $wpdb;

		$charset_collate     = $wpdb->get_charset_collate();
		$table_connections   = NINE_LEAD_RELAY_TABLE_CONNECTIONS;
		$table_mappings      = NINE_LEAD_RELAY_TABLE_MAPPINGS;
		$table_logs          = NINE_LEAD_RELAY_TABLE_LOGS;
		$table_form_settings = NINE_LEAD_RELAY_TABLE_FORM_SETTINGS;

		$sql = array();

		$sql[] = "CREATE TABLE $table_connections (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  location_id varchar(100) NOT NULL,
  location_name varchar(255) DEFAULT '',
  auth_type varchar(20) NOT NULL DEFAULT 'token',
  access_token text NOT NULL,
  refresh_token text,
  token_expires datetime DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY location_id (location_id),
  KEY auth_type (auth_type)
) $charset_collate;";

		$sql[] = "CREATE TABLE $table_mappings (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id int(11) NOT NULL,
  gf_field_id varchar(50) NOT NULL,
  ghl_field_key varchar(100) NOT NULL,
  ghl_field_type varchar(50) DEFAULT 'standard',
  tag_names text,
  form_enabled tinyint(1) NOT NULL DEFAULT 1,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY form_id (form_id),
  KEY gf_field_id (gf_field_id),
  KEY form_enabled (form_enabled)
) $charset_collate;";

		$sql[] = "CREATE TABLE $table_logs (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id int(11) NOT NULL,
  entry_id bigint(20) unsigned NOT NULL,
  ghl_contact_id varchar(100) DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'pending',
  request_data longtext,
  response_data longtext,
  error_message text,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY form_id (form_id),
  KEY entry_id (entry_id),
  KEY status (status),
  KEY created_at (created_at)
) $charset_collate;";

		$sql[] = "CREATE TABLE $table_form_settings (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id int(11) NOT NULL,
  create_opportunity tinyint(1) NOT NULL DEFAULT 0,
  pipeline_id varchar(100) DEFAULT '',
  pipeline_stage_id varchar(100) DEFAULT '',
  tags text,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY form_id (form_id)
) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Set default plugin options.
	 *
	 * @since 1.0.0
	 */
	private static function set_default_options() {
		$default_options = array(
			'email_notifications_enabled' => '1',
			'notification_email'          => get_option( 'admin_email' ),
			'version'                     => NINE_LEAD_RELAY_VERSION,
		);

		// Only set if option doesn't exist.
		if ( ! get_option( 'nine_lead_relay_settings' ) ) {
			add_option( 'nine_lead_relay_settings', $default_options );
		}

	}
}
