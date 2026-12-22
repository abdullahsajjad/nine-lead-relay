<?php
/**
 * HighLevel Form Submission Handler
 *
 * Handles Gravity Forms submission and sends data to GoHighLevel.
 *
 * @package    Nine_Lead_Relay
 * @subpackage Nine_Lead_Relay/includes
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HighLevel Form Handler Class
 */
class Nine_Lead_Relay_Form_Handler {

	/**
	 * Initialize the class.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		// Hook into Gravity Forms after submission.
		add_action( 'gform_after_submission', array( $this, 'handle_submission' ), 10, 2 );

		// Hook into entry status changes, to send entries marked "Not Spam".
		add_action( 'gform_update_status', array( $this, 'handle_status_change' ), 10, 3 );
	}

	/**
	 * Handle Gravity Forms submission.
	 *
	 * @since 1.0.0
	 * @param array $entry Entry data.
	 * @param array $form  Form data.
	 */
	public function handle_submission( $entry, $form ) {
		// Gravity Forms fires gform_after_submission for spam entries too.
		// They are held back unless someone marks them "Not Spam".
		if ( isset( $entry['status'] ) && 'spam' === $entry['status'] ) {
			return;
		}

		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-field-mapper.php';
		$mapper = new Nine_Lead_Relay_Field_Mapper();

		// Check if form integration is enabled. A paused form is skipped
		// silently and produces no log entry (unchanged behavior).
		if ( ! $mapper->is_form_enabled( $form['id'] ) ) {
			return;
		}

		// Run the full sequence and insert a new log row with the outcome.
		$result = $this->process_entry( $entry, $form );

		$this->log_submission(
			$form['id'],
			$entry['id'],
			$result['contact_id'],
			$result['status'],
			$result['request_data'],
			$result['response_data'],
			$result['error_message']
		);
	}

	/**
	 * Send an entry that was held back as spam once it is marked "Not Spam".
	 *
	 * Entries that already have a log row were handled before (sent, or failed
	 * and waiting for a retry), so they are skipped to avoid a second contact
	 * update or a duplicate opportunity.
	 *
	 * @since 1.9.1
	 * @param int    $entry_id    Entry ID.
	 * @param string $status      New entry status.
	 * @param string $prev_status Previous entry status.
	 */
	public function handle_status_change( $entry_id, $status, $prev_status ) {
		if ( 'spam' !== $prev_status || 'active' !== $status || ! class_exists( 'GFAPI' ) ) {
			return;
		}

		if ( $this->has_log( $entry_id ) ) {
			return;
		}

		$entry = GFAPI::get_entry( $entry_id );

		if ( is_wp_error( $entry ) || empty( $entry['form_id'] ) ) {
			return;
		}

		$form = GFAPI::get_form( $entry['form_id'] );

		if ( empty( $form ) ) {
			return;
		}

		$this->handle_submission( $entry, $form );
	}

	/**
	 * Whether an entry already has a row in the submission log.
	 *
	 * @since 1.9.1
	 * @param int $entry_id Entry ID.
	 * @return bool
	 */
	private function has_log( $entry_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$log_id = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE entry_id = %d LIMIT 1',
				NINE_LEAD_RELAY_TABLE_LOGS,
				absint( $entry_id )
			)
		);

		return null !== $log_id;
	}

	/**
	 * Run the full create/update + opportunity sequence for a single entry.
	 *
	 * This is the shared core used by both live submissions and manual
	 * retries. It performs no logging itself; it returns a structured result
	 * the caller can either insert (new submission) or use to update an
	 * existing log row (retry). It reads the current connection, field
	 * mappings, per-form tags, and opportunity settings every time, so a retry
	 * reflects any configuration changes made since the original attempt.
	 *
	 * @since 1.5.2
	 * @param array $entry Gravity Forms entry data.
	 * @param array $form  Gravity Forms form data.
	 * @return array {
	 *     @type string      $status        'success' or 'failed'.
	 *     @type string|null $contact_id    HighLevel contact ID on success, else null.
	 *     @type array       $request_data  Contact payload sent (or empty).
	 *     @type array       $response_data API response (or empty).
	 *     @type string|null $error_message Error text on failure, else null.
	 * }
	 */
	public function process_entry( $entry, $form ) {
		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-auth.php';
		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-api.php';
		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-field-mapper.php';

		$auth   = new Nine_Lead_Relay_Auth();
		$api    = new Nine_Lead_Relay_API();
		$mapper = new Nine_Lead_Relay_Field_Mapper();

		// Check if connected.
		$connection = $auth->get_connection();

		if ( ! $connection ) {
			return $this->build_result( 'failed', null, array(), array(), 'No HighLevel connection found.' );
		}

		// Get mappings for this form.
		$mappings = $mapper->get_mappings( $form['id'] );

		if ( empty( $mappings ) ) {
			return $this->build_result( 'failed', null, array(), array(), 'No field mappings configured for this form.' );
		}

		// Transform entry to contact data. Choice mappings need the HighLevel
		// picklist options (cached for an hour) to match option labels.
		$ghl_fields = $this->needs_field_definitions( $mapper, $mappings )
			? $this->get_field_definitions( $api, $connection->location_id )
			: null;

		$contact_data = $mapper->transform_entry_to_contact( $entry, $mappings, $form, $ghl_fields );
		$warnings     = $mapper->get_warnings();

		if ( empty( $contact_data ) ) {
			return $this->build_result( 'failed', null, array(), $this->with_warnings( array(), $warnings ), 'No data to send after field mapping transformation.' );
		}

		// Collect every tag to apply (mapped apply-tag fields + per-form tags).
		// These are applied additively via the tags sub-resource after the
		// upsert, never sent in the update body — HighLevel replaces the whole tag set
		// when tags are included in the contact body, which would wipe tags an
		// existing contact already carries.
		$mapped_tags = isset( $contact_data['tags'] ) && is_array( $contact_data['tags'] ) ? $contact_data['tags'] : array();
		$tags_to_apply = $this->merge_tags( $mapped_tags, $this->get_form_tags( $form['id'] ) );

		// Never carry tags in the upsert body (see note above).
		unset( $contact_data['tags'] );

		// Try to find existing contact by email or phone.
		$existing_contact_id = $this->lookup_contact( $api, $contact_data );

		// Create or update contact.
		if ( $existing_contact_id ) {
			// Update existing contact. Tags are added separately below so the
			// contact's existing tags are preserved.
			$result = $api->update_contact( $existing_contact_id, $contact_data );
		} else {
			// Derive a first name from the email when the form maps no name
			// field, so new contacts don't arrive in HighLevel nameless. Skipped on
			// updates to avoid overwriting a real name with a guess.
			if ( empty( $contact_data['firstName'] ) && ! empty( $contact_data['email'] ) ) {
				$at_pos = strpos( $contact_data['email'], '@' );

				if ( false !== $at_pos && $at_pos > 0 ) {
					$contact_data['firstName'] = sanitize_text_field( substr( $contact_data['email'], 0, $at_pos ) );
				}
			}

			// New contact: a brand-new record has no existing tags to clobber,
			// so tags ride along in the create body (one request instead of two).
			if ( ! empty( $tags_to_apply ) ) {
				$contact_data['tags'] = $tags_to_apply;
			}

			// Create new contact.
			$result = $api->create_contact( $contact_data );
		}

		// Handle result.
		if ( is_wp_error( $result ) ) {
			return $this->build_result( 'failed', null, $contact_data, $this->with_warnings( array(), $warnings ), $result->get_error_message() );
		}

		$contact_id = $existing_contact_id ? $existing_contact_id : ( isset( $result['contact']['id'] ) ? $result['contact']['id'] : null );

		// For existing contacts, apply tags additively so their current tags are
		// preserved (the update body deliberately omits tags). Best-effort: a
		// tag failure does not fail the whole submission — it is recorded in the
		// response data below so it surfaces in the submission log.
		$tags_result = null;
		if ( $existing_contact_id && $contact_id && ! empty( $tags_to_apply ) ) {
			$tags_result = $api->add_contact_tags( $contact_id, $tags_to_apply );
		}

		// Attempt opportunity creation if enabled for this form.
		$opportunity_result = null;
		if ( $contact_id ) {
			$opportunity_result = $this->maybe_create_opportunity( $api, $form['id'], $contact_id, $contact_data );
		}

		// Merge opportunity result into response data for logging.
		$response_data = $result;
		if ( null !== $opportunity_result ) {
			$response_data['opportunity'] = $opportunity_result;
		}

		// Record the additive tag call outcome (existing contacts only).
		if ( null !== $tags_result ) {
			$response_data['tags_added'] = is_wp_error( $tags_result )
				? array( 'error' => $tags_result->get_error_message() )
				: $tags_result;
		}

		return $this->build_result( 'success', $contact_id, $contact_data, $this->with_warnings( $response_data, $warnings ), null );
	}

	/**
	 * Whether any mapping needs HighLevel field definitions (picklist options) to
	 * be formatted.
	 *
	 * @since 1.8.0
	 * @param Nine_Lead_Relay_Field_Mapper $mapper   Mapper.
	 * @param array                    $mappings Mapping rows.
	 * @return bool
	 */
	private function needs_field_definitions( $mapper, $mappings ) {
		if ( ! $mapper->is_type_formatting_enabled() ) {
			return false;
		}

		foreach ( $mappings as $mapping ) {
			$type = isset( $mapping->ghl_field_type ) ? strtoupper( (string) $mapping->ghl_field_type ) : '';

			if ( in_array( $type, Nine_Lead_Relay_Field_Mapper::OPTION_FIELD_TYPES, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Load HighLevel field definitions for option matching during a submission.
	 *
	 * Fields are cached for an hour, but a failed fetch is not cached, so
	 * after a failure the fetch is skipped for five minutes rather than
	 * adding a blocking API call to every submission. Without definitions,
	 * option values are sent as submitted.
	 *
	 * @since 1.8.0
	 * @param Nine_Lead_Relay_API $api         API client.
	 * @param string          $location_id HighLevel location ID.
	 * @return array|null get_all_fields() result, or null when unavailable.
	 */
	private function get_field_definitions( $api, $location_id ) {
		$backoff_key = 'nine_lead_relay_fields_backoff_' . $location_id;

		if ( get_transient( $backoff_key ) ) {
			return null;
		}

		$fields = $api->get_all_fields();
		$first  = ! is_wp_error( $fields ) && ! empty( $fields['custom'] ) && is_array( $fields['custom'] ) ? reset( $fields['custom'] ) : null;

		// No custom fields, or a pre-1.8 cache returned because the refresh failed.
		if ( ! is_array( $first ) || ! array_key_exists( 'options', $first ) ) {
			set_transient( $backoff_key, 1, 5 * MINUTE_IN_SECONDS );
			return null;
		}

		return $fields;
	}

	/**
	 * Attach field formatting warnings to the logged response data.
	 *
	 * @since 1.8.0
	 * @param array $response_data Response data.
	 * @param array $warnings      Warning strings.
	 * @return array
	 */
	private function with_warnings( $response_data, $warnings ) {
		if ( ! empty( $warnings ) ) {
			if ( ! is_array( $response_data ) ) {
				$response_data = array();
			}
			$response_data['field_warnings'] = array_values( $warnings );
		}

		return $response_data;
	}

	/**
	 * Build a normalized result array for process_entry().
	 *
	 * @since 1.5.2
	 * @param string      $status        'success' or 'failed'.
	 * @param string|null $contact_id    HighLevel contact ID or null.
	 * @param array       $request_data  Contact payload.
	 * @param array       $response_data API response.
	 * @param string|null $error_message Error text or null.
	 * @return array
	 */
	private function build_result( $status, $contact_id, $request_data, $response_data, $error_message ) {
		return array(
			'status'        => $status,
			'contact_id'    => $contact_id,
			'request_data'  => $request_data,
			'response_data' => $response_data,
			'error_message' => $error_message,
		);
	}

	/**
	 * Retry a previously failed submission from its log entry.
	 *
	 * Re-fetches the live Gravity Forms entry and re-runs the entire sequence
	 * (contact create/update plus opportunity creation if currently enabled),
	 * then updates the same log row in place — success or failure — rather than
	 * inserting a new one. Only failed logs with a
	 * Gravity Forms entry can be retried.
	 *
	 * @since 1.5.2
	 * @param int $log_id Log row ID.
	 * @return array|WP_Error Updated result array on completion, WP_Error if
	 *                        the retry could not be attempted at all.
	 */
	public function retry_submission( $log_id ) {
		global $wpdb;

		$log_id = absint( $log_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$log = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				NINE_LEAD_RELAY_TABLE_LOGS,
				$log_id
			)
		);

		if ( ! $log ) {
			return new WP_Error( 'log_not_found', __( 'Log entry not found.', 'nine-lead-relay' ) );
		}

		if ( 'failed' !== $log->status ) {
			return new WP_Error( 'not_failed', __( 'Only failed submissions can be retried.', 'nine-lead-relay' ) );
		}

		if ( empty( $log->entry_id ) || ! class_exists( 'GFAPI' ) ) {
			return new WP_Error( 'no_entry', __( 'This log has no Gravity Forms entry to retry.', 'nine-lead-relay' ) );
		}

		$entry = GFAPI::get_entry( $log->entry_id );
		$form  = GFAPI::get_form( $log->form_id );

		if ( is_wp_error( $entry ) || empty( $entry ) || empty( $form ) ) {
			// The original entry or form is gone; record the new error on the
			// same row so the log reflects the latest retry attempt.
			$message = sprintf(
				/* translators: %d: Gravity Forms entry ID */
				__( 'Original entry #%d no longer exists; cannot retry.', 'nine-lead-relay' ),
				absint( $log->entry_id )
			);
			$this->update_log( $log_id, $this->build_result( 'failed', null, array(), array(), $message ) );
			return new WP_Error( 'entry_missing', $message );
		}

		$result = $this->process_entry( $entry, $form );

		$this->update_log( $log_id, $result );

		return $result;
	}

	/**
	 * Update an existing log row with a new outcome (used by retries).
	 *
	 * @since 1.5.2
	 * @param int   $log_id Log row ID.
	 * @param array $result Result array from process_entry()/build_result().
	 */
	private function update_log( $log_id, $result ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			NINE_LEAD_RELAY_TABLE_LOGS,
			array(
				'ghl_contact_id' => $result['contact_id'],
				'status'         => $result['status'],
				'request_data'   => wp_json_encode( $result['request_data'] ),
				'response_data'  => wp_json_encode( $result['response_data'] ),
				'error_message'  => $result['error_message'],
				'created_at'     => current_time( 'mysql' ),
			),
			array( 'id' => absint( $log_id ) ),
			array( '%s', '%s', '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Create an opportunity if enabled for this form.
	 *
	 * @since 1.1.0
	 * @param Nine_Lead_Relay_API $api          API instance.
	 * @param int             $form_id      Form ID.
	 * @param string          $contact_id   HighLevel contact ID.
	 * @param array           $contact_data Contact data used to build opportunity name.
	 * @return array|null Opportunity result or null if not enabled.
	 */
	private function maybe_create_opportunity( $api, $form_id, $contact_id, $contact_data ) {
		global $wpdb;

		$table = NINE_LEAD_RELAY_TABLE_FORM_SETTINGS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$settings = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE form_id = %d AND create_opportunity = 1',
				$table,
				$form_id
			)
		);

		if ( ! $settings ) {
			return null;
		}

		// Build opportunity name from contact data.
		$name_parts = array();
		if ( ! empty( $contact_data['firstName'] ) ) {
			$name_parts[] = $contact_data['firstName'];
		}
		if ( ! empty( $contact_data['lastName'] ) ) {
			$name_parts[] = $contact_data['lastName'];
		}

		$opp_name = ! empty( $name_parts ) ? implode( ' ', $name_parts ) : '';

		if ( empty( $opp_name ) && ! empty( $contact_data['email'] ) ) {
			$opp_name = $contact_data['email'];
		}

		if ( empty( $opp_name ) ) {
			$opp_name = __( 'New Opportunity', 'nine-lead-relay' );
		}

		$opp_data = array(
			'pipelineId'      => $settings->pipeline_id,
			'pipelineStageId' => $settings->pipeline_stage_id,
			'contactId'       => $contact_id,
			'name'            => $opp_name,
			'status'          => 'open',
		);

		$result = $api->create_opportunity( $opp_data );

		if ( is_wp_error( $result ) ) {
			return array(
				'status'  => 'failed',
				'message' => $result->get_error_message(),
			);
		}

		return array(
			'status'         => 'success',
			'opportunity_id' => isset( $result['opportunity']['id'] ) ? $result['opportunity']['id'] : null,
		);
	}

	/**
	 * Get configured tags for a form from settings.
	 *
	 * @since 1.5.0
	 * @param int $form_id Form ID.
	 * @return array Tag names, empty array if none or on malformed data.
	 */
	private function get_form_tags( $form_id ) {
		global $wpdb;

		$table = NINE_LEAD_RELAY_TABLE_FORM_SETTINGS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$tags_json = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT tags FROM %i WHERE form_id = %d',
				$table,
				$form_id
			)
		);

		if ( empty( $tags_json ) ) {
			return array();
		}

		$tags = json_decode( $tags_json, true );

		if ( ! is_array( $tags ) ) {
			return array();
		}

		return array_values( array_filter( $tags, 'is_string' ) );
	}

	/**
	 * Merge two tag lists, deduplicated case-insensitively.
	 *
	 * HighLevel treats tags as case-insensitive, so "VIP" and "vip" are one tag.
	 *
	 * @since 1.5.0
	 * @param array $first  First tag list (its casing wins on duplicates).
	 * @param array $second Second tag list.
	 * @return array Merged tags.
	 */
	private function merge_tags( $first, $second ) {
		$merged = array();
		$seen   = array();

		foreach ( array_merge( $first, $second ) as $tag ) {
			$tag = trim( (string) $tag );
			$key = strtolower( $tag );

			if ( '' === $tag || isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = true;
			$merged[]     = $tag;
		}

		return $merged;
	}

	/**
	 * Lookup existing contact by email or phone.
	 *
	 * @since 1.0.0
	 * @param Nine_Lead_Relay_API $api          API instance.
	 * @param array           $contact_data Contact data.
	 * @return string|null Contact ID or null.
	 */
	private function lookup_contact( $api, $contact_data ) {
		if ( ! empty( $contact_data['email'] ) ) {
			$id = $api->lookup_contact_by_email( $contact_data['email'] );
			if ( ! empty( $id ) && ! is_wp_error( $id ) ) {
				return $id;
			}
		}

		if ( ! empty( $contact_data['phone'] ) ) {
			$id = $api->lookup_contact_by_phone( $contact_data['phone'] );
			if ( ! empty( $id ) && ! is_wp_error( $id ) ) {
				return $id;
			}
		}

		return null;
	}

	/**
	 * Log submission to database.
	 *
	 * @since 1.0.0
	 * @param int    $form_id        Form ID.
	 * @param int    $entry_id       Entry ID.
	 * @param string $contact_id     HighLevel contact ID.
	 * @param string $status         Status (success|failed).
	 * @param array  $request_data   Request data sent.
	 * @param array  $response_data  Response data received.
	 * @param string $error_message  Error message if failed.
	 */
	private function log_submission( $form_id, $entry_id, $contact_id, $status, $request_data, $response_data, $error_message ) {
		global $wpdb;

		$wpdb->insert(
			NINE_LEAD_RELAY_TABLE_LOGS,
			array(
				'form_id'        => $form_id,
				'entry_id'       => $entry_id,
				'ghl_contact_id' => $contact_id,
				'status'         => $status,
				'request_data'   => wp_json_encode( $request_data ),
				'response_data'  => wp_json_encode( $response_data ),
				'error_message'  => $error_message,
				'created_at'     => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

}
