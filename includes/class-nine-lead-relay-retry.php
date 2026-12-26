<?php
/**
 * Automatic retries and failure emails.
 *
 * @package    Nine_Lead_Relay
 * @subpackage Nine_Lead_Relay/includes
 * @since      1.10.0
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Retries submissions that failed for a temporary reason, and emails the site
 * owner about the ones that still did not get through.
 *
 * State lives on the log row: retry_count, next_retry_at (UTC, null when no
 * retry is due), locked_until (UTC, set while the lead is being sent) and
 * alert_state. One WP-Cron event works through all due rows.
 *
 * @since 1.10.0
 */
class Nine_Lead_Relay_Retry {

	const RETRY_HOOK = 'nine_lead_relay_process_retries';
	const ALERT_HOOK = 'nine_lead_relay_send_alerts';

	/**
	 * Most automatic retries a submission ever gets.
	 */
	const MAX_RETRIES = 3;

	/**
	 * The retry_count of a lead that HighLevel may have saved without the plugin
	 * being able to find it there. It is never sent again automatically.
	 */
	const MAYBE_SAVED = 255;

	/**
	 * Values of the alert_state column.
	 */
	const ALERT_NONE    = 0;
	const ALERT_PENDING = 1;
	const ALERT_SENT    = 2;

	/**
	 * Most submissions counted in one failure email.
	 */
	const ALERT_LIMIT = 500;

	/**
	 * Rows handled per cron run, and seconds after which a run stops early.
	 */
	const BATCH_SIZE = 20;
	const TIME_LIMIT = 40;

	/**
	 * How long a row stays locked while it is sent. If PHP dies during the send,
	 * the row is due again after this.
	 */
	const CLAIM_SECONDS = 600;

	/**
	 * Register the cron handlers.
	 *
	 * @since 1.10.0
	 */
	public static function register() {
		add_action( self::RETRY_HOOK, array( __CLASS__, 'process_due' ) );
		add_action( self::ALERT_HOOK, array( __CLASS__, 'send_alerts' ) );
	}

	/**
	 * Whether the log table has the columns this class needs.
	 *
	 * False only while the database upgrade can't be completed. Leads are then
	 * sent and logged as before 1.10.0, without retries or emails.
	 *
	 * @since 1.10.0
	 * @return bool
	 */
	public static function is_ready() {
		return NINE_LEAD_RELAY_DB_VERSION === get_option( 'nine_lead_relay_db_version' );
	}

	/**
	 * Seconds to wait before each automatic retry, for up to MAX_RETRIES retries.
	 *
	 * @since 1.10.0
	 * @return int[]
	 */
	public static function get_delays() {
		$delays = array( 5 * MINUTE_IN_SECONDS, 30 * MINUTE_IN_SECONDS, 2 * HOUR_IN_SECONDS );

		/**
		 * Filters the wait before each automatic retry. Return an empty array
		 * to turn automatic retries off. Only the first three values are used.
		 *
		 * @since 1.10.0
		 * @param int[] $delays Seconds to wait before each retry.
		 */
		$delays = apply_filters( 'nine_lead_relay_retry_delays', $delays );

		return is_array( $delays ) ? array_slice( array_map( 'absint', array_values( $delays ) ), 0, self::MAX_RETRIES ) : array();
	}

	/**
	 * Whether an API error is likely to go away by itself.
	 *
	 * @since 1.10.0
	 * @param WP_Error $error Error from the API client.
	 * @return bool
	 */
	public static function is_temporary( $error ) {
		if ( in_array( $error->get_error_code(), array( 'http_request_failed', 'http_failure', 'bad_response' ), true ) ) {
			return true;
		}

		$data = $error->get_error_data();
		$code = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;

		return 408 === $code || 429 === $code || $code >= 500;
	}

	/**
	 * Whether an error proves that HighLevel did not act on the request: it
	 * answered "too many requests", or was never reached (cURL errors 6 and 7).
	 *
	 * After any other temporary error, a timeout for example, HighLevel may have
	 * done what was asked.
	 *
	 * @since 1.10.0
	 * @param WP_Error $error Error from the API client.
	 * @return bool
	 */
	public static function was_not_processed( $error ) {
		$data = $error->get_error_data();

		if ( is_array( $data ) && isset( $data['status'] ) ) {
			return 429 === (int) $data['status'];
		}

		return 1 === preg_match( '/cURL error [67]:/', $error->get_error_message() );
	}

	/**
	 * Decide what happens after an automatic attempt (first send or retry).
	 *
	 * @since 1.10.0
	 * @param int   $log_id      Log row ID.
	 * @param array $result      Result from Nine_Lead_Relay_Form_Handler::process_entry().
	 * @param int   $retry_count Automatic retries made so far.
	 */
	public static function handle_result( $log_id, $result, $retry_count = 0 ) {
		if ( ! $log_id || ! self::is_ready() ) {
			return;
		}

		if ( 'success' === $result['status'] ) {
			self::set_next_retry( $log_id, null );

			// The contact arrived but its opportunity may not have. Sending again
			// could create a duplicate, so the owner is told instead.
			if ( ! empty( $result['opportunity_failed'] ) ) {
				self::queue_alert( $log_id );
			}
			return;
		}

		$delays = self::get_delays();

		if ( ! empty( $result['temporary'] ) && isset( $delays[ $retry_count ] ) ) {
			self::set_next_retry( $log_id, time() + $delays[ $retry_count ] );
			self::schedule_next();
			return;
		}

		self::set_next_retry( $log_id, null );

		if ( ! empty( $result['alert'] ) ) {
			self::queue_alert( $log_id );
		}
	}

	/**
	 * Send every submission whose retry is due.
	 *
	 * @since 1.10.0
	 */
	public static function process_due() {
		global $wpdb;

		nine_lead_relay_maybe_upgrade();

		if ( ! self::is_ready() ) {
			return;
		}

		// Rows of any status: a success row that is still due belongs to a send
		// that died after the contact was saved.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, status, retry_count, next_retry_at FROM %i WHERE next_retry_at IS NOT NULL AND next_retry_at <= %s ORDER BY next_retry_at ASC, id ASC LIMIT %d',
				NINE_LEAD_RELAY_TABLE_LOGS,
				gmdate( 'Y-m-d H:i:s' ),
				self::BATCH_SIZE
			)
		);

		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-form-handler.php';
		$handler = new Nine_Lead_Relay_Form_Handler( false );
		$started = time();
		$limit   = count( self::get_delays() );

		if ( ! empty( $rows ) ) {
			// If this run dies, this event picks up whatever it had claimed.
			wp_schedule_single_event( time() + self::CLAIM_SECONDS + MINUTE_IN_SECONDS, self::RETRY_HOOK );
		}

		foreach ( (array) $rows as $row ) {
			if ( time() - $started >= self::TIME_LIMIT ) {
				break;
			}

			// Never send a contact that is already in HighLevel again, and stop
			// once the retries are used up. A send that died can leave either.
			if ( 'success' === $row->status || (int) $row->retry_count >= $limit ) {
				self::give_up( $row );
				continue;
			}

			$lock = self::claim( $row );

			if ( $lock ) {
				$handler->auto_retry( (int) $row->id, (int) $row->retry_count + 1, $lock );
			}
		}

		self::schedule_next();
	}

	/**
	 * Stop retrying a due row and tell the site owner.
	 *
	 * @since 1.10.0
	 * @param object $row Row with id, status and next_retry_at.
	 */
	private static function give_up( $row ) {
		global $wpdb;

		// Does nothing if someone clicked Retry since the row was read.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$stopped = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET next_retry_at = NULL, locked_until = NULL WHERE id = %d AND status = %s AND next_retry_at = %s',
				NINE_LEAD_RELAY_TABLE_LOGS,
				$row->id,
				$row->status,
				$row->next_retry_at
			)
		);

		if ( 1 === $stopped ) {
			self::queue_alert( $row->id );
		}
	}

	/**
	 * Lock a due row for an automatic retry, so nothing else can send it.
	 *
	 * @since 1.10.0
	 * @param object $row Row with id and next_retry_at.
	 * @return string|false The lock, or false if the row is no longer due.
	 */
	public static function claim( $row ) {
		global $wpdb;

		$lock = self::new_lock();

		$claimed = self::query_or_repair(
			$wpdb->prepare(
				"UPDATE %i SET retry_count = retry_count + 1, next_retry_at = %s, locked_until = %s WHERE id = %d AND status = 'failed' AND next_retry_at = %s AND ( locked_until IS NULL OR locked_until <= %s )",
				NINE_LEAD_RELAY_TABLE_LOGS,
				$lock,
				$lock,
				$row->id,
				$row->next_retry_at,
				gmdate( 'Y-m-d H:i:s' )
			)
		);

		return 1 === $claimed ? $lock : false;
	}

	/**
	 * Lock a failed row for a retry by hand.
	 *
	 * An automatic retry that would come due meanwhile is moved to the end of
	 * the lock.
	 *
	 * @since 1.10.0
	 * @param int $log_id Log row ID.
	 * @return string|false The lock, or false if the lead is being sent now.
	 */
	public static function lock( $log_id ) {
		global $wpdb;

		$lock = self::new_lock();

		$locked = self::query_or_repair(
			$wpdb->prepare(
				"UPDATE %i SET next_retry_at = IF( next_retry_at < %s, %s, next_retry_at ), locked_until = %s WHERE id = %d AND status = 'failed' AND ( locked_until IS NULL OR locked_until <= %s )",
				NINE_LEAD_RELAY_TABLE_LOGS,
				$lock,
				$lock,
				$lock,
				$log_id,
				gmdate( 'Y-m-d H:i:s' )
			)
		);

		return 1 === $locked ? $lock : false;
	}

	/**
	 * Run a query that needs the 1.10.0 columns. If it fails, check the table
	 * and try once more.
	 *
	 * @since 1.10.0
	 * @param string $sql Prepared SQL.
	 * @return int|bool Result of wpdb::query().
	 */
	private static function query_or_repair( $sql ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared by the callers.
		$result = $wpdb->query( $sql );

		if ( false === $result ) {
			require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-activator.php';
			Nine_Lead_Relay_Activator::repair_tables();

			if ( self::is_ready() ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared by the callers.
				$result = $wpdb->query( $sql );
			}
		}

		return $result;
	}

	/**
	 * A lock that starts now: the UTC time at which it expires by itself.
	 *
	 * @since 1.10.0
	 * @return string
	 */
	public static function new_lock() {
		return gmdate( 'Y-m-d H:i:s', time() + self::CLAIM_SECONDS );
	}

	/**
	 * Give a failed row a fresh set of automatic retries, starting now or when
	 * the send in progress ends.
	 *
	 * @since 1.10.0
	 * @param int $log_id Log row ID.
	 */
	public static function restart( $log_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( NINE_LEAD_RELAY_TABLE_LOGS, array( 'retry_count' => 0 ), array( 'id' => absint( $log_id ) ), array( '%d' ), array( '%d' ) );

		// If the lead is being sent right now, wait until its lock ends.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$lock = $wpdb->get_var( $wpdb->prepare( 'SELECT locked_until FROM %i WHERE id = %d', NINE_LEAD_RELAY_TABLE_LOGS, $log_id ) );

		self::set_alert_state( $log_id, self::ALERT_NONE );
		self::set_next_retry( $log_id, max( time(), $lock ? (int) strtotime( $lock . ' UTC' ) : 0 ) );
		self::schedule_next();
	}

	/**
	 * Set or clear the time of a row's next automatic retry. Only a failed row
	 * can get one.
	 *
	 * @since 1.10.0
	 * @param int      $log_id    Log row ID.
	 * @param int|null $timestamp Unix timestamp, or null for no retry.
	 */
	public static function set_next_retry( $log_id, $timestamp ) {
		global $wpdb;

		$where = array( 'id' => absint( $log_id ) );

		if ( null !== $timestamp ) {
			$where['status'] = 'failed';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			NINE_LEAD_RELAY_TABLE_LOGS,
			array( 'next_retry_at' => null === $timestamp ? null : gmdate( 'Y-m-d H:i:s', $timestamp ) ),
			$where,
			array( '%s' ),
			array( '%d', '%s' )
		);
	}

	/**
	 * Schedule whatever is waiting: retries and the failure email. For when
	 * their cron events may be gone.
	 *
	 * @since 1.10.0
	 */
	public static function resume() {
		global $wpdb;

		if ( ! self::is_ready() ) {
			return;
		}

		self::schedule_next();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$pending = $wpdb->get_var(
			$wpdb->prepare( 'SELECT id FROM %i WHERE alert_state = %d LIMIT 1', NINE_LEAD_RELAY_TABLE_LOGS, self::ALERT_PENDING )
		);

		if ( $pending ) {
			self::schedule_alert();
		}
	}

	/**
	 * Schedule the cron event for the earliest row that is due.
	 *
	 * @since 1.10.0
	 */
	public static function schedule_next() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$next = $wpdb->get_var(
			$wpdb->prepare( 'SELECT MIN(next_retry_at) FROM %i', NINE_LEAD_RELAY_TABLE_LOGS )
		);

		if ( ! $next ) {
			wp_clear_scheduled_hook( self::RETRY_HOOK );
			return;
		}

		$timestamp = max( time(), (int) strtotime( $next . ' UTC' ) );
		$scheduled = wp_next_scheduled( self::RETRY_HOOK );

		if ( $scheduled && $scheduled <= $timestamp ) {
			return;
		}

		if ( $scheduled ) {
			wp_clear_scheduled_hook( self::RETRY_HOOK );
		}

		wp_schedule_single_event( $timestamp, self::RETRY_HOOK );
	}

	/**
	 * Failure email settings.
	 *
	 * @since 1.10.0
	 * @return array { @type bool $enabled, @type string $email }
	 */
	public static function get_alert_settings() {
		$settings = get_option( 'nine_lead_relay_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();
		$email    = isset( $settings['notification_email'] ) ? (string) $settings['notification_email'] : '';

		return array(
			'enabled' => ! isset( $settings['email_notifications_enabled'] ) || '1' === (string) $settings['email_notifications_enabled'],
			'email'   => is_email( $email ) ? $email : (string) get_option( 'admin_email' ),
		);
	}

	/**
	 * Mark a row for the next failure email and schedule that email.
	 *
	 * @since 1.10.0
	 * @param int $log_id Log row ID.
	 */
	public static function queue_alert( $log_id ) {
		$settings = self::get_alert_settings();

		if ( ! $settings['enabled'] ) {
			return;
		}

		self::set_alert_state( $log_id, self::ALERT_PENDING );
		self::schedule_alert();
	}

	/**
	 * Schedule the failure email: now, or an hour after the previous one.
	 *
	 * @since 1.10.0
	 */
	private static function schedule_alert() {
		if ( wp_next_scheduled( self::ALERT_HOOK ) ) {
			return;
		}

		$last = (int) get_option( 'nine_lead_relay_last_alert', 0 );

		wp_schedule_single_event( max( time(), $last + HOUR_IN_SECONDS ), self::ALERT_HOOK );
	}

	/**
	 * Set a row's alert state.
	 *
	 * @since 1.10.0
	 * @param int $log_id Log row ID.
	 * @param int $state  One of the ALERT_* constants.
	 */
	public static function set_alert_state( $log_id, $state ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( NINE_LEAD_RELAY_TABLE_LOGS, array( 'alert_state' => $state ), array( 'id' => absint( $log_id ) ), array( '%d' ), array( '%d' ) );
	}

	/**
	 * Email the site owner about submissions that did not get through.
	 *
	 * The email names the form, entry and error, not the contact.
	 *
	 * @since 1.10.0
	 */
	public static function send_alerts() {
		global $wpdb;

		nine_lead_relay_maybe_upgrade();

		if ( ! self::is_ready() ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, form_id, entry_id, status, error_message FROM %i WHERE alert_state = %d ORDER BY id DESC LIMIT %d',
				NINE_LEAD_RELAY_TABLE_LOGS,
				self::ALERT_PENDING,
				self::ALERT_LIMIT
			)
		);

		if ( empty( $rows ) ) {
			return;
		}

		$settings = self::get_alert_settings();
		$sent     = false;

		if ( $settings['enabled'] ) {
			$total = count( $rows );

			update_option( 'nine_lead_relay_last_alert', time(), false );
			$sent = wp_mail( $settings['email'], self::get_alert_subject( $total ), self::get_alert_message( array_slice( $rows, 0, 10 ), $total ) );

			// Keep the rows and try again in an hour if the email wasn't accepted.
			if ( ! $sent ) {
				self::schedule_alert();
				return;
			}
		}

		// Only these rows were counted. Another may have failed meanwhile.
		foreach ( $rows as $row ) {
			self::set_alert_state( $row->id, $sent ? self::ALERT_SENT : self::ALERT_NONE );
		}

		self::resume();
	}

	/**
	 * What to tell the owner when the contact is in HighLevel but the steps after
	 * it failed or were cut off.
	 *
	 * @since 1.10.0
	 * @return string
	 */
	public static function get_unfinished_message() {
		return __( 'The contact was sent, but a later step (tags or opportunity) may not have finished. Check the contact in HighLevel before you add anything.', 'nine-lead-relay' );
	}

	/**
	 * Subject of the failure email.
	 *
	 * @since 1.10.0
	 * @param int $total Number of submissions.
	 * @return string
	 */
	private static function get_alert_subject( $total ) {
		return sprintf(
			/* translators: 1: site name, 2: number of leads. */
			_n( '[%1$s] %2$d lead needs attention in HighLevel', '[%1$s] %2$d leads need attention in HighLevel', $total, 'nine-lead-relay' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			$total
		);
	}

	/**
	 * Body of the failure email.
	 *
	 * @since 1.10.0
	 * @param array $rows  Up to 10 log rows.
	 * @param int   $total Number of submissions in all.
	 * @return string
	 */
	private static function get_alert_message( $rows, $total ) {
		$lines = array(
			__( 'Nine Lead Relay could not fully send these Gravity Forms entries to HighLevel. The entries are safe in WordPress.', 'nine-lead-relay' ),
			'',
		);

		foreach ( $rows as $row ) {
			$form  = class_exists( 'GFAPI' ) ? GFAPI::get_form( $row->form_id ) : false;
			$title = $form ? $form['title'] : __( 'Unknown Form', 'nine-lead-relay' );
			$error = 'success' === $row->status
				? self::get_unfinished_message()
				: wp_strip_all_tags( (string) $row->error_message );

			/* translators: 1: form name, 2: entry ID, 3: what went wrong. */
			$lines[] = sprintf( __( '- %1$s, entry #%2$d: %3$s', 'nine-lead-relay' ), $title, $row->entry_id, $error );
		}

		if ( $total > count( $rows ) ) {
			$more = $total - count( $rows );
			/* translators: %d: number of further entries. */
			$lines[] = sprintf( _n( '- and %d more', '- and %d more', $more, 'nine-lead-relay' ), $more );
		}

		$lines[] = '';
		$lines[] = __( 'See the details, and retry failed entries once the cause is fixed:', 'nine-lead-relay' );
		$lines[] = admin_url( 'admin.php?page=nine-lead-relay-logs' );
		$lines[] = '';
		$lines[] = __( 'Change who gets this email, or turn it off:', 'nine-lead-relay' );
		$lines[] = admin_url( 'admin.php?page=nine-lead-relay-settings&tab=general' );

		return implode( "\n", $lines );
	}
}
