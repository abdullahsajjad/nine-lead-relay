<?php
/**
 * GoHighLevel Authentication Handler
 *
 * Handles Private Integration Token authentication.
 *
 * @package    Nine_Lead_Relay
 * @subpackage Nine_Lead_Relay/includes
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GoHighLevel Authentication Class
 */
class Nine_Lead_Relay_Auth {

	/**
	 * Encryption method.
	 */
	const ENCRYPT_METHOD = 'aes-256-cbc';

	/**
	 * Encrypt a value for secure database storage.
	 *
	 * @since 1.3.0
	 * @param string $value Value to encrypt.
	 * @return string Base64-encoded encrypted value.
	 */
	private static function encrypt( $value ) {
		if ( empty( $value ) ) {
			return '';
		}

		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return $value;
		}

		$key = self::get_encryption_key();
		$iv  = openssl_random_pseudo_bytes( openssl_cipher_iv_length( self::ENCRYPT_METHOD ) );

		$encrypted = openssl_encrypt( $value, self::ENCRYPT_METHOD, $key, 0, $iv );

		if ( false === $encrypted ) {
			return $value;
		}

		// Store IV with encrypted data so we can decrypt later.
		return base64_encode( $iv . '::' . $encrypted );
	}

	/**
	 * Decrypt a value from database storage.
	 *
	 * @since 1.3.0
	 * @param string $value Encrypted value.
	 * @return string Decrypted value.
	 */
	private static function decrypt( $value ) {
		if ( empty( $value ) ) {
			return '';
		}

		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return $value;
		}

		$decoded   = base64_decode( $value, true );
		$iv_length = openssl_cipher_iv_length( self::ENCRYPT_METHOD );

		// Cut by length: the random IV can itself contain or end in a colon, so
		// searching for the "::" separator would sometimes cut in the wrong place.
		// Anything without the separator there is plaintext (legacy/migration).
		if ( false === $decoded || '::' !== substr( $decoded, $iv_length, 2 ) ) {
			return $value;
		}

		$iv        = substr( $decoded, 0, $iv_length );
		$encrypted = substr( $decoded, $iv_length + 2 );
		$key       = self::get_encryption_key();

		$decrypted = openssl_decrypt( $encrypted, self::ENCRYPT_METHOD, $key, 0, $iv );

		// If decryption fails, return original (could be plaintext from before encryption was added).
		return false === $decrypted ? $value : $decrypted;
	}

	/**
	 * Get the encryption key derived from WordPress salts.
	 *
	 * @since 1.3.0
	 * @return string Encryption key.
	 */
	private static function get_encryption_key() {
		return hash( 'sha256', wp_salt( 'auth' ) . 'nine_lead_relay_token_encryption' );
	}

	/**
	 * Save connection to database.
	 *
	 * @since 1.0.0
	 * @param array $token_data Token data (access_token, locationId).
	 * @return true|WP_Error True on success, WP_Error on failure.
	 */
	private function save_connection( $token_data ) {
		global $wpdb;

		$location_id   = isset( $token_data['locationId'] ) ? sanitize_text_field( $token_data['locationId'] ) : '';
		// Don't use sanitize_text_field on tokens — it can strip valid characters.
		$access_token  = isset( $token_data['access_token'] ) ? wp_unslash( $token_data['access_token'] ) : '';

		// Get location name from API (use raw token before encryption).
		$location_name = $this->get_location_name( $access_token, $location_id );

		// Encrypt the token before database storage.
		$encrypted_access = self::encrypt( $access_token );

		// Check if connection already exists.
		$existing = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE location_id = %s',
				NINE_LEAD_RELAY_TABLE_CONNECTIONS,
				$location_id
			)
		);

		if ( $existing ) {
			// Update existing connection.
			$result = $wpdb->update(
				NINE_LEAD_RELAY_TABLE_CONNECTIONS,
				array(
					'location_name' => $location_name,
					'auth_type'     => 'token',
					'access_token'  => $encrypted_access,
					'refresh_token' => null,
					'token_expires' => null,
					'updated_at'    => current_time( 'mysql' ),
				),
				array( 'id' => $existing ),
				array( '%s', '%s', '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
		} else {
			// Insert new connection.
			$result = $wpdb->insert(
				NINE_LEAD_RELAY_TABLE_CONNECTIONS,
				array(
					'location_id'   => $location_id,
					'location_name' => $location_name,
					'auth_type'     => 'token',
					'access_token'  => $encrypted_access,
				),
				array( '%s', '%s', '%s', '%s' )
			);
		}

		if ( false === $result ) {
			return new WP_Error( 'db_error', __( 'Failed to save connection to database.', 'nine-lead-relay' ) );
		}

		return true;
	}

	/**
	 * Get location name from HighLevel API.
	 *
	 * @since 1.0.0
	 * @param string $access_token Access token.
	 * @param string $location_id  Location ID.
	 * @return string Location name.
	 */
	private function get_location_name( $access_token, $location_id ) {
		$response = wp_remote_get(
			"https://services.leadconnectorhq.com/locations/{$location_id}",
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $access_token,
					'Version'       => '2021-07-28',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return '';
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		return isset( $data['location']['name'] ) ? sanitize_text_field( $data['location']['name'] ) : '';
	}

	/**
	 * Save private integration token.
	 *
	 * Probes the endpoints the plugin relies on to (a) confirm the token and
	 * location ID are valid and (b) detect which optional scopes are missing,
	 * so the connection can still be saved while warning about reduced
	 * functionality.
	 *
	 * @since 1.0.0
	 * @param string $token       Private token.
	 * @param string $location_id Location ID.
	 * @return array|WP_Error On success, array( 'missing_scopes' => string[] );
	 *                        WP_Error on hard failure (bad token, unreachable,
	 *                        or no usable scopes at all).
	 */
	public function save_private_token( $token, $location_id ) {
		// Each probe maps a human-readable scope label to an endpoint that
		// requires it. A 200 proves the scope is granted (and, for the
		// location-scoped endpoints, that the location ID is correct).
		$probes = array(
			'View Custom Fields' => "https://services.leadconnectorhq.com/locations/{$location_id}/customFields",
			'View Tags'          => "https://services.leadconnectorhq.com/locations/{$location_id}/tags",
			'View Opportunities' => "https://services.leadconnectorhq.com/opportunities/pipelines?locationId={$location_id}",
		);

		$granted = array();
		$missing = array();

		foreach ( $probes as $label => $url ) {
			$response = wp_remote_get(
				$url,
				array(
					'headers' => array(
						'Authorization' => 'Bearer ' . $token,
						'Version'       => '2021-07-28',
					),
				)
			);

			// A transport error (DNS, timeout) is not a scope problem — abort.
			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$code = wp_remote_retrieve_response_code( $response );

			if ( 200 === $code ) {
				$granted[] = $label;
				continue;
			}

			$body    = json_decode( wp_remote_retrieve_body( $response ), true );
			$message = isset( $body['message'] ) ? $body['message'] : '';

			// GoHighLevel may return "message" as an array; flatten so the
			// stripos() checks below operate on a string.
			if ( is_array( $message ) ) {
				$message = implode( '; ', array_map( 'strval', $message ) );
			}

			// An invalid token string fails every probe identically; report it
			// once and stop — no point checking the rest.
			if ( false !== stripos( $message, 'invalid' ) && false !== stripos( $message, 'token' ) ) {
				return new WP_Error(
					'invalid_token',
					__( 'GoHighLevel rejected this token as invalid. If you just edited the integration\'s scopes, it was regenerated — copy the new token from GoHighLevel and paste it here.', 'nine-lead-relay' )
				);
			}

			// Anything else (scope error or otherwise) means this capability is
			// unavailable; record it and keep probing the others.
			$missing[] = $label;
		}

		// If not a single probe succeeded, we can't confirm the token/location
		// is usable at all. Treat as a hard failure with actionable guidance.
		if ( empty( $granted ) ) {
			return new WP_Error(
				'missing_scope',
				sprintf(
					/* translators: %s: comma-separated list of scope names */
					__( 'The token did not grant any of the scopes this plugin needs (%s). Enable them on the Private Integration in GoHighLevel, then reconnect. Note: editing scopes generates a new token, so copy the new value.', 'nine-lead-relay' ),
					implode( ', ', array_keys( $probes ) )
				)
			);
		}

		// Token and location are valid. Save the connection and report any
		// missing scopes so the caller can warn the user.
		$token_data = array(
			'access_token' => $token,
			'locationId'   => $location_id,
		);

		$result = $this->save_connection( $token_data );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array( 'missing_scopes' => $missing );
	}

	/**
	 * Get current connection.
	 *
	 * @since 1.0.0
	 * @return object|null Connection object or null.
	 */
	public function get_connection() {
		global $wpdb;

		$connection = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 1', NINE_LEAD_RELAY_TABLE_CONNECTIONS )
		);

		if ( $connection ) {
			// Decrypt the token on retrieval.
			$connection->access_token = self::decrypt( $connection->access_token );
		}

		return $connection;
	}

	/**
	 * Get the stored access token.
	 *
	 * @since 1.0.0
	 * @return string|WP_Error Access token or error.
	 */
	public function get_access_token() {
		$connection = $this->get_connection();

		if ( ! $connection ) {
			return new WP_Error( 'no_connection', __( 'No HighLevel connection found.', 'nine-lead-relay' ) );
		}

		// Private Integration Tokens do not expire, so no refresh is needed.
		return $connection->access_token;
	}

	/**
	 * Disconnect (delete connection).
	 *
	 * @since 1.0.0
	 * @return bool True on success.
	 */
	public function disconnect() {
		global $wpdb;

		$connection = $this->get_connection();

		if ( $connection ) {
			$wpdb->delete(
				NINE_LEAD_RELAY_TABLE_CONNECTIONS,
				array( 'id' => $connection->id ),
				array( '%d' )
			);
		}

		return true;
	}
}
