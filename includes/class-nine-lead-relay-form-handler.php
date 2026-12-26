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
	 * Whether the last retry_submission() call wrote its outcome to the log.
	 *
	 * @var bool
	 */
	private $last_update_saved = false;

	/**
	 * Initialize the class.
	 *
	 * @since 1.0.0
	 * @param bool $register_hooks Whether to hook into Gravity Forms.
	 */
	public function __construct( $register_hooks = true ) {
		if ( ! $register_hooks ) {
			return;
		}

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

		// An update can arrive before anyone opens the admin, so make sure the
		// log table is current before writing to it.
		nine_lead_relay_maybe_upgrade();

		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-field-mapper.php';
		$mapper = new Nine_Lead_Relay_Field_Mapper();

		// Check if form integration is enabled. A paused form is skipped
		// silently and produces no log entry (unchanged behavior).
		if ( ! $mapper->is_form_enabled( $form['id'] ) ) {
			return;
		}

		// Log the lead before it is sent, so it is not lost if PHP dies halfway.
		$lock   = Nine_Lead_Relay_Retry::new_lock();
		$log_id = $this->log_start( $form['id'], $entry['id'], $lock );
		$result = $this->process_entry( $entry, $form, $log_id ? $this->get_progress_callback( $log_id, $lock ) : null );

		if ( $log_id && $this->update_log( $log_id, $result, $lock ) ) {
			Nine_Lead_Relay_Retry::handle_result( $log_id, $result );
			return;
		}

		// Something else already recorded an outcome for this row.
		if ( $log_id && $this->log_exists( $log_id ) ) {
			return;
		}

		// The row could not be saved, or the logs were cleared during the send.
		$log_id = $this->log_submission(
			$form['id'],
			$entry['id'],
			$result['contact_id'],
			$result['status'],
			$result['request_data'],
			$result['response_data'],
			$result['error_message']
		);

		Nine_Lead_Relay_Retry::handle_result( $log_id, $result );
	}

	/**
	 * Send an entry that was held back as spam once it is marked "Not Spam".
	 *
	 * Entries that were already sent are skipped, to avoid a second contact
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

		nine_lead_relay_maybe_upgrade();

		$log = $this->get_latest_log( $entry_id );

		if ( $log ) {
			// Marking an entry as spam cancels its automatic retries, so start
			// them again now that it is a real lead.
			if ( Nine_Lead_Relay_Retry::is_ready() && 'failed' === $log->status && null === $log->next_retry_at && Nine_Lead_Relay_Retry::MAYBE_SAVED !== (int) $log->retry_count ) {
				$this->restart_failed( $log->id );
			}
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
	 * Send a failed lead again now that it is no longer spam.
	 *
	 * @since 1.10.0
	 * @param int $log_id Log row ID.
	 */
	private function restart_failed( $log_id ) {
		if ( Nine_Lead_Relay_Retry::get_delays() ) {
			Nine_Lead_Relay_Retry::restart( $log_id );
			return;
		}

		// Automatic retries are switched off, so send it here and now.
		$result = $this->retry_submission( $log_id );

		if ( ! is_wp_error( $result ) ) {
			Nine_Lead_Relay_Retry::handle_result( $log_id, $result );
		}
	}

	/**
	 * Get an entry's latest row in the submission log.
	 *
	 * @since 1.10.0
	 * @param int $entry_id Entry ID.
	 * @return object|null Log row. Without the 1.10.0 columns if the database
	 *                     could not be upgraded.
	 */
	private function get_latest_log( $entry_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE entry_id = %d ORDER BY id DESC LIMIT 1',
				NINE_LEAD_RELAY_TABLE_LOGS,
				absint( $entry_id )
			)
		);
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
	 * @param array         $entry    Gravity Forms entry data.
	 * @param array         $form     Gravity Forms form data.
	 * @param callable|null $progress Called as the send reaches a point that must
	 *                                be on record in case PHP dies after it. Gets
	 *                                one of these, plus the contact ID and data
	 *                                with the last one:
	 *                                'maybe_saved'   the contact is about to be
	 *                                                created and could not be
	 *                                                found again.
	 *                                'not_saved'     it was not created after all.
	 *                                'contact_saved' the contact is in HighLevel;
	 *                                                tags and opportunity follow.
	 * @return array {
	 *     @type string      $status        'success' or 'failed'.
	 *     @type string|null $contact_id    HighLevel contact ID on success, else null.
	 *     @type array       $request_data  Contact payload sent (or empty).
	 *     @type array       $response_data API response (or empty).
	 *     @type string|null $error_message Error text on failure, else null.
	 *     @type bool        $temporary     Whether a later retry may succeed.
	 *     @type bool        $alert         Whether the site owner should hear about the failure.
	 *     @type bool        $opportunity_failed Whether only the opportunity failed.
	 * }
	 */
	public function process_entry( $entry, $form, $progress = null ) {
		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-auth.php';
		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-api.php';
		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-field-mapper.php';

		$auth   = new Nine_Lead_Relay_Auth();
		$api    = new Nine_Lead_Relay_API();
		$mapper = new Nine_Lead_Relay_Field_Mapper();

		// Check if connected.
		$connection = $auth->get_connection();

		if ( ! $connection ) {
			$result = $this->build_result( 'failed', null, array(), array(), 'No HighLevel connection found.' );
			// Only a problem if this form was meant to send leads.
			$result['alert'] = ! empty( $mapper->get_mappings( $form['id'] ) );
			return $result;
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
		$can_find_again      = false;
		$existing_contact_id = $this->lookup_contact( $api, $contact_data, $can_find_again );

		// Creating the contact without knowing whether it exists could make a
		// duplicate, so nothing is sent until HighLevel can answer.
		if ( is_wp_error( $existing_contact_id ) ) {
			$failure              = $this->build_result( 'failed', null, $contact_data, $this->with_warnings( array(), $warnings ), $existing_contact_id->get_error_message() );
			$failure['alert']     = true;
			$failure['temporary'] = true;
			return $failure;
		}

		$maybe_saved = false;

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

			if ( ! $can_find_again && $progress ) {
				call_user_func( $progress, 'maybe_saved' );
			}

			// Create new contact.
			$result = $api->create_contact( $contact_data );

			// After a timeout or a server error the contact may be in HighLevel. A
			// retry looks it up first, but only if a lookup can find it.
			$maybe_saved = ! $can_find_again && is_wp_error( $result ) && Nine_Lead_Relay_Retry::is_temporary( $result ) && ! Nine_Lead_Relay_Retry::was_not_processed( $result );

			if ( ! $can_find_again && ! $maybe_saved && $progress ) {
				call_user_func( $progress, 'not_saved' );
			}
		}

		// Handle result.
		if ( is_wp_error( $result ) ) {
			$failure              = $this->build_result( 'failed', null, $contact_data, $this->with_warnings( array(), $warnings ), $result->get_error_message() );
			$failure['alert']     = true;
			$failure['temporary'] = ! $maybe_saved && Nine_Lead_Relay_Retry::is_temporary( $result );

			if ( $maybe_saved ) {
				$failure['error_message'] .= ' ' . $this->get_maybe_saved_message();
			}

			return $failure;
		}

		$contact_id = $existing_contact_id ? $existing_contact_id : ( isset( $result['contact']['id'] ) ? $result['contact']['id'] : null );

		// From here on this lead must not be sent again.
		if ( $progress ) {
			call_user_func( $progress, 'contact_saved', $contact_id, $contact_data );
		}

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

		$success                       = $this->build_result( 'success', $contact_id, $contact_data, $this->with_warnings( $response_data, $warnings ), null );
		$success['opportunity_failed'] = isset( $opportunity_result['status'] ) && 'failed' === $opportunity_result['status'];

		return $success;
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
			'status'             => $status,
			'contact_id'         => $contact_id,
			'request_data'       => $request_data,
			'response_data'      => $response_data,
			'error_message'      => $error_message,
			'temporary'          => false,
			'alert'              => false,
			'opportunity_failed' => false,
		);
	}

	/**
	 * What to tell the owner when a lead that can't be looked up may already be
	 * in HighLevel.
	 *
	 * @since 1.10.0
	 * @return string
	 */
	private function get_maybe_saved_message() {
		return __( 'HighLevel may have saved this lead. Check there before you click Retry.', 'nine-lead-relay' );
	}

	/**
	 * Get a process_entry() progress callback that keeps a log row up to date,
	 * so the right thing happens if PHP dies during the send.
	 *
	 * @since 1.10.0
	 * @param int    $log_id Log row ID.
	 * @param string $lock   Lock held on the row.
	 * @return callable
	 */
	private function get_progress_callback( $log_id, $lock ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$retry_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT retry_count FROM %i WHERE id = %d', NINE_LEAD_RELAY_TABLE_LOGS, $log_id ) );

		return function ( $step, $contact_id = null, $contact_data = array() ) use ( $log_id, $lock, $retry_count ) {
			global $wpdb;

			$data  = array( 'retry_count' => $retry_count );
			$where = array(
				'id'           => $log_id,
				'locked_until' => $lock,
			);

			if ( 'maybe_saved' === $step ) {
				$data['retry_count']   = Nine_Lead_Relay_Retry::MAYBE_SAVED;
				$data['error_message'] = $this->get_interrupted_message() . ' ' . $this->get_maybe_saved_message();
			} elseif ( 'contact_saved' === $step ) {
				$data['status']         = 'success';
				$data['ghl_contact_id'] = $contact_id;
				$data['request_data']   = wp_json_encode( $contact_data );
				$data['error_message']  = Nine_Lead_Relay_Retry::get_unfinished_message();
				$data['next_retry_at']  = $lock;

				// True no matter who holds the row now.
				unset( $where['locked_until'] );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( NINE_LEAD_RELAY_TABLE_LOGS, $data, $where );

			if ( 'contact_saved' === $step ) {
				Nine_Lead_Relay_Retry::schedule_next();
			}
		};
	}

	/**
	 * Error shown for a send that never finished.
	 *
	 * @since 1.10.0
	 * @return string
	 */
	private function get_interrupted_message() {
		return __( 'The send was interrupted before it finished.', 'nine-lead-relay' );
	}

	/**
	 * Run an automatic retry for a log row that Nine_Lead_Relay_Retry claimed.
	 *
	 * Stops quietly if the entry has since been marked as spam, trashed or
	 * deleted. If the entry is a real lead but its form can't send it any more,
	 * the site owner is told.
	 *
	 * @since 1.10.0
	 * @param int    $log_id      Log row ID.
	 * @param int    $retry_count Automatic retries made, including this one.
	 * @param string $lock        Lock held on the row.
	 */
	public function auto_retry( $log_id, $retry_count, $lock ) {
		global $wpdb;

		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-field-mapper.php';
		$mapper = new Nine_Lead_Relay_Field_Mapper();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$log   = $wpdb->get_row( $wpdb->prepare( 'SELECT form_id, entry_id FROM %i WHERE id = %d', NINE_LEAD_RELAY_TABLE_LOGS, $log_id ) );
		$entry = $log && class_exists( 'GFAPI' ) ? GFAPI::get_entry( $log->entry_id ) : null;

		if ( ! is_array( $entry ) || 'active' !== $entry['status'] ) {
			$this->stop_retries( $log_id, $lock );
			return;
		}

		$problem = null;

		if ( ! GFAPI::get_form( $log->form_id ) ) {
			$problem = __( 'This form no longer exists, so the lead was not sent. Add it in HighLevel by hand.', 'nine-lead-relay' );
		} elseif ( empty( $mapper->get_mappings( $log->form_id ) ) ) {
			$problem = __( 'This form no longer has any mapped fields, so the lead was not sent. Map its fields, then click Retry.', 'nine-lead-relay' );
		} elseif ( ! $mapper->is_form_enabled( $log->form_id ) ) {
			$problem = __( 'This form is paused, so the lead was not sent. Switch the form on, then click Retry.', 'nine-lead-relay' );
		}

		if ( $problem ) {
			if ( $this->stop_retries( $log_id, $lock, $problem ) ) {
				Nine_Lead_Relay_Retry::queue_alert( $log_id );
			}
			return;
		}

		$result = $this->retry_submission( $log_id, $lock );

		if ( ! is_wp_error( $result ) && $this->last_update_saved ) {
			Nine_Lead_Relay_Retry::handle_result( $log_id, $result, $retry_count );
		}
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
	 * @param int         $log_id Log row ID.
	 * @param string|null $lock   Lock already held on the row (automatic retry),
	 *                            or null to get one here.
	 * @return array|WP_Error Updated result array on completion, WP_Error if
	 *                        the retry could not be attempted at all.
	 */
	public function retry_submission( $log_id, $lock = null ) {
		global $wpdb;

		$log_id                  = absint( $log_id );
		$this->last_update_saved = false;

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

		if ( null === $lock && Nine_Lead_Relay_Retry::is_ready() ) {
			$lock = Nine_Lead_Relay_Retry::lock( $log_id );

			// Without the columns for a lock, it is sent as before 1.10.0.
			if ( ! $lock && Nine_Lead_Relay_Retry::is_ready() ) {
				return new WP_Error( 'locked', __( 'This lead is being sent now. Check again in a minute.', 'nine-lead-relay' ) );
			}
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

			if ( ! is_wp_error( $entry ) && ! empty( $entry ) ) {
				$message = __( 'This form no longer exists, so the lead was not sent. Add it in HighLevel by hand.', 'nine-lead-relay' );
			}

			$this->stop_retries( $log_id, $lock, $message );
			return new WP_Error( 'entry_missing', $message );
		}

		$result = $this->process_entry( $entry, $form, $lock ? $this->get_progress_callback( $log_id, $lock ) : null );

		$this->last_update_saved = $this->update_log( $log_id, $result, $lock );

		if ( ! $this->last_update_saved || ! $lock ) {
			return $result;
		}

		// Whoever clicked Retry sees the outcome, so a failure sends no email. A
		// waiting automatic retry stays in place while it could still succeed.
		if ( 'success' === $result['status'] || ! $result['temporary'] ) {
			Nine_Lead_Relay_Retry::set_next_retry( $log_id, null );
		}

		if ( 'success' === $result['status'] ) {
			Nine_Lead_Relay_Retry::set_alert_state( $log_id, Nine_Lead_Relay_Retry::ALERT_NONE );
		}

		return $result;
	}

	/**
	 * Update an existing log row with a new outcome, and release its lock.
	 *
	 * A failure is only written while this process still holds the row, so it
	 * can't overwrite the outcome of a later attempt.
	 *
	 * @since 1.5.2
	 * @param int         $log_id Log row ID.
	 * @param array       $result Result array from process_entry()/build_result().
	 * @param string|null $lock   Lock held on the row, or null if there is none.
	 * @return bool Whether the outcome was written.
	 */
	private function update_log( $log_id, $result, $lock ) {
		global $wpdb;

		$data  = array(
			'ghl_contact_id' => $result['contact_id'],
			'status'         => $result['status'],
			'request_data'   => wp_json_encode( $result['request_data'] ),
			'response_data'  => wp_json_encode( $result['response_data'] ),
			'error_message'  => $result['error_message'],
			'created_at'     => current_time( 'mysql' ),
		);
		$where = array( 'id' => absint( $log_id ) );

		if ( $lock ) {
			$data['locked_until'] = null;

			if ( 'success' !== $result['status'] ) {
				$where['status']       = 'failed';
				$where['locked_until'] = $lock;
			} elseif ( empty( $result['opportunity_failed'] ) ) {
				// Nothing left to do or to tell anyone about.
				$data['next_retry_at'] = null;
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->update( NINE_LEAD_RELAY_TABLE_LOGS, $data, $where );
	}

	/**
	 * End the retries of a locked row without sending it.
	 *
	 * @since 1.10.0
	 * @param int         $log_id  Log row ID.
	 * @param string|null $lock    Lock held on the row, or null if there is none.
	 * @param string|null $message New error to show, or null to keep the old one.
	 * @return bool Whether the row was updated.
	 */
	private function stop_retries( $log_id, $lock, $message = null ) {
		global $wpdb;

		$data  = array();
		$where = array(
			'id'     => absint( $log_id ),
			'status' => 'failed',
		);

		if ( null !== $message ) {
			$data['error_message'] = $message;
			$data['created_at']    = current_time( 'mysql' );
		}

		if ( $lock ) {
			$data['next_retry_at'] = null;
			$data['locked_until']  = null;
			$where['locked_until'] = $lock;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->update( NINE_LEAD_RELAY_TABLE_LOGS, $data, $where );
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

		// Unless the sub-account allows more, HighLevel keeps one opportunity per
		// contact in each pipeline. For a returning contact that is normal, so it
		// is logged but not reported as a failure.
		if ( is_wp_error( $result ) && false !== stripos( $result->get_error_message(), 'duplicate opportunity' ) ) {
			return array(
				'status'  => 'not_created',
				'message' => __( 'This contact already has an opportunity in this pipeline, and HighLevel is set to allow only one.', 'nine-lead-relay' ),
			);
		}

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
	 * An error that will not go away by itself, such as a missing scope, counts
	 * as "not found".
	 *
	 * @since 1.0.0
	 * @param Nine_Lead_Relay_API $api            API instance.
	 * @param array               $contact_data   Contact data.
	 * @param bool                $can_find_again Set to whether a lookup worked, so
	 *                                            that the contact could be found
	 *                                            once it exists.
	 * @return string|null|WP_Error Contact ID, null, or an error if HighLevel
	 *                              can't answer right now.
	 */
	private function lookup_contact( $api, $contact_data, &$can_find_again ) {
		$can_find_again = false;

		foreach ( array( 'email', 'phone' ) as $field ) {
			if ( empty( $contact_data[ $field ] ) ) {
				continue;
			}

			$id = 'email' === $field
				? $api->lookup_contact_by_email( $contact_data['email'] )
				: $api->lookup_contact_by_phone( $contact_data['phone'] );

			if ( is_wp_error( $id ) ) {
				if ( Nine_Lead_Relay_Retry::is_temporary( $id ) ) {
					return $id;
				}
				continue;
			}

			$can_find_again = true;

			if ( ! empty( $id ) ) {
				return $id;
			}
		}

		return null;
	}

	/**
	 * Log a submission that is about to be sent, as an interrupted send that is
	 * due for a retry. The outcome replaces this when the send finishes.
	 *
	 * @since 1.10.0
	 * @param int    $form_id  Form ID.
	 * @param int    $entry_id Entry ID.
	 * @param string $lock     Lock to put on the row.
	 * @return int Log row ID, or 0 if it could not be saved.
	 */
	private function log_start( $form_id, $entry_id, $lock ) {
		global $wpdb;

		if ( ! Nine_Lead_Relay_Retry::is_ready() ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$saved = $wpdb->insert(
			NINE_LEAD_RELAY_TABLE_LOGS,
			array(
				'form_id'       => $form_id,
				'entry_id'      => $entry_id,
				'status'        => 'failed',
				'error_message' => $this->get_interrupted_message(),
				'next_retry_at' => $lock,
				'locked_until'  => $lock,
				'created_at'    => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( ! $saved ) {
			// The lead is sent either way, and logged afterwards.
			Nine_Lead_Relay_Activator::repair_tables();
			return 0;
		}

		$log_id = (int) $wpdb->insert_id;

		// The event stays after a normal send, and finds nothing to do.
		Nine_Lead_Relay_Retry::schedule_next();

		return $log_id;
	}

	/**
	 * Whether a log row is still there.
	 *
	 * @since 1.10.0
	 * @param int $log_id Log row ID.
	 * @return bool
	 */
	private function log_exists( $log_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d', NINE_LEAD_RELAY_TABLE_LOGS, $log_id ) );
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
	 * @return int Log row ID, or 0 if it could not be saved.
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

		return (int) $wpdb->insert_id;
	}

}
