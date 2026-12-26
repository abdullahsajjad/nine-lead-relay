<?php
/**
 * HighLevel Field Mapper
 *
 * Handles field mapping between Gravity Forms and GoHighLevel.
 *
 * @package    Nine_Lead_Relay
 * @subpackage Nine_Lead_Relay/includes
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HighLevel Field Mapper Class
 */
class Nine_Lead_Relay_Field_Mapper {

	/**
	 * HighLevel custom field dataTypes that get type-aware value formatting. Any
	 * other type (including empty, 'standard' and unknown ones) keeps the
	 * plain sanitized-string behaviour from 1.7.0.
	 *
	 * @since 1.8.0
	 * @var array
	 */
	const TYPED_FIELD_TYPES = array( 'LARGE_TEXT', 'MULTIPLE_OPTIONS', 'CHECKBOX', 'SINGLE_OPTIONS', 'RADIO', 'DATE', 'NUMERICAL', 'MONETORY', 'FILE_UPLOAD' );

	/**
	 * HighLevel dataTypes whose values are matched against picklist options.
	 * Mirrored by isSingleChoice/isMultiChoice in admin/js/nine-lead-relay-admin.js.
	 *
	 * @since 1.8.0
	 * @var array
	 */
	const OPTION_FIELD_TYPES = array( 'MULTIPLE_OPTIONS', 'CHECKBOX', 'SINGLE_OPTIONS', 'RADIO' );

	/**
	 * Non-fatal problems found during the last transform_entry_to_contact()
	 * call (unmatched options, skipped file fields, unparseable dates…).
	 *
	 * @since 1.8.0
	 * @var array
	 */
	private $warnings = array();

	/**
	 * Get all Gravity Forms.
	 *
	 * @since 1.0.0
	 * @return array Array of forms.
	 */
	public function get_gravity_forms() {
		if ( ! class_exists( 'GFForms' ) ) {
			return array();
		}

		$forms = GFAPI::get_forms();

		if ( is_wp_error( $forms ) ) {
			return array();
		}

		return $forms;
	}

	/**
	 * Get fields for a specific Gravity Form.
	 *
	 * @since 1.0.0
	 * @param int $form_id Form ID.
	 * @return array Array of fields.
	 */
	public function get_gravity_form_fields( $form_id ) {
		if ( ! class_exists( 'GFForms' ) ) {
			return array();
		}

		$form = GFAPI::get_form( $form_id );

		if ( ! $form || is_wp_error( $form ) ) {
			return array();
		}

		$fields = array();

		foreach ( $form['fields'] as $field ) {
			// Skip fields that cannot hold data.
			if ( in_array( $field->type, array( 'page', 'section', 'html', 'captcha' ), true ) ) {
				continue;
			}

			// Multi-part fields store data per sub-input (e.g. 3.3 First, 3.6
			// Last) — the parent field ID holds no entry value, so offer each
			// visible sub-input as its own mappable row instead.
			if ( in_array( $field->type, array( 'name', 'address' ), true ) && is_array( $field->inputs ) ) {
				foreach ( $field->inputs as $input ) {
					if ( ! empty( $input['isHidden'] ) ) {
						continue;
					}

					$input_label = ! empty( $input['customLabel'] ) ? $input['customLabel'] : $input['label'];

					$fields[] = array(
						'id'         => (string) $input['id'],
						'label'      => $field->label . ' (' . $input_label . ')',
						'type'       => $field->type,
						'input_type' => $field->type,
						'choices'    => array(),
					);
				}
				continue;
			}

			$input_type = method_exists( $field, 'get_input_type' ) ? $field->get_input_type() : $field->type;

			$fields[] = array(
				'id'         => $field->id,
				'label'      => $field->label,
				'type'       => $field->type,
				'input_type' => $input_type,
				'choices'    => $this->get_field_choice_list( $field, $input_type ),
			);
		}

		return $fields;
	}

	/**
	 * List a choice field's choices as text/value pairs (used by the mapping
	 * screen's option-match check). Non-choice fields return an empty list.
	 *
	 * @since 1.8.0
	 * @param GF_Field $field      GF field.
	 * @param string   $input_type Field input type.
	 * @return array List of array( 'text' => ..., 'value' => ... ).
	 */
	private function get_field_choice_list( $field, $input_type ) {
		if ( ! in_array( $input_type, array( 'checkbox', 'multiselect', 'select', 'radio' ), true ) || ! is_array( $field->choices ) ) {
			return array();
		}

		$choices = array();

		foreach ( $field->choices as $choice ) {
			$choices[] = array(
				'text'  => isset( $choice['text'] ) ? (string) $choice['text'] : '',
				'value' => isset( $choice['value'] ) ? (string) $choice['value'] : '',
			);
		}

		return $choices;
	}

	/**
	 * Get saved mappings for a form.
	 *
	 * @since 1.0.0
	 * @param int $form_id Form ID.
	 * @return array Array of mappings.
	 */
	public function get_mappings( $form_id ) {
		global $wpdb;

		$results = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE form_id = %d ORDER BY id ASC',
				NINE_LEAD_RELAY_TABLE_MAPPINGS,
				$form_id
			)
		);

		if ( ! $results ) {
			return array();
		}

		return $results;
	}

	/**
	 * Save field mapping.
	 *
	 * @since 1.0.0
	 * @param int    $form_id       Form ID.
	 * @param string $gf_field_id   Gravity Forms field ID.
	 * @param string $ghl_field_key HighLevel field key.
	 * @param string $ghl_field_type HighLevel field type.
	 * @param string|null $tag_names_json JSON array of tag names for apply-tag
	 *                                    mappings, null otherwise.
	 * @return int|false Mapping ID or false on failure.
	 */
	public function save_mapping( $form_id, $gf_field_id, $ghl_field_key, $ghl_field_type, $tag_names_json = null ) {
		global $wpdb;

		// Check if mapping already exists.
		$existing = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE form_id = %d AND gf_field_id = %s',
				NINE_LEAD_RELAY_TABLE_MAPPINGS,
				$form_id,
				$gf_field_id
			)
		);

		if ( $existing ) {
			// Update existing mapping.
			$result = $wpdb->update(
				NINE_LEAD_RELAY_TABLE_MAPPINGS,
				array(
					'ghl_field_key'  => $ghl_field_key,
					'ghl_field_type' => $ghl_field_type,
					'tag_names'      => $tag_names_json,
				),
				array(
					'id' => $existing,
				),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);

			return $result !== false ? $existing : false;
		}

		// Insert new mapping.
		$result = $wpdb->insert(
			NINE_LEAD_RELAY_TABLE_MAPPINGS,
			array(
				'form_id'        => $form_id,
				'gf_field_id'    => $gf_field_id,
				'ghl_field_key'  => $ghl_field_key,
				'ghl_field_type' => $ghl_field_type,
				'tag_names'      => $tag_names_json,
				'created_at'     => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		return $result ? $wpdb->insert_id : false;
	}

	/**
	 * Delete field mapping.
	 *
	 * @since 1.0.0
	 * @param int $mapping_id Mapping ID.
	 * @return bool True on success, false on failure.
	 */
	public function delete_mapping( $mapping_id ) {
		global $wpdb;

		$result = $wpdb->delete(
			NINE_LEAD_RELAY_TABLE_MAPPINGS,
			array( 'id' => $mapping_id ),
			array( '%d' )
		);

		return $result !== false;
	}

	/**
	 * Delete all mappings for a form.
	 *
	 * @since 1.0.0
	 * @param int $form_id Form ID.
	 * @return bool True on success, false on failure.
	 */
	public function delete_form_mappings( $form_id ) {
		global $wpdb;

		$result = $wpdb->delete(
			NINE_LEAD_RELAY_TABLE_MAPPINGS,
			array( 'form_id' => $form_id ),
			array( '%d' )
		);

		return $result !== false;
	}

	/**
	 * Build a portable export payload for a single form's field mappings.
	 *
	 * @since 1.7.0
	 * @param int $form_id Form ID.
	 * @return array Associative array ready for JSON encoding.
	 */
	public function export_form_mappings( $form_id ) {
		$form_id = absint( $form_id );

		return array(
			'type'        => 'nine_lead_relay_field_mappings',
			'version'     => defined( 'NINE_LEAD_RELAY_VERSION' ) ? NINE_LEAD_RELAY_VERSION : '',
			'exported_at' => current_time( 'mysql', true ),
			'form_id'     => $form_id,
			'form_title'  => $this->get_form_title( $form_id ),
			'mappings'    => $this->build_form_mappings_export( $form_id ),
		);
	}

	/**
	 * Build a portable export payload for every form that has mappings.
	 *
	 * @since 1.7.0
	 * @return array Associative array ready for JSON encoding.
	 */
	public function export_all_mappings() {
		global $wpdb;

		$form_ids = $wpdb->get_col(
			$wpdb->prepare( 'SELECT DISTINCT form_id FROM %i ORDER BY form_id ASC', NINE_LEAD_RELAY_TABLE_MAPPINGS )
		);

		$forms = array();

		foreach ( (array) $form_ids as $form_id ) {
			$form_id  = absint( $form_id );
			$mappings = $this->build_form_mappings_export( $form_id );

			if ( empty( $mappings ) ) {
				continue;
			}

			$forms[] = array(
				'form_id'    => $form_id,
				'form_title' => $this->get_form_title( $form_id ),
				'mappings'   => $mappings,
			);
		}

		return array(
			'type'        => 'nine_lead_relay_field_mappings_backup',
			'version'     => defined( 'NINE_LEAD_RELAY_VERSION' ) ? NINE_LEAD_RELAY_VERSION : '',
			'exported_at' => current_time( 'mysql', true ),
			'forms'       => $forms,
		);
	}

	/**
	 * Build the mapping list (with human-readable GF labels) for one form.
	 *
	 * @since 1.7.0
	 * @param int $form_id Form ID.
	 * @return array List of mapping rows.
	 */
	private function build_form_mappings_export( $form_id ) {
		$mappings = $this->get_mappings( $form_id );

		if ( empty( $mappings ) ) {
			return array();
		}

		// Map GF field IDs to labels for readability in the exported file.
		$labels = array();
		foreach ( $this->get_gravity_form_fields( $form_id ) as $field ) {
			$labels[ (string) $field['id'] ] = $field['label'];
		}

		$export = array();

		foreach ( $mappings as $mapping ) {
			$gf_field_id = (string) $mapping->gf_field_id;
			$tag_names   = array();

			if ( 'ghl_apply_tag' === $mapping->ghl_field_key && ! empty( $mapping->tag_names ) ) {
				$decoded = json_decode( (string) $mapping->tag_names, true );
				if ( is_array( $decoded ) ) {
					$tag_names = array_values( array_filter( array_map( 'strval', $decoded ) ) );
				}
			}

			$export[] = array(
				'gf_field_id'    => $gf_field_id,
				'gf_field_label' => isset( $labels[ $gf_field_id ] ) ? $labels[ $gf_field_id ] : '',
				'ghl_field_key'  => (string) $mapping->ghl_field_key,
				'ghl_field_type' => isset( $mapping->ghl_field_type ) ? (string) $mapping->ghl_field_type : 'standard',
				'tag_names'      => $tag_names,
			);
		}

		return $export;
	}

	/**
	 * Import field mappings from a decoded export payload.
	 *
	 * Accepts both single-form (`nine_lead_relay_field_mappings`) and full-backup
	 * (`nine_lead_relay_field_mappings_backup`) shapes. Importing a form replaces
	 * that form's existing mappings entirely.
	 *
	 * @since 1.7.0
	 * @param mixed $payload        Decoded JSON (array/object) from the uploaded file.
	 * @param int   $target_form_id When > 0, all mappings are imported into this
	 *                              form (used by the per-form importer); when 0,
	 *                              each form keeps its own ID from the file.
	 * @return array|WP_Error Summary array, or WP_Error on malformed input.
	 */
	public function import_mappings( $payload, $target_form_id = 0 ) {
		$payload = json_decode( wp_json_encode( $payload ), true );

		if ( ! is_array( $payload ) ) {
			return new WP_Error( 'nine_lead_relay_import_invalid', __( 'The file could not be read as JSON.', 'nine-lead-relay' ) );
		}

		// Normalize both shapes into a list of form buckets.
		$buckets = array();

		if ( isset( $payload['forms'] ) && is_array( $payload['forms'] ) ) {
			foreach ( $payload['forms'] as $form ) {
				if ( isset( $form['mappings'] ) && is_array( $form['mappings'] ) ) {
					$buckets[] = array(
						'form_id'  => isset( $form['form_id'] ) ? absint( $form['form_id'] ) : 0,
						'mappings' => $form['mappings'],
					);
				}
			}
		} elseif ( isset( $payload['mappings'] ) && is_array( $payload['mappings'] ) ) {
			$buckets[] = array(
				'form_id'  => isset( $payload['form_id'] ) ? absint( $payload['form_id'] ) : 0,
				'mappings' => $payload['mappings'],
			);
		} else {
			return new WP_Error( 'nine_lead_relay_import_shape', __( 'This file does not contain any HighLevel field mappings.', 'nine-lead-relay' ) );
		}

		$target_form_id = absint( $target_form_id );

		// Per-form import: collapse everything into the chosen form.
		if ( $target_form_id > 0 ) {
			$merged = array();
			foreach ( $buckets as $bucket ) {
				$merged = array_merge( $merged, $bucket['mappings'] );
			}
			$buckets = array(
				array(
					'form_id'  => $target_form_id,
					'mappings' => $merged,
				),
			);
		}

		// Valid target form IDs (forms that actually exist on this site).
		$valid_form_ids = array();
		foreach ( $this->get_gravity_forms() as $form ) {
			$valid_form_ids[ absint( $form['id'] ) ] = true;
		}

		$imported_mappings = 0;
		$imported_forms    = 0;
		$skipped_forms     = array();
		$skipped_mappings  = 0;

		foreach ( $buckets as $bucket ) {
			$form_id = absint( $bucket['form_id'] );

			if ( $form_id <= 0 || ! isset( $valid_form_ids[ $form_id ] ) ) {
				$skipped_forms[] = $form_id;
				continue;
			}

			$sanitized = array();
			foreach ( $bucket['mappings'] as $raw ) {
				$row = $this->sanitize_import_mapping( $raw );
				if ( null === $row ) {
					$skipped_mappings++;
					continue;
				}
				$sanitized[] = $row;
			}

			if ( empty( $sanitized ) ) {
				$skipped_forms[] = $form_id;
				continue;
			}

			// Replace the form's mappings with the imported set.
			$this->delete_form_mappings( $form_id );

			$form_had_import = false;
			foreach ( $sanitized as $row ) {
				$result = $this->save_mapping(
					$form_id,
					$row['gf_field_id'],
					$row['ghl_field_key'],
					$row['ghl_field_type'],
					$row['tag_names']
				);

				if ( false !== $result ) {
					$imported_mappings++;
					$form_had_import = true;
				} else {
					$skipped_mappings++;
				}
			}

			if ( $form_had_import ) {
				$imported_forms++;
			}
		}

		return array(
			'imported_mappings' => $imported_mappings,
			'imported_forms'    => $imported_forms,
			'skipped_forms'     => array_values( array_unique( $skipped_forms ) ),
			'skipped_mappings'  => $skipped_mappings,
		);
	}

	/**
	 * Sanitize a single mapping row from an import payload.
	 *
	 * @since 1.7.0
	 * @param mixed $raw Raw mapping entry from the decoded file.
	 * @return array|null Sanitized row, or null if it is unusable.
	 */
	private function sanitize_import_mapping( $raw ) {
		if ( ! is_array( $raw ) ) {
			return null;
		}

		$gf_field_id   = isset( $raw['gf_field_id'] ) ? sanitize_text_field( (string) $raw['gf_field_id'] ) : '';
		$ghl_field_key = isset( $raw['ghl_field_key'] ) ? sanitize_text_field( (string) $raw['ghl_field_key'] ) : '';

		if ( '' === $gf_field_id || '' === $ghl_field_key ) {
			return null;
		}

		$ghl_field_type = isset( $raw['ghl_field_type'] ) && '' !== (string) $raw['ghl_field_type']
			? sanitize_text_field( (string) $raw['ghl_field_type'] )
			: 'standard';

		$tag_names_json = null;

		if ( 'ghl_apply_tag' === $ghl_field_key ) {
			$tags = array();
			$seen = array();

			if ( isset( $raw['tag_names'] ) && is_array( $raw['tag_names'] ) ) {
				foreach ( $raw['tag_names'] as $tag ) {
					if ( ! is_string( $tag ) && ! is_numeric( $tag ) ) {
						continue;
					}

					$tag = sanitize_text_field( (string) $tag );
					$key = strtolower( $tag );

					if ( '' === $tag || isset( $seen[ $key ] ) ) {
						continue;
					}

					$seen[ $key ] = true;
					$tags[]       = $tag;
				}
			}

			$tag_names_json = wp_json_encode( $tags );
		}

		return array(
			'gf_field_id'    => $gf_field_id,
			'ghl_field_key'  => $ghl_field_key,
			'ghl_field_type' => $ghl_field_type,
			'tag_names'      => $tag_names_json,
		);
	}

	/**
	 * Get a Gravity Form title by ID (empty string if unavailable).
	 *
	 * @since 1.7.0
	 * @param int $form_id Form ID.
	 * @return string Form title.
	 */
	private function get_form_title( $form_id ) {
		if ( ! class_exists( 'GFAPI' ) ) {
			return '';
		}

		$form = GFAPI::get_form( absint( $form_id ) );

		if ( ! $form || is_wp_error( $form ) ) {
			return '';
		}

		return isset( $form['title'] ) ? (string) $form['title'] : '';
	}

	/**
	 * Auto-suggest field matches between GF and HighLevel.
	 *
	 * @since 1.0.0
	 * @param string $gf_label    GF field label.
	 * @param string $gf_type     GF field type.
	 * @param array  $ghl_fields  HighLevel fields array.
	 * @return string|null Suggested HighLevel field key or null.
	 */
	public function suggest_field_match( $gf_label, $gf_type, $ghl_fields ) {
		$gf_label_lower = strtolower( trim( $gf_label ) );

		// Sub-input rows look like "Name (First)" — match on the sub-label.
		if ( preg_match( '/\(([^()]+)\)$/', $gf_label_lower, $matches ) ) {
			$sublabel_matches = array(
				'prefix'            => null,
				'first'             => 'firstName',
				'middle'            => null,
				'last'              => 'lastName',
				'suffix'            => null,
				'street address'    => 'address1',
				'address line 2'    => null,
				'city'              => 'city',
				'state / province'  => 'state',
				'zip / postal code' => 'postalCode',
				'country'           => 'country',
			);

			$sublabel = trim( $matches[1] );

			if ( array_key_exists( $sublabel, $sublabel_matches ) ) {
				return $sublabel_matches[ $sublabel ];
			}
		}

		// Create combined array of all HighLevel fields.
		$all_ghl_fields = array_merge(
			isset( $ghl_fields['standard'] ) ? $ghl_fields['standard'] : array(),
			isset( $ghl_fields['custom'] ) ? $ghl_fields['custom'] : array()
		);

		// Exact matches by label.
		$exact_matches = array(
			'first name'  => 'firstName',
			'last name'   => 'lastName',
			'email'       => 'email',
			'phone'       => 'phone',
			'company'     => 'companyName',
			'company name' => 'companyName',
			'address'     => 'address1',
			'city'        => 'city',
			'state'       => 'state',
			'zip'         => 'postalCode',
			'postal code' => 'postalCode',
			'zip code'    => 'postalCode',
			'country'     => 'country',
			'website'     => 'website',
			'source'      => 'source',
		);

		if ( isset( $exact_matches[ $gf_label_lower ] ) ) {
			return $exact_matches[ $gf_label_lower ];
		}

		// Partial matches by label.
		foreach ( $all_ghl_fields as $ghl_field ) {
			$ghl_name_lower = strtolower( $ghl_field['name'] );

			// Check if GF label contains HighLevel field name or vice versa.
			if ( strpos( $gf_label_lower, $ghl_name_lower ) !== false || strpos( $ghl_name_lower, $gf_label_lower ) !== false ) {
				return $ghl_field['key'];
			}
		}

		// Type-based matching.
		if ( 'email' === $gf_type ) {
			return 'email';
		}

		if ( 'phone' === $gf_type ) {
			return 'phone';
		}

		if ( 'website' === $gf_type ) {
			return 'website';
		}

		return null;
	}

	/**
	 * Transform GF entry data to HighLevel contact data based on mappings.
	 *
	 * @since 1.0.0
	 * @param array      $entry    GF entry data.
	 * @param array      $mappings Field mappings.
	 * @param array|null $form     GF form data, used to resolve multi-input
	 *                             values (checkboxes, multiselects). Optional
	 *                             for callers without form context.
	 * @param array|null $ghl_fields Optional HighLevel field definitions (the
	 *                             get_all_fields() shape), used to match
	 *                             choice values to HighLevel picklist options.
	 *                             Without it, option values are sent as-is.
	 * @return array HighLevel contact data.
	 */
	public function transform_entry_to_contact( $entry, $mappings, $form = null, $ghl_fields = null ) {
		$contact_data = array();
		$custom_fields = array();
		$tags          = array();

		$this->warnings = array();

		$custom_defs    = $this->index_custom_field_definitions( $ghl_fields );
		$format_by_type = $this->is_type_formatting_enabled();

		// Standard HighLevel contact fields.
		$standard_fields = array( 'firstName', 'lastName', 'email', 'phone', 'companyName', 'address1', 'city', 'state', 'postalCode', 'country', 'website', 'source', 'tags', 'dateOfBirth' );

		foreach ( $mappings as $mapping ) {
			$gf_field_id   = $mapping->gf_field_id;
			$ghl_field_key = $mapping->ghl_field_key;
			$ghl_field_type = isset( $mapping->ghl_field_type ) ? $mapping->ghl_field_type : 'standard';

			// Get value from entry.
			$value = $this->resolve_entry_value( $entry, $gf_field_id, $form );

			// A consent field's value lives in its .1 sub-input, so the parent
			// ID resolves empty (1.7.0 sent nothing). When the box is checked,
			// option-type mappings pick a HighLevel option in format_custom_value();
			// every other mapping gets the consent label (or "Yes"), which also
			// lets an apply-tag mapping fire.
			$consent_choice = false;

			// "Tags (field value)" is excluded: a consent label would be split on
			// commas into stray tags. Use an Apply Tag(s) mapping instead.
			if ( '' === trim( (string) $value ) && 'tags' !== $ghl_field_key && $format_by_type && $this->is_checked_consent( $entry, $gf_field_id, $form ) ) {
				if ( in_array( strtoupper( (string) $ghl_field_type ), self::OPTION_FIELD_TYPES, true ) ) {
					$consent_choice = true;
				} else {
					$value = $this->get_consent_label( $this->get_gf_field( $form, $gf_field_id ) );
				}
			}

			// Skip empty values ('0' is a real value, e.g. a No choice).
			if ( '' === trim( (string) $value ) && ! $consent_choice ) {
				continue;
			}

			// Apply-tag mapping: the field's value only gates whether the
			// configured tags are applied; it is not sent to HighLevel itself.
			if ( 'ghl_apply_tag' === $ghl_field_key ) {
				$tags = array_merge( $tags, $this->get_mapping_tag_names( $mapping ) );
				continue;
			}

			// Handle tags separately (array).
			if ( 'tags' === $ghl_field_key ) {
				// Split comma-separated tags.
				$tags = array_merge( $tags, array_map( 'trim', explode( ',', $value ) ) );
			} elseif ( 'country' === $ghl_field_key ) {
				// HighLevel rejects the whole contact when it doesn't know the
				// country, so an unknown one is left out instead.
				$country = $this->get_country_code( $value );

				if ( '' === $country ) {
					/* translators: %s: submitted country */
					$this->warnings[] = sprintf( __( 'Country "%s" was not recognized, so it was left out.', 'nine-lead-relay' ), sanitize_text_field( $value ) );
				} else {
					$contact_data['country'] = $country;
				}
			} elseif ( in_array( $ghl_field_key, $standard_fields, true ) ) {
				// Standard field.
				$contact_data[ $ghl_field_key ] = sanitize_text_field( $value );
			} else {
				$field_value = sanitize_text_field( $value );
				$type_key    = strtoupper( (string) $ghl_field_type );

				// Type-aware formatting for known HighLevel dataTypes only; anything
				// else keeps the 1.7.0 sanitized string above.
				if ( $format_by_type && in_array( $type_key, self::TYPED_FIELD_TYPES, true ) ) {
					$ghl_def     = isset( $custom_defs[ (string) $ghl_field_key ] ) ? $custom_defs[ (string) $ghl_field_key ] : null;
					$field_value = $this->format_custom_value( $value, $type_key, $mapping, $entry, $form, $ghl_def );
				}

				/**
				 * Filter a custom field value before it is sent to HighLevel.
				 *
				 * Return null to leave the field out of the payload.
				 *
				 * @since 1.8.0
				 * @param mixed      $formatted      Formatted value (string or array of strings), or null when skipped.
				 * @param string     $raw            Value resolved from the entry before formatting.
				 * @param string     $ghl_field_type Mapping's HighLevel dataType.
				 * @param object     $mapping        Mapping row.
				 * @param array      $entry          GF entry.
				 * @param array|null $form           GF form.
				 */
				$field_value = apply_filters( 'nine_lead_relay_gf_format_custom_value', $field_value, $value, $ghl_field_type, $mapping, $entry, $form );

				if ( null === $field_value ) {
					continue;
				}

				// Custom field - store with field ID for later formatting.
				// The ghl_field_key could be the field ID or the field key.
				$custom_fields[] = array(
					'id'          => $ghl_field_key, // Assuming this is the custom field ID from HighLevel.
					'key'         => $ghl_field_key, // Use same as ID if key not available.
					'field_value' => $field_value,
				);
			}
		}

		// Add custom fields if any exist (HighLevel expects customFields as array of objects).
		if ( ! empty( $custom_fields ) ) {
			$contact_data['customFields'] = $custom_fields;
		}

		// Deduplicate tags case-insensitively (HighLevel treats "VIP" and "vip" as one).
		if ( ! empty( $tags ) ) {
			$seen = array();

			foreach ( $tags as $tag ) {
				$tag = trim( (string) $tag );
				$key = strtolower( $tag );

				if ( '' === $tag || isset( $seen[ $key ] ) ) {
					continue;
				}

				$seen[ $key ]           = true;
				$contact_data['tags'][] = $tag;
			}
		}

		return $contact_data;
	}

	/**
	 * Get the two-letter code for a submitted country.
	 *
	 * Accepts a code, a Gravity Forms country name (in English, or in the
	 * language of the site or the current user) and other common English forms
	 * of a name. A name that could mean two countries is not guessed.
	 *
	 * @since 1.10.0
	 * @param string $value Submitted country.
	 * @return string ISO 3166-1 alpha-2 code, or '' when unknown.
	 */
	private function get_country_code( $value ) {
		static $aliases = array(
			'usa'                                           => 'US',
			'unitedstatesofamerica'                         => 'US',
			'unitedstatesus'                                => 'US',
			'unitedstatesusa'                               => 'US',
			'unitedstatesofamericausa'                      => 'US',
			'america'                                       => 'US',
			'uk'                                            => 'GB',
			'greatbritain'                                  => 'GB',
			'unitedkingdomuk'                               => 'GB',
			'unitedkingdomgb'                               => 'GB',
			'unitedkingdomofgreatbritainandnorthernireland' => 'GB',
			'england'                                       => 'GB',
			'scotland'                                      => 'GB',
			'wales'                                         => 'GB',
			'northernireland'                               => 'GB',
			'republicofireland'                             => 'IE',
			'irelandrepublicof'                             => 'IE',
			'uae'                                           => 'AE',
			'turkey'                                        => 'TR',
			'czechrepublic'                                 => 'CZ',
			'southkorea'                                    => 'KR',
			'republicofkorea'                               => 'KR',
			'northkorea'                                    => 'KP',
			'democraticpeoplesrepublicofkorea'              => 'KP',
			'russia'                                        => 'RU',
			'iranislamicrepublicof'                         => 'IR',
			'islamicrepublicofiran'                         => 'IR',
			'moldovarepublicof'                             => 'MD',
			'republicofmoldova'                             => 'MD',
			'boliviaplurinationalstateof'                   => 'BO',
			'plurinationalstateofbolivia'                   => 'BO',
			'venezuelabolivarianrepublicof'                 => 'VE',
			'bolivarianrepublicofvenezuela'                 => 'VE',
			'taiwanprovinceofchina'                         => 'TW',
			'micronesiafederatedstatesof'                   => 'FM',
			'federatedstatesofmicronesia'                   => 'FM',
			'ivorycoast'                                    => 'CI',
			'capeverde'                                     => 'CV',
			'swaziland'                                     => 'SZ',
			'macedonia'                                     => 'MK',
			'republicofnorthmacedonia'                      => 'MK',
			'macedoniatheformeryugoslavrepublicof'          => 'MK',
			'syria'                                         => 'SY',
			'syrianarabrepublic'                            => 'SY',
			'tanzania'                                      => 'TZ',
			'tanzaniaunitedrepublicof'                      => 'TZ',
			'unitedrepublicoftanzania'                      => 'TZ',
			'laos'                                          => 'LA',
			'brunei'                                        => 'BN',
			'palestine'                                     => 'PS',
			'stateofpalestine'                              => 'PS',
			'palestinianterritory'                          => 'PS',
			'vaticancity'                                   => 'VA',
			'vatican'                                       => 'VA',
			'holyseevaticancitystate'                       => 'VA',
			'thenetherlands'                                => 'NL',
			'holland'                                       => 'NL',
			'burma'                                         => 'MM',
			'easttimor'                                     => 'TL',
			'macau'                                         => 'MO',
			'hongkongsar'                                   => 'HK',
			'hongkongsarchina'                              => 'HK',
			'thebahamas'                                    => 'BS',
			'bahamasthe'                                    => 'BS',
			'thegambia'                                     => 'GM',
			'gambiathe'                                     => 'GM',
			'democraticrepublicofthecongo'                  => 'CD',
			'congothedemocraticrepublicofthe'               => 'CD',
			'congokinshasa'                                 => 'CD',
			'drcongo'                                       => 'CD',
			'republicofthecongo'                            => 'CG',
			'congobrazzaville'                              => 'CG',
			'falklandislandsmalvinas'                       => 'FK',
			'cocoskeelingislands'                           => 'CC',
			'britishvirginislands'                          => 'VG',
			'virginislandsbritish'                          => 'VG',
			'usvirginislands'                               => 'VI',
			'unitedstatesvirginislands'                     => 'VI',
			'virginislandsus'                               => 'VI',
			'saintmartinfrenchpart'                         => 'MF',
			'sintmaartendutchpart'                          => 'SX',
			'saintmartindutchpart'                          => 'SX',
			'kosovo'                                        => 'XK',
			'xk'                                            => 'XK',
		);

		// Countries Gravity Forms offers that are not on HighLevel's list.
		static $unsupported = array( 'BL', 'BQ', 'CW', 'SS' );

		if ( ! class_exists( 'GF_Field_Address' ) ) {
			return '';
		}

		$needle = self::normalize_country( $value );

		if ( isset( $aliases[ $needle ] ) ) {
			return $aliases[ $needle ];
		}

		$lists = $this->get_country_lists();
		$code  = strtoupper( $needle );

		if ( isset( $lists[0][ $code ] ) ) {
			return in_array( $code, $unsupported, true ) ? '' : $code;
		}

		$codes = array();

		foreach ( $lists as $names ) {
			$codes = array_merge( $codes, array_keys( $names, $needle, true ) );
		}

		$codes = array_unique( $codes );
		$code  = 1 === count( $codes ) ? (string) reset( $codes ) : '';

		return in_array( $code, $unsupported, true ) ? '' : $code;
	}

	/**
	 * Get Gravity Forms' country names, normalized, in every language a value
	 * may be in: the current one, the site's and English.
	 *
	 * @since 1.10.0
	 * @return array[] Lists of code => name.
	 */
	private function get_country_lists() {
		$site    = get_locale();
		$address = new GF_Field_Address();
		$lists   = array( $address->get_default_countries() );

		// In wp-admin the language is the user's, not the one of the form.
		if ( determine_locale() !== $site && switch_to_locale( $site ) ) {
			// WordPress may not find Gravity Forms' own translation folder.
			GFCommon::load_gf_text_domain();
			$lists[] = $address->get_default_countries();

			restore_previous_locale();
			GFCommon::load_gf_text_domain();
		}

		$english = static function ( $translation, $text ) {
			return $text;
		};

		// "Georgia" is translated with a context, to tell it from the US state.
		add_filter( 'gettext_gravityforms', $english, PHP_INT_MAX, 2 );
		add_filter( 'gettext_with_context_gravityforms', $english, PHP_INT_MAX, 2 );
		$lists[] = $address->get_default_countries();
		remove_filter( 'gettext_gravityforms', $english, PHP_INT_MAX );
		remove_filter( 'gettext_with_context_gravityforms', $english, PHP_INT_MAX );

		foreach ( $lists as $i => $names ) {
			$lists[ $i ] = array_map( array( __CLASS__, 'normalize_country' ), $names );
		}

		return $lists;
	}

	/**
	 * Normalize a country name for comparison: ignores case, accents, spaces
	 * and punctuation.
	 *
	 * @since 1.10.0
	 * @param string $name Country name.
	 * @return string
	 */
	private static function normalize_country( $name ) {
		// A fixed locale, because "ö" would otherwise become "oe" in German only.
		$name = remove_accents( html_entity_decode( (string) $name, ENT_QUOTES, 'UTF-8' ), 'en_US' );
		$name = (string) preg_replace( '/[^\p{L}\p{M}\p{N}]+/u', '', $name );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
	}

	/**
	 * Resolve a mapped field's value from the entry.
	 *
	 * Choice fields don't store their value under the plain field ID: checkboxes
	 * write one sub-key per checked box ($entry['3.1'], $entry['3.2'], …) and
	 * multiselects store a JSON string. When form context is available, defer to
	 * Gravity Forms' own export resolution, which joins checked choice labels
	 * and decodes multiselects; otherwise (or when it yields nothing) fall back
	 * to the raw entry value.
	 *
	 * @since 1.6.0
	 * @param array      $entry       GF entry data.
	 * @param string     $gf_field_id Mapped field or input ID (e.g. '3' or '3.3').
	 * @param array|null $form        GF form data or null.
	 * @return string Resolved value, '' if the field is empty.
	 */
	private function resolve_entry_value( $entry, $gf_field_id, $form ) {
		$raw = isset( $entry[ $gf_field_id ] ) ? $entry[ $gf_field_id ] : '';

		if ( empty( $form ) || ! class_exists( 'GFAPI' ) ) {
			return $raw;
		}

		$field = GFAPI::get_field( $form, $gf_field_id );

		if ( ! is_object( $field ) || ! method_exists( $field, 'get_value_export' ) ) {
			return $raw;
		}

		$value = $field->get_value_export( $entry, (string) $gf_field_id, true );

		if ( is_array( $value ) ) {
			$value = implode( ', ', array_filter( array_map( 'strval', $value ) ) );
		}

		$value = trim( (string) $value );

		return '' !== $value ? $value : $raw;
	}

	/**
	 * Get the warnings collected by the last transform_entry_to_contact() call.
	 *
	 * @since 1.8.0
	 * @return array List of warning strings.
	 */
	public function get_warnings() {
		return $this->warnings;
	}

	/**
	 * Whether custom field values are formatted by their HighLevel dataType.
	 *
	 * Define NINE_LEAD_RELAY_DISABLE_TYPE_FORMATTING as true, or return false from
	 * the `nine_lead_relay_gf_type_formatting_enabled` filter, to restore the 1.7.0
	 * behaviour (every custom field sent as a plain sanitized string).
	 *
	 * @since 1.8.0
	 * @return bool
	 */
	public function is_type_formatting_enabled() {
		$enabled = ! ( defined( 'NINE_LEAD_RELAY_DISABLE_TYPE_FORMATTING' ) && NINE_LEAD_RELAY_DISABLE_TYPE_FORMATTING );

		/**
		 * Filter whether type-aware custom field formatting is enabled.
		 *
		 * @since 1.8.0
		 * @param bool $enabled Default true unless the constant disables it.
		 */
		return (bool) apply_filters( 'nine_lead_relay_gf_type_formatting_enabled', $enabled );
	}

	/**
	 * Normalise a choice/option label for loose comparison: ignores case,
	 * whitespace, and straight/curly quote and inch/foot marks.
	 *
	 * Mirrored in admin/js/nine-lead-relay-admin.js (normalizeOption) — keep in sync.
	 *
	 * @since 1.8.0
	 * @param string $text Label.
	 * @return string Normalised label.
	 */
	public static function normalize_option( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
		$text = str_replace( array( '"', "'", '`', "\xC2\xB4", "\xE2\x80\x9C", "\xE2\x80\x9D", "\xE2\x80\x9E", "\xE2\x80\x98", "\xE2\x80\x99", "\xE2\x80\x9A", "\xE2\x80\xB2", "\xE2\x80\xB3" ), '', $text );
		$text = preg_replace( '/\s+/u', '', $text );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * Find the HighLevel option matching any of the candidate labels.
	 *
	 * @since 1.8.0
	 * @param array $candidates Labels to try, in order (e.g. choice text, then value).
	 * @param array $options    HighLevel picklist options.
	 * @return string|null Exact HighLevel option text, or null if none matches.
	 */
	private function match_option( $candidates, $options ) {
		foreach ( $candidates as $candidate ) {
			// Exact match first so an identical value is returned untouched.
			foreach ( $options as $option ) {
				if ( (string) $option === (string) $candidate ) {
					return (string) $option;
				}
			}
		}

		foreach ( $candidates as $candidate ) {
			$needle = self::normalize_option( $candidate );

			if ( '' === $needle ) {
				continue;
			}

			foreach ( $options as $option ) {
				if ( self::normalize_option( $option ) === $needle ) {
					return (string) $option;
				}
			}
		}

		return null;
	}

	/**
	 * Index custom field definitions by both id and key.
	 *
	 * @since 1.8.0
	 * @param array|null $ghl_fields get_all_fields() result or null.
	 * @return array Map of id/key => definition.
	 */
	private function index_custom_field_definitions( $ghl_fields ) {
		$index = array();

		if ( ! is_array( $ghl_fields ) || empty( $ghl_fields['custom'] ) || ! is_array( $ghl_fields['custom'] ) ) {
			return $index;
		}

		foreach ( $ghl_fields['custom'] as $def ) {
			if ( ! is_array( $def ) ) {
				continue;
			}

			foreach ( array( 'id', 'key' ) as $prop ) {
				if ( ! empty( $def[ $prop ] ) && ! isset( $index[ (string) $def[ $prop ] ] ) ) {
					$index[ (string) $def[ $prop ] ] = $def;
				}
			}
		}

		return $index;
	}

	/**
	 * Get a HighLevel field definition's picklist options.
	 *
	 * @since 1.8.0
	 * @param array|null $ghl_def Field definition.
	 * @return array|null Options, or null when unknown (old cache, no definition).
	 */
	private function get_definition_options( $ghl_def ) {
		if ( ! is_array( $ghl_def ) || ! isset( $ghl_def['options'] ) || ! is_array( $ghl_def['options'] ) || empty( $ghl_def['options'] ) ) {
			return null;
		}

		return array_values( array_map( 'strval', $ghl_def['options'] ) );
	}

	/**
	 * Get the GF field object for a mapping, if form context is available.
	 *
	 * @since 1.8.0
	 * @param array|null $form        GF form.
	 * @param string     $gf_field_id Field or input ID.
	 * @return GF_Field|null
	 */
	private function get_gf_field( $form, $gf_field_id ) {
		if ( empty( $form ) || ! class_exists( 'GFAPI' ) ) {
			return null;
		}

		$field = GFAPI::get_field( $form, $gf_field_id );

		return is_object( $field ) ? $field : null;
	}

	/**
	 * Get a GF field's input type ('' when unknown).
	 *
	 * @since 1.8.0
	 * @param GF_Field|null $field GF field.
	 * @return string
	 */
	private function get_gf_input_type( $field ) {
		if ( ! $field ) {
			return '';
		}

		return method_exists( $field, 'get_input_type' ) ? (string) $field->get_input_type() : (string) $field->type;
	}

	/**
	 * Whether a mapping points at a consent field whose box is checked.
	 *
	 * @since 1.8.0
	 * @param array      $entry       GF entry.
	 * @param string     $gf_field_id Mapped field ID.
	 * @param array|null $form        GF form.
	 * @return bool
	 */
	private function is_checked_consent( $entry, $gf_field_id, $form ) {
		$field = $this->get_gf_field( $form, $gf_field_id );

		if ( 'consent' !== $this->get_gf_input_type( $field ) ) {
			return false;
		}

		$base_id = strtok( (string) $gf_field_id, '.' );

		return isset( $entry[ $base_id . '.1' ] ) && '' !== trim( (string) $entry[ $base_id . '.1' ] );
	}

	/**
	 * Get the selected choices of a mapped field as candidate pairs.
	 *
	 * Checkboxes and multiselects return one pair per selected choice (so a
	 * label containing a comma stays intact); anything else returns the
	 * already-resolved value as a single choice.
	 *
	 * @since 1.8.0
	 * @param array      $entry       GF entry.
	 * @param string     $gf_field_id Mapped field ID.
	 * @param array|null $form        GF form.
	 * @param string     $value       Value resolved by resolve_entry_value().
	 * @return array List of array( 'text' => ..., 'value' => ... ).
	 */
	private function get_selected_choices( $entry, $gf_field_id, $form, $value ) {
		$field      = $this->get_gf_field( $form, $gf_field_id );
		$input_type = $this->get_gf_input_type( $field );
		$selected   = array();

		// A single checkbox input (e.g. '3.2') is a single value.
		if ( $field && false === strpos( (string) $gf_field_id, '.' ) ) {
			if ( 'checkbox' === $input_type && is_array( $field->inputs ) ) {
				foreach ( $field->inputs as $input ) {
					$input_value = isset( $entry[ (string) $input['id'] ] ) ? (string) $entry[ (string) $input['id'] ] : '';

					if ( '' !== trim( $input_value ) ) {
						$selected[] = $input_value;
					}
				}
			} elseif ( 'multiselect' === $input_type ) {
				$raw      = isset( $entry[ (string) $gf_field_id ] ) ? $entry[ (string) $gf_field_id ] : '';
				$selected = method_exists( $field, 'to_array' ) ? (array) $field->to_array( $raw ) : array_map( 'trim', explode( ',', (string) $raw ) );
				$selected = array_filter( array_map( 'strval', $selected ), 'strlen' );
			}
		}

		if ( empty( $selected ) ) {
			return array(
				array(
					'text'  => (string) $value,
					'value' => (string) $value,
				),
			);
		}

		$pairs = array();

		foreach ( $selected as $choice_value ) {
			// Priced choices (product option fields) store "value|price".
			if ( ! empty( $field->enablePrice ) && false !== strpos( $choice_value, '|' ) ) {
				$parts        = explode( '|', $choice_value, 2 );
				$choice_value = $parts[0];
			}

			$text = $choice_value;

			if ( is_array( $field->choices ) ) {
				foreach ( $field->choices as $choice ) {
					if ( isset( $choice['value'] ) && (string) $choice['value'] === $choice_value ) {
						$text = isset( $choice['text'] ) ? (string) $choice['text'] : $choice_value;
						break;
					}
				}
			}

			$pairs[] = array(
				'text'  => $text,
				'value' => $choice_value,
			);
		}

		return $pairs;
	}

	/**
	 * Text to send for a checked consent box on a non-option mapping: the
	 * field's checkbox label, or "Yes" when it has none.
	 *
	 * @since 1.8.0
	 * @param GF_Field|null $field Consent field.
	 * @return string
	 */
	private function get_consent_label( $field ) {
		$label = $field && isset( $field->checkboxLabel ) ? trim( wp_strip_all_tags( (string) $field->checkboxLabel ) ) : '';

		return '' !== $label ? $label : 'Yes';
	}

	/**
	 * Pick the option to send for a checked consent box.
	 *
	 * @since 1.8.0
	 * "Yes" is a value sent to HighLevel, so it is deliberately not translated.
	 *
	 * @param array|null $options HighLevel picklist options, or null when unknown.
	 * @param string     $label   Field label for warnings.
	 * @return string
	 */
	private function get_consent_option( $options, $label = '' ) {
		if ( is_array( $options ) && 1 === count( $options ) ) {
			return (string) $options[0];
		}

		if ( is_array( $options ) ) {
			$match = $this->match_option( array( 'Yes' ), $options );

			if ( null !== $match ) {
				return $match;
			}

			/* translators: %s: GF field label */
			$this->warnings[] = sprintf( __( '%s: the HighLevel field has no single or "Yes" option to record consent; sent "Yes".', 'nine-lead-relay' ), $label );
		}

		return 'Yes';
	}

	/**
	 * Format a custom field value according to its HighLevel dataType.
	 *
	 * @since 1.8.0
	 * @param string     $value    Value resolved from the entry.
	 * @param string     $type     Upper-cased HighLevel dataType (one of TYPED_FIELD_TYPES).
	 * @param object     $mapping  Mapping row.
	 * @param array      $entry    GF entry.
	 * @param array|null $form     GF form.
	 * @param array|null $ghl_def  HighLevel custom field definition, if known.
	 * @return string|array|null Value to send; null to leave the field out.
	 */
	private function format_custom_value( $value, $type, $mapping, $entry, $form, $ghl_def ) {
		$gf_field_id = (string) $mapping->gf_field_id;
		$field       = $this->get_gf_field( $form, $gf_field_id );
		$input_type  = $this->get_gf_input_type( $field );
		$label       = $field && '' !== (string) $field->label ? (string) $field->label : /* translators: %s: GF field ID */ sprintf( __( 'GF field %s', 'nine-lead-relay' ), $gf_field_id );
		$options     = $this->get_definition_options( $ghl_def );
		$is_consent  = 'consent' === $input_type;

		switch ( $type ) {
			case 'LARGE_TEXT':
				return sanitize_textarea_field( $value );

			case 'MULTIPLE_OPTIONS':
			case 'CHECKBOX':
				if ( $is_consent ) {
					return array( $this->get_consent_option( $options, $label ) );
				}

				$out = array();

				foreach ( $this->get_selected_choices( $entry, $gf_field_id, $form, $value ) as $choice ) {
					$send = sanitize_text_field( $choice['text'] );

					if ( null !== $options ) {
						$match = $this->match_option( array( $choice['text'], $choice['value'] ), $options );

						if ( null !== $match ) {
							$send = $match;
						} else {
							/* translators: 1: GF field label, 2: submitted choice */
							$this->warnings[] = sprintf( __( '%1$s: "%2$s" has no matching option in the HighLevel field; sent as-is.', 'nine-lead-relay' ), $label, $send );
						}
					}

					if ( '' !== $send && ! in_array( $send, $out, true ) ) {
						$out[] = $send;
					}
				}

				return $out;

			case 'SINGLE_OPTIONS':
			case 'RADIO':
				$send = $is_consent ? $this->get_consent_option( $options, $label ) : sanitize_text_field( $value );

				if ( null === $options ) {
					return $send;
				}

				$candidates = array( $value );

				// Also try the stored choice value when it differs from its label.
				$raw = isset( $entry[ $gf_field_id ] ) ? (string) $entry[ $gf_field_id ] : '';
				if ( '' !== $raw && $raw !== $value ) {
					$candidates[] = $raw;
				}

				$match = $is_consent ? $send : $this->match_option( $candidates, $options );

				if ( null === $match ) {
					/* translators: 1: GF field label, 2: submitted value */
					$this->warnings[] = sprintf( __( '%1$s: "%2$s" has no matching option in the HighLevel field; sent as-is.', 'nine-lead-relay' ), $label, $send );
					return $send;
				}

				return $match;

			case 'DATE':
				return $this->format_date_value( $value, $entry, $gf_field_id, $field, $input_type, $label );

			case 'NUMERICAL':
			case 'MONETORY':
				return $this->format_number_value( $value, $entry, $gf_field_id, $field, $input_type, $label );

			case 'FILE_UPLOAD':
				/* translators: %s: GF field label */
				$this->warnings[] = sprintf( __( '%s: HighLevel file upload fields cannot be filled through the API, so this value was skipped. Map the field to a HighLevel text field to send the file URL instead.', 'nine-lead-relay' ), $label );
				return null;
		}

		return sanitize_text_field( $value );
	}

	/**
	 * Format a date value as Y-m-d.
	 *
	 * GF date fields store Y-m-d in the entry while get_value_export() returns
	 * the display format, so the raw entry value wins when it's already Y-m-d.
	 *
	 * @since 1.8.0
	 * @param string        $value       Resolved value.
	 * @param array         $entry       GF entry.
	 * @param string        $gf_field_id Mapped field ID.
	 * @param GF_Field|null $field       GF field.
	 * @param string        $input_type  GF input type.
	 * @param string        $label       Field label for warnings.
	 * @return string
	 */
	private function format_date_value( $value, $entry, $gf_field_id, $field, $input_type, $label ) {
		$raw = isset( $entry[ $gf_field_id ] ) ? trim( (string) $entry[ $gf_field_id ] ) : '';

		foreach ( array( $raw, trim( (string) $value ) ) as $candidate ) {
			if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $candidate, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
				return $candidate;
			}
		}

		// A GF date field in display format: parse it with the field's own format.
		if ( 'date' === $input_type && class_exists( 'GFCommon' ) && method_exists( 'GFCommon', 'parse_date' ) ) {
			$format = ! empty( $field->dateFormat ) ? $field->dateFormat : 'mdy';
			$parts  = GFCommon::parse_date( $value, $format );

			if ( ! empty( $parts['year'] ) && ! empty( $parts['month'] ) && ! empty( $parts['day'] ) && checkdate( (int) $parts['month'], (int) $parts['day'], (int) $parts['year'] ) ) {
				return sprintf( '%04d-%02d-%02d', $parts['year'], $parts['month'], $parts['day'] );
			}
		}

		// Other text: only accept a complete, unambiguous date ("3 Nov 2026",
		// "November 3, 2026"). Bare years, month names, relative phrases and
		// numeric d/m vs m/d forms are sent as-is with a warning.
		$text = trim( (string) $value );

		if ( ! preg_match( '#^\d{1,2}[/.\-]\d{1,2}[/.\-]\d{2,4}$#', $text ) ) {
			$parts = date_parse( $text );

			if ( empty( $parts['error_count'] ) && false !== $parts['year'] && false !== $parts['month'] && false !== $parts['day'] && empty( $parts['relative'] ) && checkdate( (int) $parts['month'], (int) $parts['day'], (int) $parts['year'] ) ) {
				return sprintf( '%04d-%02d-%02d', $parts['year'], $parts['month'], $parts['day'] );
			}
		}

		/* translators: 1: GF field label, 2: submitted value */
		$this->warnings[] = sprintf( __( '%1$s: "%2$s" could not be read as a date; sent as-is.', 'nine-lead-relay' ), $label, $value );

		return sanitize_text_field( $value );
	}

	/**
	 * Format a numeric/monetary value: strip currency symbols and thousands
	 * separators.
	 *
	 * @since 1.8.0
	 * @param string        $value       Resolved value.
	 * @param array         $entry       GF entry.
	 * @param string        $gf_field_id Mapped field ID.
	 * @param GF_Field|null $field       GF field.
	 * @param string        $input_type  GF input type.
	 * @param string        $label       Field label for warnings.
	 * @return string
	 */
	private function format_number_value( $value, $entry, $gf_field_id, $field, $input_type, $label ) {
		$value = trim( (string) $value );

		if ( is_numeric( $value ) ) {
			return $value;
		}

		// GF number fields store a clean number in the entry.
		$raw = isset( $entry[ $gf_field_id ] ) ? trim( (string) $entry[ $gf_field_id ] ) : '';
		if ( 'number' === $input_type && is_numeric( $raw ) ) {
			return $raw;
		}

		// Drop a leading/trailing currency symbol or code ("$", "USD ", " €"),
		// then accept only a well-formed number. Anything else ("12,5" in a
		// decimal-point form, "Room 4, Floor 2") is sent as-is with a warning
		// rather than silently turned into a different number.
		$decimal_comma = $field && isset( $field->numberFormat ) && 'decimal_comma' === $field->numberFormat;
		$core          = preg_replace( '/^[^\d\-]*|[^\d]*$/u', '', $value );

		if ( $decimal_comma ) {
			if ( preg_match( '/^-?(\d{1,3}(\.\d{3})+|\d+)(,\d+)?$/', $core ) ) {
				return str_replace( ',', '.', str_replace( '.', '', $core ) );
			}
		} elseif ( preg_match( '/^-?(\d{1,3}(,\d{3})+|\d+)(\.\d+)?$/', $core ) ) {
			return str_replace( ',', '', $core );
		}

		/* translators: 1: GF field label, 2: submitted value */
		$this->warnings[] = sprintf( __( '%1$s: "%2$s" is not a number; sent as-is.', 'nine-lead-relay' ), $label, $value );

		return sanitize_text_field( $value );
	}

	/**
	 * Get the configured tag names for an apply-tag mapping.
	 *
	 * @since 1.6.0
	 * @param object $mapping Mapping row.
	 * @return array Tag names, empty on missing column or malformed JSON.
	 */
	private function get_mapping_tag_names( $mapping ) {
		if ( ! isset( $mapping->tag_names ) || '' === (string) $mapping->tag_names ) {
			return array();
		}

		$decoded = json_decode( (string) $mapping->tag_names, true );

		if ( ! is_array( $decoded ) ) {
			return array();
		}

		return array_values( array_filter( $decoded, 'is_string' ) );
	}

	/**
	 * Check if form integration is enabled.
	 *
	 * @since 1.0.0
	 * @param int $form_id Form ID.
	 * @return bool True if enabled, false otherwise.
	 */
	public function is_form_enabled( $form_id ) {
		global $wpdb;

		// Check if form_enabled column exists using INFORMATION_SCHEMA (prepared).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$columns = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = %s',
				DB_NAME,
				NINE_LEAD_RELAY_TABLE_MAPPINGS,
				'form_enabled'
			)
		);

		// If column doesn't exist, assume enabled (backward compatibility).
		if ( empty( $columns ) ) {
			return true;
		}

		$enabled = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT MIN(form_enabled) FROM %i WHERE form_id = %d',
				NINE_LEAD_RELAY_TABLE_MAPPINGS,
				$form_id
			)
		);

		// The flag is stored on every mapping row. MIN() keeps a paused form
		// paused when a mapping added later carries the column default of 1.
		// Default to enabled if no mappings exist yet.
		return null === $enabled ? true : (bool) $enabled;
	}

	/**
	 * Toggle form integration enabled status.
	 *
	 * @since 1.0.0
	 * @param int  $form_id Form ID.
	 * @param bool $enabled Enabled status.
	 * @return bool True on success, false on failure.
	 */
	public function toggle_form_enabled( $form_id, $enabled ) {
		global $wpdb;

		$result = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET form_enabled = %d WHERE form_id = %d',
				NINE_LEAD_RELAY_TABLE_MAPPINGS,
				$enabled ? 1 : 0,
				$form_id
			)
		);

		return false !== $result;
	}
}
