<?php
/**
 * GoHighLevel API Wrapper
 *
 * Handles all API communication with GoHighLevel.
 *
 * @package    Nine_Lead_Relay
 * @subpackage Nine_Lead_Relay/includes
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GoHighLevel API Class
 */
class Nine_Lead_Relay_API {

	/**
	 * API base URL.
	 */
	const API_BASE = 'https://services.leadconnectorhq.com';

	/**
	 * API version.
	 */
	const API_VERSION = '2021-07-28';

	/**
	 * Auth instance.
	 *
	 * @var Nine_Lead_Relay_Auth
	 */
	private $auth;

	/**
	 * Initialize the class.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-auth.php';
		$this->auth = new Nine_Lead_Relay_Auth();
	}

	/**
	 * Make authenticated API request.
	 *
	 * @since 1.0.0
	 * @param string $endpoint API endpoint.
	 * @param string $method   HTTP method (GET, POST, PUT, DELETE).
	 * @param array  $body     Request body.
	 * @return array|WP_Error Response data or error.
	 */
	private function request( $endpoint, $method = 'GET', $body = array() ) {
		$access_token = $this->auth->get_access_token();

		if ( is_wp_error( $access_token ) ) {
			return $access_token;
		}

		$url = self::API_BASE . $endpoint;

		$args = array(
			'method'  => $method,
			'headers' => array(
				'Authorization' => 'Bearer ' . $access_token,
				'Version'       => self::API_VERSION,
				'Content-Type'  => 'application/json',
			),
			'timeout' => 30,
		);

		if ( ! empty( $body ) && in_array( $method, array( 'POST', 'PUT' ), true ) ) {
			$args['body'] = wp_json_encode( $body );
		}

		// Log the request for debugging (only when WP_DEBUG is enabled).
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'HighLevel API Request: ' . $method . ' ' . $url );
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'HighLevel API Error: ' . $response->get_error_message() );
			}
			return $response;
		}

		$code          = wp_remote_retrieve_response_code( $response );
		$response_body = wp_remote_retrieve_body( $response );
		$data          = json_decode( $response_body, true );

		// Log errors only when debugging is enabled.
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && $code >= 400 ) {
			error_log( 'HighLevel API Response Code: ' . $code );
		}

		// Handle errors.
		if ( $code >= 400 ) {
			// GoHighLevel returns "message" as either a string or, for
			// validation errors, an array of strings. Normalize to a single
			// string so it renders as readable text rather than "Array".
			if ( isset( $data['message'] ) ) {
				$error_message = is_array( $data['message'] )
					? implode( '; ', array_map( 'strval', $data['message'] ) )
					: $data['message'];
			} else {
				$error_message = __( 'API request failed.', 'nine-lead-relay' );
			}

			return new WP_Error( 'api_error', $error_message, array( 'status' => $code, 'response' => $data ) );
		}

		if ( ! is_array( $data ) ) {
			// Some endpoints may have nothing to say, so an empty reply is not an
			// error here. Anything else, such as an HTML maintenance page, means
			// HighLevel did not really answer.
			if ( ! in_array( trim( $response_body ), array( '', 'null' ), true ) ) {
				return $this->bad_response_error( $code );
			}

			$data = array();
		}

		return $data;
	}

	/**
	 * Error for a reply that says "OK" but can't be used. Nine_Lead_Relay_Retry
	 * treats it as temporary.
	 *
	 * @since 1.10.0
	 * @param int $code HTTP status code.
	 * @return WP_Error
	 */
	private function bad_response_error( $code = 200 ) {
		return new WP_Error( 'bad_response', __( 'HighLevel sent a reply that could not be read.', 'nine-lead-relay' ), array( 'status' => $code ) );
	}

	/**
	 * Get contact by ID.
	 *
	 * @since 1.0.0
	 * @param string $contact_id Contact ID.
	 * @return array|WP_Error Contact data or error.
	 */
	public function get_contact( $contact_id ) {
		return $this->request( "/contacts/{$contact_id}", 'GET' );
	}

	/**
	 * Create contact.
	 *
	 * @since 1.0.0
	 * @param array $data Contact data.
	 * @return array|WP_Error Response data or error.
	 */
	public function create_contact( $data ) {
		$connection = $this->auth->get_connection();
		if ( ! $connection ) {
			return new WP_Error( 'no_connection', __( 'No HighLevel connection found.', 'nine-lead-relay' ) );
		}

		// Add location ID to contact data.
		$data['locationId'] = $connection->location_id;

		$result = $this->request( '/contacts/', 'POST', $data );

		// Without a contact ID there is no proof that the contact was saved.
		if ( ! is_wp_error( $result ) && empty( $result['contact']['id'] ) ) {
			return $this->bad_response_error();
		}

		return $result;
	}

	/**
	 * Update contact.
	 *
	 * @since 1.0.0
	 * @param string $contact_id Contact ID.
	 * @param array  $data       Contact data.
	 * @return array|WP_Error Response data or error.
	 */
	public function update_contact( $contact_id, $data ) {
		return $this->request( "/contacts/{$contact_id}", 'PUT', $data );
	}

	/**
	 * Lookup contact by email or phone.
	 *
	 * @since 1.0.0
	 * @param string $email Email address.
	 * @param string $phone Phone number.
	 * @return array|WP_Error Contact data or error.
	 */
	public function lookup_contact( $email = '', $phone = '' ) {
		$connection = $this->auth->get_connection();
		if ( ! $connection ) {
			return new WP_Error( 'no_connection', __( 'No HighLevel connection found.', 'nine-lead-relay' ) );
		}

		$params = array();

		if ( ! empty( $email ) ) {
			$params['email'] = $email;
		}

		if ( ! empty( $phone ) ) {
			$params['phone'] = $phone;
		}

		if ( empty( $params ) ) {
			return new WP_Error( 'missing_params', __( 'Email or phone required for lookup.', 'nine-lead-relay' ) );
		}

		$endpoint = '/contacts/lookup?' . http_build_query( $params );
		$result   = $this->request( $endpoint, 'GET' );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// If contact found, return contact data.
		if ( isset( $result['contact'] ) ) {
			return $result['contact'];
		}

		// No contact found.
		return null;
	}

	/**
	 * Lookup contact by email.
	 *
	 * @since 1.0.0
	 * @param string $email Email address.
	 * @return string|null|WP_Error Contact ID, null if not found, or an error.
	 */
	public function lookup_contact_by_email( $email ) {
		$connection = $this->auth->get_connection();
		if ( ! $connection ) {
			return new WP_Error( 'no_connection', __( 'No HighLevel connection found.', 'nine-lead-relay' ) );
		}

		$endpoint = '/contacts/search/duplicate?locationId=' . urlencode( $connection->location_id ) . '&email=' . urlencode( $email );
		$result   = $this->request( $endpoint, 'GET' );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// API returns {"contact": {...}} for a match.
		if ( ! empty( $result['contact']['id'] ) ) {
			return $result['contact']['id'];
		}

		return null;
	}

	/**
	 * Lookup contact by phone.
	 *
	 * @since 1.0.0
	 * @param string $phone Phone number.
	 * @return string|null|WP_Error Contact ID, null if not found, or an error.
	 */
	public function lookup_contact_by_phone( $phone ) {
		$connection = $this->auth->get_connection();
		if ( ! $connection ) {
			return new WP_Error( 'no_connection', __( 'No HighLevel connection found.', 'nine-lead-relay' ) );
		}

		$endpoint = '/contacts/search/duplicate?locationId=' . urlencode( $connection->location_id ) . '&number=' . urlencode( $phone );
		$result   = $this->request( $endpoint, 'GET' );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// API returns {"contact": {...}} for a match.
		if ( ! empty( $result['contact']['id'] ) ) {
			return $result['contact']['id'];
		}

		return null;
	}

	/**
	 * Get custom fields for location.
	 *
	 * @since 1.0.0
	 * @param string $location_id Location ID.
	 * @return array|WP_Error Custom fields or error.
	 */
	public function get_custom_fields( $location_id ) {
		$endpoint = "/locations/{$location_id}/customFields";
		$result   = $this->request( $endpoint, 'GET' );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return isset( $result['customFields'] ) ? $result['customFields'] : array();
	}

	/**
	 * Add tags to an existing contact (additive; existing tags are preserved).
	 *
	 * Uses the dedicated tags sub-resource (POST /contacts/{id}/tags) rather
	 * than sending a `tags` array in the contact upsert body. HighLevel replaces the
	 * whole tag set when tags are sent in the upsert body, so this endpoint is
	 * the only race-safe way to append tags without clobbering ones the contact
	 * already has. Note: it can only add tags, never remove them.
	 *
	 * @since 1.7.0
	 * @param string $contact_id Contact ID.
	 * @param array  $tags       Tag names to add.
	 * @return array|WP_Error Response data or error.
	 */
	public function add_contact_tags( $contact_id, $tags ) {
		$tags = array_values( array_filter( (array) $tags, 'is_string' ) );

		if ( empty( $contact_id ) || empty( $tags ) ) {
			return new WP_Error( 'nine_lead_relay_no_tags', __( 'No tags to add.', 'nine-lead-relay' ) );
		}

		return $this->request( "/contacts/{$contact_id}/tags", 'POST', array( 'tags' => $tags ) );
	}

	/**
	 * Get tags for location.
	 *
	 * @since 1.0.0
	 * @param string $location_id Location ID.
	 * @return array|WP_Error Tags or error.
	 */
	public function get_tags( $location_id ) {
		$endpoint = "/locations/{$location_id}/tags";
		$result   = $this->request( $endpoint, 'GET' );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return isset( $result['tags'] ) ? $result['tags'] : array();
	}

	/**
	 * Get location info.
	 *
	 * @since 1.0.0
	 * @param string $location_id Location ID.
	 * @return array|WP_Error Location data or error.
	 */
	public function get_location( $location_id ) {
		$endpoint = "/locations/{$location_id}";
		$result   = $this->request( $endpoint, 'GET' );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return isset( $result['location'] ) ? $result['location'] : array();
	}

	/**
	 * Test connection to HighLevel API.
	 *
	 * @since 1.0.0
	 * @return true|WP_Error True on success, error on failure.
	 */
	public function test_connection() {
		$connection = $this->auth->get_connection();

		if ( ! $connection ) {
			return new WP_Error( 'no_connection', __( 'No connection found.', 'nine-lead-relay' ) );
		}

		// Validate against custom fields rather than the bare location
		// endpoint, which needs the separate "View Locations" scope that the
		// plugin doesn't otherwise require.
		$result = $this->get_custom_fields( $connection->location_id );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return true;
	}

	/**
	 * Get all available HighLevel fields (standard + custom) with caching.
	 *
	 * @since 1.0.0
	 * @param bool $force_refresh Force refresh cache.
	 * @return array|WP_Error Array of fields or error.
	 */
	public function get_all_fields( $force_refresh = false ) {
		$connection = $this->auth->get_connection();

		if ( ! $connection ) {
			return new WP_Error( 'no_connection', __( 'No connection found.', 'nine-lead-relay' ) );
		}

		// Check cache.
		$cache_key    = 'nine_lead_relay_fields_' . $connection->location_id;
		$stale_cached = false;
		if ( ! $force_refresh ) {
			$cached = get_transient( $cache_key );
			if ( false !== $cached && ! $this->is_fields_cache_outdated( $cached ) ) {
				return $cached;
			}
			$stale_cached = $cached;
		}

		// Get standard fields.
		$standard_fields = $this->get_standard_fields();

		// Get custom fields from API (optional - may fail due to scope restrictions).
		$custom_fields_raw    = $this->get_custom_fields( $connection->location_id );
		$custom_fields_failed = is_wp_error( $custom_fields_raw );

		// A pre-1.8 cache is still better than standard fields only.
		if ( $custom_fields_failed && false !== $stale_cached ) {
			return $stale_cached;
		}

		// Format custom fields.
		$custom_fields = array();

		if ( ! $custom_fields_failed && is_array( $custom_fields_raw ) ) {
			foreach ( $custom_fields_raw as $field ) {
				// 'key' stays the mapping value (the field id on HighLevel v2, which
				// returns 'fieldKey' rather than 'key') so saved mappings keep
				// matching; the real merge key is kept separately.
				$custom_fields[] = array(
					'id'       => isset( $field['id'] ) ? $field['id'] : '',
					'name'     => isset( $field['name'] ) ? $field['name'] : '',
					'key'      => isset( $field['key'] ) ? $field['key'] : ( isset( $field['id'] ) ? $field['id'] : '' ),
					'type'     => isset( $field['dataType'] ) ? $field['dataType'] : 'TEXT',
					'group'    => 'custom',
					'fieldKey' => isset( $field['fieldKey'] ) ? (string) $field['fieldKey'] : ( isset( $field['key'] ) ? (string) $field['key'] : '' ),
					'options'  => $this->normalize_picklist_options( isset( $field['picklistOptions'] ) ? $field['picklistOptions'] : array() ),
				);
			}
		}

		$all_fields = array(
			'standard' => $standard_fields,
			'custom'   => $custom_fields,
		);

		// Only cache when the custom fields fetch succeeded. Caching an empty
		// custom array after a transient API failure (e.g. an expired token)
		// would lock the UI to standard fields only until the cache expires.
		if ( ! $custom_fields_failed ) {
			set_transient( $cache_key, $all_fields, HOUR_IN_SECONDS );
		}

		return $all_fields;
	}

	/**
	 * Whether a cached get_all_fields() result predates picklist options
	 * (cached by 1.7.0 or earlier) and should be fetched again.
	 *
	 * @since 1.8.0
	 * @param mixed $cached Cached value.
	 * @return bool
	 */
	private function is_fields_cache_outdated( $cached ) {
		if ( ! is_array( $cached ) || empty( $cached['custom'] ) || ! is_array( $cached['custom'] ) ) {
			return false;
		}

		$first = reset( $cached['custom'] );

		return is_array( $first ) && ! array_key_exists( 'options', $first );
	}

	/**
	 * Flatten HighLevel picklistOptions to a list of option labels.
	 *
	 * Options are usually plain strings; some field types return objects
	 * (label/value), which are reduced to their label.
	 *
	 * @since 1.8.0
	 * @param mixed $raw picklistOptions from the API.
	 * @return array List of strings.
	 */
	private function normalize_picklist_options( $raw ) {
		$options = array();

		if ( ! is_array( $raw ) ) {
			return $options;
		}

		foreach ( $raw as $option ) {
			if ( is_array( $option ) ) {
				foreach ( array( 'label', 'value', 'name', 'key' ) as $prop ) {
					if ( isset( $option[ $prop ] ) && is_scalar( $option[ $prop ] ) && '' !== (string) $option[ $prop ] ) {
						$option = $option[ $prop ];
						break;
					}
				}
			}

			if ( is_scalar( $option ) && '' !== (string) $option ) {
				$options[] = (string) $option;
			}
		}

		return $options;
	}

	/**
	 * Get standard HighLevel contact fields.
	 *
	 * @since 1.0.0
	 * @return array Standard fields.
	 */
	public function get_standard_fields() {
		return array(
			array(
				'id'    => 'firstName',
				'name'  => 'First Name',
				'key'   => 'firstName',
				'type'  => 'TEXT',
				'group' => 'standard',
			),
			array(
				'id'    => 'lastName',
				'name'  => 'Last Name',
				'key'   => 'lastName',
				'type'  => 'TEXT',
				'group' => 'standard',
			),
			array(
				'id'    => 'email',
				'name'  => 'Email',
				'key'   => 'email',
				'type'  => 'EMAIL',
				'group' => 'standard',
			),
			array(
				'id'    => 'phone',
				'name'  => 'Phone',
				'key'   => 'phone',
				'type'  => 'PHONE',
				'group' => 'standard',
			),
			array(
				'id'    => 'companyName',
				'name'  => 'Company Name',
				'key'   => 'companyName',
				'type'  => 'TEXT',
				'group' => 'standard',
			),
			array(
				'id'    => 'address1',
				'name'  => 'Address Line 1',
				'key'   => 'address1',
				'type'  => 'TEXT',
				'group' => 'standard',
			),
			array(
				'id'    => 'city',
				'name'  => 'City',
				'key'   => 'city',
				'type'  => 'TEXT',
				'group' => 'standard',
			),
			array(
				'id'    => 'state',
				'name'  => 'State',
				'key'   => 'state',
				'type'  => 'TEXT',
				'group' => 'standard',
			),
			array(
				'id'    => 'postalCode',
				'name'  => 'Postal Code',
				'key'   => 'postalCode',
				'type'  => 'TEXT',
				'group' => 'standard',
			),
			array(
				'id'    => 'country',
				'name'  => 'Country',
				'key'   => 'country',
				'type'  => 'TEXT',
				'group' => 'standard',
			),
			array(
				'id'    => 'website',
				'name'  => 'Website',
				'key'   => 'website',
				'type'  => 'URL',
				'group' => 'standard',
			),
			array(
				'id'    => 'dateOfBirth',
				'name'  => 'Date of Birth',
				'key'   => 'dateOfBirth',
				'type'  => 'DATE',
				'group' => 'standard',
			),
			array(
				'id'    => 'source',
				'name'  => 'Source',
				'key'   => 'source',
				'type'  => 'TEXT',
				'group' => 'standard',
			),
			array(
				'id'    => 'tags',
				'name'  => 'Tags (field value)',
				'key'   => 'tags',
				'type'  => 'TAGS',
				'group' => 'standard',
			),
		);
	}

	/**
	 * Get pipelines for the location.
	 *
	 * @since 1.1.0
	 * @return array|WP_Error Pipelines data or error.
	 */
	public function get_pipelines() {
		$connection = $this->auth->get_connection();
		if ( ! $connection ) {
			return new WP_Error( 'no_connection', __( 'No HighLevel connection found.', 'nine-lead-relay' ) );
		}

		$endpoint = '/opportunities/pipelines?locationId=' . urlencode( $connection->location_id );
		$result   = $this->request( $endpoint, 'GET' );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return isset( $result['pipelines'] ) ? $result['pipelines'] : array();
	}

	/**
	 * Create an opportunity in HighLevel.
	 *
	 * @since 1.1.0
	 * @param array $data Opportunity data (pipelineId, pipelineStageId, contactId, name, status).
	 * @return array|WP_Error Response data or error.
	 */
	public function create_opportunity( $data ) {
		$connection = $this->auth->get_connection();
		if ( ! $connection ) {
			return new WP_Error( 'no_connection', __( 'No HighLevel connection found.', 'nine-lead-relay' ) );
		}

		$data['locationId'] = $connection->location_id;

		if ( empty( $data['status'] ) ) {
			$data['status'] = 'open';
		}

		return $this->request( '/opportunities/', 'POST', $data );
	}

	/**
	 * Clear fields cache.
	 *
	 * @since 1.0.0
	 * @return bool True on success.
	 */
	public function clear_fields_cache() {
		$connection = $this->auth->get_connection();

		if ( ! $connection ) {
			return false;
		}

		$cache_key = 'nine_lead_relay_fields_' . $connection->location_id;
		return delete_transient( $cache_key );
	}
}
