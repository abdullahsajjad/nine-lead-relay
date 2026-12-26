<?php
/**
 * The admin-specific functionality of the plugin.
 *
 * @package    Nine_Lead_Relay
 * @subpackage Nine_Lead_Relay/admin
 */

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The admin-specific functionality of the plugin.
 */
class Nine_Lead_Relay_Admin {

	/**
	 * Initialize the class.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );

		// AJAX handlers.
		add_action( 'wp_ajax_nine_lead_relay_save_token', array( $this, 'ajax_save_token' ) );
		add_action( 'wp_ajax_nine_lead_relay_disconnect', array( $this, 'ajax_disconnect' ) );
		add_action( 'wp_ajax_nine_lead_relay_test_connection', array( $this, 'ajax_test_connection' ) );
		add_action( 'wp_ajax_nine_lead_relay_get_fields', array( $this, 'ajax_get_fields' ) );
		add_action( 'wp_ajax_nine_lead_relay_save_mapping', array( $this, 'ajax_save_mapping' ) );
		add_action( 'wp_ajax_nine_lead_relay_delete_mapping', array( $this, 'ajax_delete_mapping' ) );
		add_action( 'wp_ajax_nine_lead_relay_clear_form_mappings', array( $this, 'ajax_clear_form_mappings' ) );
		add_action( 'wp_ajax_nine_lead_relay_export_mappings', array( $this, 'ajax_export_mappings' ) );
		add_action( 'wp_ajax_nine_lead_relay_import_mappings', array( $this, 'ajax_import_mappings' ) );
		add_action( 'wp_ajax_nine_lead_relay_toggle_form', array( $this, 'ajax_toggle_form' ) );
		add_action( 'wp_ajax_nine_lead_relay_get_pipelines', array( $this, 'ajax_get_pipelines' ) );
		add_action( 'wp_ajax_nine_lead_relay_save_opportunity_settings', array( $this, 'ajax_save_opportunity_settings' ) );
		add_action( 'wp_ajax_nine_lead_relay_get_opportunity_settings', array( $this, 'ajax_get_opportunity_settings' ) );
		add_action( 'wp_ajax_nine_lead_relay_get_location_tags', array( $this, 'ajax_get_location_tags' ) );
		add_action( 'wp_ajax_nine_lead_relay_save_form_tags', array( $this, 'ajax_save_form_tags' ) );
		add_action( 'wp_ajax_nine_lead_relay_get_form_tags', array( $this, 'ajax_get_form_tags' ) );

		// Logs AJAX handlers.
		add_action( 'wp_ajax_nine_lead_relay_clear_logs', array( $this, 'ajax_clear_logs' ) );
		add_action( 'wp_ajax_nine_lead_relay_retry_submission', array( $this, 'ajax_retry_submission' ) );
		add_action( 'wp_ajax_nine_lead_relay_save_alert_settings', array( $this, 'ajax_save_alert_settings' ) );
	}

	/**
	 * Register the administration menu for this plugin.
	 *
	 * @since 1.0.0
	 */
	public function add_admin_menu() {
		// Main menu — defaults to Form Map page.
		add_menu_page(
			__( 'Nine Lead Relay', 'nine-lead-relay' ),
			__( 'Nine Lead Relay', 'nine-lead-relay' ),
			'manage_options',
			'nine-lead-relay',
			array( $this, 'display_field_mapping_page' ),
			'dashicons-share-alt',
			30
		);

		// Form Map submenu (same slug as main — first item).
		add_submenu_page(
			'nine-lead-relay',
			__( 'Form Map', 'nine-lead-relay' ),
			__( 'Form Map', 'nine-lead-relay' ),
			'manage_options',
			'nine-lead-relay',
			array( $this, 'display_field_mapping_page' )
		);

		// Logs submenu.
		add_submenu_page(
			'nine-lead-relay',
			__( 'Logs', 'nine-lead-relay' ),
			__( 'Logs', 'nine-lead-relay' ),
			'manage_options',
			'nine-lead-relay-logs',
			array( $this, 'display_logs_page' )
		);

		// Settings submenu.
		add_submenu_page(
			'nine-lead-relay',
			__( 'Settings', 'nine-lead-relay' ),
			__( 'Settings', 'nine-lead-relay' ),
			'manage_options',
			'nine-lead-relay-settings',
			array( $this, 'display_settings_page' )
		);
	}

	/**
	 * Register the stylesheets for the admin area.
	 *
	 * @since 1.0.0
	 * @param string $hook_suffix The current admin page.
	 */
	public function enqueue_styles( $hook_suffix ) {
		// Only load on our plugin pages.
		if ( strpos( $hook_suffix, 'nine-lead-relay' ) === false ) {
			return;
		}

		// Tippy.js tooltip library (bundled locally).
		wp_enqueue_style(
			'nine-lead-relay-tippy',
			NINE_LEAD_RELAY_URL . 'admin/css/vendor/tippy.css',
			array(),
			'6.3.7',
			'all'
		);

		wp_enqueue_style(
			'nine-lead-relay-admin',
			NINE_LEAD_RELAY_URL . 'admin/css/nine-lead-relay-admin.css',
			array(),
			NINE_LEAD_RELAY_VERSION,
			'all'
		);
	}

	/**
	 * Register the JavaScript for the admin area.
	 *
	 * @since 1.0.0
	 * @param string $hook_suffix The current admin page.
	 */
	public function enqueue_scripts( $hook_suffix ) {
		// Only load on our plugin pages.
		if ( strpos( $hook_suffix, 'nine-lead-relay' ) === false ) {
			return;
		}

		// Tippy.js tooltip library (bundled locally).
		wp_enqueue_script(
			'nine-lead-relay-popper',
			NINE_LEAD_RELAY_URL . 'admin/js/vendor/popper.min.js',
			array(),
			'2.11.8',
			true
		);
		wp_enqueue_script(
			'nine-lead-relay-tippy',
			NINE_LEAD_RELAY_URL . 'admin/js/vendor/tippy.min.js',
			array( 'nine-lead-relay-popper' ),
			'6.3.7',
			true
		);

		wp_enqueue_script(
			'nine-lead-relay-admin',
			NINE_LEAD_RELAY_URL . 'admin/js/nine-lead-relay-admin.js',
			array( 'jquery', 'nine-lead-relay-tippy' ),
			NINE_LEAD_RELAY_VERSION,
			true
		);

		// Localize script with AJAX URL and nonce.
		wp_localize_script(
			'nine-lead-relay-admin',
			'nineNineLeadRelayConnect',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'nine_lead_relay_nonce' ),
				// Mapping-screen type badges and hints (1.8.0).
				'typeLabels' => array(
					'TEXT'             => __( 'Text', 'nine-lead-relay' ),
					'LARGE_TEXT'       => __( 'Large Text', 'nine-lead-relay' ),
					'NUMERICAL'        => __( 'Number', 'nine-lead-relay' ),
					'MONETORY'         => __( 'Currency', 'nine-lead-relay' ),
					'PHONE'            => __( 'Phone', 'nine-lead-relay' ),
					'EMAIL'            => __( 'Email', 'nine-lead-relay' ),
					'DATE'             => __( 'Date', 'nine-lead-relay' ),
					'SINGLE_OPTIONS'   => __( 'Dropdown', 'nine-lead-relay' ),
					'RADIO'            => __( 'Radio', 'nine-lead-relay' ),
					'MULTIPLE_OPTIONS' => __( 'Multi-select', 'nine-lead-relay' ),
					'CHECKBOX'         => __( 'Checkbox', 'nine-lead-relay' ),
					'TEXTBOX_LIST'     => __( 'Text List', 'nine-lead-relay' ),
					'FILE_UPLOAD'      => __( 'File', 'nine-lead-relay' ),
					'tag'              => __( 'Tag Action', 'nine-lead-relay' ),
				),
				'i18n'       => array(
					'logsHide'         => __( 'Hide', 'nine-lead-relay' ),
					'logsView'         => __( 'View', 'nine-lead-relay' ),
					'clearLogsConfirm' => __( 'Are you sure you want to delete all submission logs? Leads that are waiting for an automatic retry will not be sent. This cannot be undone.', 'nine-lead-relay' ),
					'clearingLogs'     => __( 'Clearing...', 'nine-lead-relay' ),
					'logsCleared'      => __( 'Logs cleared.', 'nine-lead-relay' ),
					'clearLogsFailed'  => __( 'Failed to clear logs.', 'nine-lead-relay' ),
					'networkError'     => __( 'Network error.', 'nine-lead-relay' ),
					'multiToSingle'  => __( 'This form field allows several choices, but the HighLevel field holds only one. Map it to a multi-select or checkbox field.', 'nine-lead-relay' ),
					'nineNineLeadRelayFileField'   => __( 'HighLevel file fields can\'t be filled through the API, so this value will be skipped. Map file uploads to a HighLevel text field to send the file URL.', 'nine-lead-relay' ),
					'fileToNonText'  => __( 'File uploads should map to a HighLevel text field, which receives the file URL.', 'nine-lead-relay' ),
					/* translators: %s: comma-separated list of form choices */
					'unmatchedOpts'  => __( 'No matching HighLevel option for: %s. These are sent as typed and may not show in HighLevel.', 'nine-lead-relay' ),
				),
			)
		);
	}

	/**
	 * Display the Connections page.
	 * Redirects to Settings page Connection tab.
	 *
	 * @since 1.0.0
	 */
	public function display_connections_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'nine-lead-relay' ) );
		}

		// Redirect to settings page connection tab.
		$redirect_url = admin_url( 'admin.php?page=nine-lead-relay-settings&tab=connection' );

		// Preserve query parameters.
		if ( isset( $_GET['disconnected'] ) ) {
			$redirect_url = add_query_arg( 'disconnected', '1', $redirect_url );
		}

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Display the Field Mapping page.
	 *
	 * @since 1.0.0
	 */
	public function display_field_mapping_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'nine-lead-relay' ) );
		}

		// Load required classes.
		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-auth.php';
		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-api.php';
		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-field-mapper.php';

		$auth   = new Nine_Lead_Relay_Auth();
		$api    = new Nine_Lead_Relay_API();
		$mapper = new Nine_Lead_Relay_Field_Mapper();

		// Check if connected.
		$connection = $auth->get_connection();

		if ( ! $connection ) {
			?>
			<div class="wrap nine-lead-relay-wrap">
				<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
				<div class="notice notice-warning">
					<p>
						<?php
						printf(
							/* translators: %s: Connections page link */
							esc_html__( 'Please %s to GoHighLevel before mapping fields.', 'nine-lead-relay' ),
							'<a href="' . esc_url( admin_url( 'admin.php?page=nine-lead-relay-settings&tab=connection' ) ) . '">' . esc_html__( 'connect', 'nine-lead-relay' ) . '</a>'
						);
						?>
					</p>
				</div>
			</div>
			<?php
			return;
		}

		// Get Gravity Forms.
		$forms = $mapper->get_gravity_forms();

		// Get mapping counts for all forms.
		$form_mapping_counts = array();
		foreach ( $forms as $form ) {
			$form_mappings = $mapper->get_mappings( $form['id'] );
			$form_mapping_counts[ $form['id'] ] = count( $form_mappings );
		}

		// Get selected form ID.
		$selected_form_id = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0;

		// Get HighLevel fields.
		$ghl_fields = $api->get_all_fields();

		if ( is_wp_error( $ghl_fields ) ) {
			$ghl_fields = array(
				'standard' => array(),
				'custom'   => array(),
			);
		}

		// Get GF fields and mappings if form is selected.
		$gf_fields = array();
		$mappings  = array();

		if ( $selected_form_id > 0 ) {
			$gf_fields = $mapper->get_gravity_form_fields( $selected_form_id );
			$mappings  = $mapper->get_mappings( $selected_form_id );

			// Convert mappings to associative array for easy lookup.
			$mappings_by_gf_field = array();
			foreach ( $mappings as $mapping ) {
				$mappings_by_gf_field[ $mapping->gf_field_id ] = $mapping;
			}
		}
		?>
		<div class="wrap nine-lead-relay-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<div class="nine-lead-relay-container">
				<!-- Forms Overview Table -->
				<?php if ( ! empty( $forms ) ) : ?>
					<div class="nine-lead-relay-card">
						<h2><?php esc_html_e( 'Forms Mapping Status', 'nine-lead-relay' ); ?></h2>
						<table class="nine-lead-relay-table wp-list-table widefat fixed striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Form ID', 'nine-lead-relay' ); ?></th>
									<th><?php esc_html_e( 'Form Name', 'nine-lead-relay' ); ?></th>
									<th><?php esc_html_e( 'Mapped Fields', 'nine-lead-relay' ); ?></th>
									<th><?php esc_html_e( 'Status', 'nine-lead-relay' ); ?></th>
									<th><?php esc_html_e( 'Actions', 'nine-lead-relay' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $forms as $form ) : ?>
									<?php
									$mapping_count = isset( $form_mapping_counts[ $form['id'] ] ) ? $form_mapping_counts[ $form['id'] ] : 0;
									$is_configured = $mapping_count > 0;
									$is_enabled    = $mapper->is_form_enabled( $form['id'] );
									?>
									<tr>
										<td><?php echo absint( $form['id'] ); ?></td>
										<td>
											<strong><?php echo esc_html( $form['title'] ); ?></strong>
										</td>
										<td>
											<?php
											if ( $mapping_count > 0 ) {
												echo absint( $mapping_count );
												echo ' ' . esc_html( _n( 'field', 'fields', $mapping_count, 'nine-lead-relay' ) );
											} else {
												echo '<span style="color: #999;">' . esc_html__( 'No mappings', 'nine-lead-relay' ) . '</span>';
											}
											?>
										</td>
										<td>
											<?php if ( $is_configured ) : ?>
												<label class="nine-lead-relay-toggle-wrapper" title="<?php echo $is_enabled ? esc_attr__( 'Disable integration', 'nine-lead-relay' ) : esc_attr__( 'Enable integration', 'nine-lead-relay' ); ?>">
													<input type="checkbox" class="nine-lead-relay-toggle-checkbox" data-form-id="<?php echo absint( $form['id'] ); ?>" <?php checked( $is_enabled ); ?>>
													<span class="nine-lead-relay-toggle-slider"></span>
													<span class="nine-lead-relay-toggle-label"><?php echo $is_enabled ? esc_html__( 'Active', 'nine-lead-relay' ) : esc_html__( 'Paused', 'nine-lead-relay' ); ?></span>
												</label>
											<?php else : ?>
												<span class="nine-lead-relay-status pending">
													<?php esc_html_e( 'Not Configured', 'nine-lead-relay' ); ?>
												</span>
											<?php endif; ?>
										</td>
										<td>
											<div style="display: flex; gap: 8px;">
												<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'nine-lead-relay', 'form_id' => $form['id'] ) ) ); ?>" class="nine-lead-relay-icon-button" title="<?php esc_attr_e( 'Edit Mappings', 'nine-lead-relay' ); ?>">
													<span class="dashicons dashicons-edit"></span>
												</a>
												<?php if ( $is_configured ) : ?>
													<button type="button" class="nine-lead-relay-icon-button nine-lead-relay-delete-form-mappings-btn" data-form-id="<?php echo absint( $form['id'] ); ?>" title="<?php esc_attr_e( 'Delete all mappings for this form', 'nine-lead-relay' ); ?>">
														<span class="dashicons dashicons-trash"></span>
													</button>
												<?php endif; ?>
											</div>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>

				<!-- Form Selection -->
				<div class="nine-lead-relay-card">
					<h2><?php esc_html_e( 'Select Form', 'nine-lead-relay' ); ?></h2>
					<?php if ( empty( $forms ) ) : ?>
						<div class="notice notice-warning inline">
							<p><?php esc_html_e( 'No Gravity Forms found. Please create a form first.', 'nine-lead-relay' ); ?></p>
						</div>
					<?php else : ?>
						<div class="nine-lead-relay-form-selector-wrapper">
							<form method="get" action="" class="nine-lead-relay-form-selector">
								<input type="hidden" name="page" value="nine-lead-relay" />
								<div class="nine-lead-relay-form-selector-left">
									<label for="form-select"><?php esc_html_e( 'Choose a Form:', 'nine-lead-relay' ); ?></label>
									<select name="form_id" id="form-select" class="regular-text">
										<option value=""><?php esc_html_e( '-- Select a Form --', 'nine-lead-relay' ); ?></option>
										<?php foreach ( $forms as $form ) : ?>
											<option value="<?php echo esc_attr( $form['id'] ); ?>" <?php selected( $selected_form_id, $form['id'] ); ?>>
												<?php echo esc_html( $form['title'] ); ?>
											</option>
										<?php endforeach; ?>
									</select>
									<button type="submit" class="button button-secondary">
										<?php esc_html_e( 'Load Form', 'nine-lead-relay' ); ?>
									</button>
								</div>
								<?php if ( $selected_form_id > 0 ) : ?>
									<div class="nine-lead-relay-mapping-actions">
										<button type="button" class="button button-primary nine-lead-relay-icon-btn js-nine-lead-relay-smart-map" data-tippy-content="<?php echo esc_attr__( 'Smart Map', 'nine-lead-relay' ); ?>">
											<span class="dashicons dashicons-star-filled"></span>
										</button>
										<button type="button" class="button button-secondary nine-lead-relay-icon-btn js-nine-lead-relay-save-mappings" data-tippy-content="<?php echo esc_attr__( 'Save', 'nine-lead-relay' ); ?>">
											<span class="dashicons dashicons-saved"></span>
										</button>
										<button type="button" class="button button-secondary nine-lead-relay-icon-btn js-nine-lead-relay-export-mappings" data-form-id="<?php echo absint( $selected_form_id ); ?>" data-tippy-content="<?php echo esc_attr__( 'Export mappings (JSON)', 'nine-lead-relay' ); ?>">
											<span class="dashicons dashicons-download"></span>
										</button>
										<button type="button" class="button button-secondary nine-lead-relay-icon-btn js-nine-lead-relay-import-mappings" data-form-id="<?php echo absint( $selected_form_id ); ?>" data-tippy-content="<?php echo esc_attr__( 'Import mappings (JSON)', 'nine-lead-relay' ); ?>">
											<span class="dashicons dashicons-upload"></span>
										</button>
										<button type="button" class="button button-secondary nine-lead-relay-icon-btn nine-lead-relay-close-mapping" data-tippy-content="<?php echo esc_attr__( 'Close', 'nine-lead-relay' ); ?>">
											<span class="dashicons dashicons-no-alt"></span>
										</button>
										<input type="file" class="js-nine-lead-relay-import-file" accept="application/json,.json" style="display:none;" />
									</div>
								<?php endif; ?>
							</form>
						</div>
					<?php endif; ?>
				</div>

				<!-- Field Mapping Table -->
				<?php if ( $selected_form_id > 0 && ! empty( $gf_fields ) ) : ?>
					<div class="nine-lead-relay-card">
						<h2>
							<?php
							printf(
								/* translators: %s: Form name */
								esc_html__( 'Field Mappings for "%s"', 'nine-lead-relay' ),
								esc_html( $forms[ array_search( $selected_form_id, array_column( $forms, 'id' ), true ) ]['title'] )
							);
							?>
						</h2>
						<p class="description">
							<?php esc_html_e( 'Map Gravity Forms fields to GoHighLevel fields. Changes are saved automatically.', 'nine-lead-relay' ); ?>
						</p>

						<table class="wp-list-table widefat fixed striped nine-lead-relay-mapping-table" id="nine-lead-relay-mapping-table">
							<thead>
								<tr>
									<th scope="col" style="width: 40%;"><?php esc_html_e( 'Gravity Forms Field', 'nine-lead-relay' ); ?></th>
									<th scope="col" style="width: 40%;"><?php esc_html_e( 'GoHighLevel Field', 'nine-lead-relay' ); ?></th>
									<th scope="col" style="width: 20%;"><?php esc_html_e( 'Actions', 'nine-lead-relay' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $gf_fields as $gf_field ) : ?>
									<?php
									$current_mapping      = isset( $mappings_by_gf_field[ $gf_field['id'] ] ) ? $mappings_by_gf_field[ $gf_field['id'] ] : null;
									$current_ghl_field    = $current_mapping ? $current_mapping->ghl_field_key : '';
									$suggested_ghl_field  = $mapper->suggest_field_match( $gf_field['label'], $gf_field['type'], $ghl_fields );
									?>
									<tr
										data-gf-field-id="<?php echo esc_attr( $gf_field['id'] ); ?>"
										data-mapping-id="<?php echo $current_mapping ? esc_attr( $current_mapping->id ) : ''; ?>"
										data-gf-type="<?php echo esc_attr( isset( $gf_field['input_type'] ) ? $gf_field['input_type'] : $gf_field['type'] ); ?>"
										data-gf-choices="<?php echo esc_attr( wp_json_encode( isset( $gf_field['choices'] ) ? $gf_field['choices'] : array() ) ); ?>"
									>
										<td>
											<strong><?php echo esc_html( $gf_field['label'] ); ?></strong><br>
											<span class="description"><?php
											/* translators: 1: Gravity Forms field type, 2: field ID. */
											printf( esc_html__( 'Type: %1$s | ID: %2$s', 'nine-lead-relay' ), esc_html( $gf_field['type'] ), esc_html( $gf_field['id'] ) );
											?></span>
										</td>
										<td>
											<select class="nine-lead-relay-field-select regular-text" data-gf-field-id="<?php echo esc_attr( $gf_field['id'] ); ?>">
												<option value=""><?php esc_html_e( '-- Do Not Map --', 'nine-lead-relay' ); ?></option>

												<optgroup label="<?php esc_attr_e( 'Tag Actions', 'nine-lead-relay' ); ?>">
													<option
														value="ghl_apply_tag"
														data-type="tag"
														<?php selected( $current_ghl_field, 'ghl_apply_tag' ); ?>
													>
														<?php esc_html_e( 'Apply Tag(s)…', 'nine-lead-relay' ); ?>
													</option>
												</optgroup>

												<optgroup label="<?php esc_attr_e( 'Standard Fields', 'nine-lead-relay' ); ?>">
													<?php foreach ( $ghl_fields['standard'] as $ghl_field ) : ?>
														<option
															value="<?php echo esc_attr( $ghl_field['key'] ); ?>"
															data-type="<?php echo esc_attr( $ghl_field['type'] ); ?>"
															<?php selected( $current_ghl_field, $ghl_field['key'] ); ?>
															<?php echo ( ! $current_ghl_field && $suggested_ghl_field === $ghl_field['key'] ) ? 'data-suggested="true"' : ''; ?>
														>
															<?php echo esc_html( $ghl_field['name'] ); ?>
															<?php echo ( ! $current_ghl_field && $suggested_ghl_field === $ghl_field['key'] ) ? ' ★' : ''; ?>
														</option>
													<?php endforeach; ?>
												</optgroup>

												<?php if ( ! empty( $ghl_fields['custom'] ) ) : ?>
													<optgroup label="<?php esc_attr_e( 'Custom Fields', 'nine-lead-relay' ); ?>">
														<?php foreach ( $ghl_fields['custom'] as $ghl_field ) : ?>
															<option
																value="<?php echo esc_attr( $ghl_field['key'] ); ?>"
																data-type="<?php echo esc_attr( $ghl_field['type'] ); ?>"
																<?php if ( isset( $ghl_field['options'] ) && is_array( $ghl_field['options'] ) && ! empty( $ghl_field['options'] ) ) : ?>
																	data-options="<?php echo esc_attr( wp_json_encode( array_values( $ghl_field['options'] ) ) ); ?>"
																<?php endif; ?>
																<?php selected( $current_ghl_field, $ghl_field['key'] ); ?>
																<?php echo ( ! $current_ghl_field && $suggested_ghl_field === $ghl_field['key'] ) ? 'data-suggested="true"' : ''; ?>
															>
																<?php echo esc_html( $ghl_field['name'] ); ?>
																<?php echo ( ! $current_ghl_field && $suggested_ghl_field === $ghl_field['key'] ) ? ' ★' : ''; ?>
															</option>
														<?php endforeach; ?>
													</optgroup>
												<?php endif; ?>
											</select>

											<div class="nine-lead-relay-mapping-type-info" aria-live="polite"></div>

											<?php
											$mapping_tag_names = array();

											if ( $current_mapping && ! empty( $current_mapping->tag_names ) ) {
												$decoded_tag_names = json_decode( $current_mapping->tag_names, true );

												if ( is_array( $decoded_tag_names ) ) {
													$mapping_tag_names = array_values( array_filter( $decoded_tag_names, 'is_string' ) );
												}
											}
											?>
											<div class="nine-lead-relay-mapping-tag-picker<?php echo 'ghl_apply_tag' === $current_ghl_field ? '' : ' nine-lead-relay-hidden'; ?>">
												<div class="nine-lead-relay-tags-multiselect nine-lead-relay-mapping-tags-multiselect">
													<div class="nine-lead-relay-tags-chips js-mapping-tag-chips">
														<?php foreach ( $mapping_tag_names as $mapping_tag_name ) : ?>
															<span class="nine-lead-relay-tag-chip" data-name="<?php echo esc_attr( $mapping_tag_name ); ?>"><?php echo esc_html( $mapping_tag_name ); ?><button type="button" class="nine-lead-relay-tag-chip-remove" aria-label="<?php esc_attr_e( 'Remove tag', 'nine-lead-relay' ); ?>">&times;</button></span>
														<?php endforeach; ?>
													</div>
													<label class="screen-reader-text"><?php esc_html_e( 'Tags to apply', 'nine-lead-relay' ); ?></label>
													<input type="text" class="regular-text js-mapping-tag-input" placeholder="<?php echo esc_attr__( 'Search or add tags…', 'nine-lead-relay' ); ?>" autocomplete="off" />
													<div class="nine-lead-relay-tags-dropdown nine-lead-relay-hidden js-mapping-tag-dropdown"></div>
												</div>
												<p class="description"><?php esc_html_e( 'Applied when this field has a value (e.g. the box is checked).', 'nine-lead-relay' ); ?></p>
											</div>
										</td>
										<td>
											<span class="nine-lead-relay-mapping-status">
												<?php if ( $current_mapping ) : ?>
													<span class="dashicons dashicons-yes-alt" style="color: #46b450;"></span>
													<?php esc_html_e( 'Mapped', 'nine-lead-relay' ); ?>
												<?php else : ?>
													<span class="dashicons dashicons-minus" style="color: #dba617;"></span>
													<?php esc_html_e( 'Not Mapped', 'nine-lead-relay' ); ?>
												<?php endif; ?>
											</span>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>

						<div class="nine-lead-relay-mapping-footer">
							<div class="nine-lead-relay-mapping-actions">
								<button type="button" class="button button-primary nine-lead-relay-icon-btn js-nine-lead-relay-smart-map" data-tippy-content="<?php echo esc_attr__( 'Smart Map', 'nine-lead-relay' ); ?>">
									<span class="dashicons dashicons-star-filled"></span>
								</button>
								<button type="button" class="button button-secondary nine-lead-relay-icon-btn js-nine-lead-relay-save-mappings" data-tippy-content="<?php echo esc_attr__( 'Save', 'nine-lead-relay' ); ?>">
									<span class="dashicons dashicons-saved"></span>
								</button>
								<button type="button" class="button button-secondary nine-lead-relay-icon-btn nine-lead-relay-close-mapping" data-tippy-content="<?php echo esc_attr__( 'Close', 'nine-lead-relay' ); ?>">
									<span class="dashicons dashicons-no-alt"></span>
								</button>
								<button type="button" class="button button-secondary button-danger nine-lead-relay-icon-btn" id="nine-lead-relay-clear-mappings" data-tippy-content="<?php echo esc_attr__( 'Clear All', 'nine-lead-relay' ); ?>">
									<span class="dashicons dashicons-trash"></span>
								</button>
							</div>
						</div>

						<input type="hidden" id="current-form-id" value="<?php echo esc_attr( $selected_form_id ); ?>" />
					</div>
				<?php elseif ( $selected_form_id > 0 && empty( $gf_fields ) ) : ?>
					<div class="notice notice-warning">
						<p><?php esc_html_e( 'This form has no mappable fields.', 'nine-lead-relay' ); ?></p>
					</div>
				<?php endif; ?>

				<!-- Opportunity Settings -->
				<?php if ( $selected_form_id > 0 ) : ?>
					<div class="nine-lead-relay-card" id="nine-lead-relay-opportunity-settings-card">
						<h2><?php esc_html_e( 'Opportunity Settings', 'nine-lead-relay' ); ?></h2>
						<p class="description">
							<?php esc_html_e( 'Optionally create an opportunity in GoHighLevel when this form is submitted.', 'nine-lead-relay' ); ?>
						</p>

						<div class="nine-lead-relay-opportunity-toggle-row">
							<label class="nine-lead-relay-toggle-wrapper">
								<input type="checkbox" class="nine-lead-relay-toggle-checkbox" id="nine-lead-relay-create-opportunity-toggle" data-form-id="<?php echo absint( $selected_form_id ); ?>">
								<span class="nine-lead-relay-toggle-slider"></span>
								<span class="nine-lead-relay-toggle-label" id="nine-lead-relay-opportunity-toggle-label"><?php esc_html_e( 'Disabled', 'nine-lead-relay' ); ?></span>
							</label>
						</div>

						<div id="nine-lead-relay-opportunity-fields" class="nine-lead-relay-hidden">
							<div class="nine-lead-relay-opportunity-field-row">
								<label for="nine-lead-relay-pipeline-select"><?php esc_html_e( 'Pipeline', 'nine-lead-relay' ); ?></label>
								<select id="nine-lead-relay-pipeline-select" class="nine-lead-relay-field-select regular-text">
									<option value=""><?php esc_html_e( '-- Select Pipeline --', 'nine-lead-relay' ); ?></option>
								</select>
								<span class="nine-lead-relay-spinner nine-lead-relay-hidden" id="nine-lead-relay-pipeline-spinner"></span>
							</div>

							<div class="nine-lead-relay-opportunity-field-row">
								<label for="nine-lead-relay-stage-select"><?php esc_html_e( 'Stage', 'nine-lead-relay' ); ?></label>
								<select id="nine-lead-relay-stage-select" class="nine-lead-relay-field-select regular-text" disabled>
									<option value=""><?php esc_html_e( '-- Select Stage --', 'nine-lead-relay' ); ?></option>
								</select>
							</div>

							<div class="nine-lead-relay-opportunity-field-row">
								<button type="button" class="button button-primary" id="nine-lead-relay-save-opportunity-settings">
									<span class="dashicons dashicons-saved"></span>
									<?php esc_html_e( 'Save', 'nine-lead-relay' ); ?>
								</button>
							</div>
						</div>
					</div>

					<!-- Tags Settings -->
					<div class="nine-lead-relay-card" id="nine-lead-relay-tags-settings-card">
						<h2><?php esc_html_e( 'Tags', 'nine-lead-relay' ); ?></h2>
						<p class="description">
							<?php esc_html_e( 'Apply these tags to every contact created or updated by this form. New tag names are created in GoHighLevel automatically.', 'nine-lead-relay' ); ?>
						</p>

						<div class="nine-lead-relay-tags-field-row">
							<div class="nine-lead-relay-tags-multiselect" id="nine-lead-relay-tags-multiselect">
								<div class="nine-lead-relay-tags-chips" id="nine-lead-relay-tags-chips"></div>
								<label for="nine-lead-relay-tags-input" class="screen-reader-text"><?php esc_html_e( 'Tags', 'nine-lead-relay' ); ?></label>
								<input type="text" id="nine-lead-relay-tags-input" class="regular-text" placeholder="<?php echo esc_attr__( 'Search or add tags…', 'nine-lead-relay' ); ?>" autocomplete="off" />
								<div class="nine-lead-relay-tags-dropdown nine-lead-relay-hidden" id="nine-lead-relay-tags-dropdown"></div>
							</div>
							<span class="nine-lead-relay-spinner nine-lead-relay-hidden" id="nine-lead-relay-tags-spinner"></span>
						</div>

						<div class="notice notice-warning inline nine-lead-relay-hidden nine-lead-relay-tags-load-error" id="nine-lead-relay-tags-load-error">
							<p></p>
						</div>

						<div class="nine-lead-relay-tags-field-row">
							<button type="button" class="button button-primary" id="nine-lead-relay-save-tags-settings">
								<span class="dashicons dashicons-saved"></span>
								<?php esc_html_e( 'Save', 'nine-lead-relay' ); ?>
							</button>
						</div>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Display the Logs page.
	 *
	 * @since 1.0.0
	 */
	public function display_logs_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'nine-lead-relay' ) );
		}

		global $wpdb;

		// Get filter parameters.
		$status_filter = isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : '';
		$form_filter   = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0;

		// Filters are applied inside fixed SQL: an empty status or a form ID of 0 matches every row.

		// Pagination. The list is capped per page and paged through, so the full
		// retained history (up to the 90-day cleanup window) stays reachable
		// instead of only the most recent rows.
		$per_page = (int) apply_filters( 'nine_lead_relay_logs_per_page', 25 );
		$per_page = max( 1, $per_page );
		$paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;

		$total_logs  = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE ( %s = '' OR status = %s ) AND ( %d = 0 OR form_id = %d )",
				NINE_LEAD_RELAY_TABLE_LOGS,
				$status_filter,
				$status_filter,
				$form_filter,
				$form_filter
			)
		);
		$total_pages = max( 1, (int) ceil( $total_logs / $per_page ) );

		// Clamp an out-of-range page (e.g. after filtering narrows the results).
		if ( $paged > $total_pages ) {
			$paged = $total_pages;
		}

		$offset = ( $paged - 1 ) * $per_page;

		// Get logs for the current page.
		$logs = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE ( %s = '' OR status = %s ) AND ( %d = 0 OR form_id = %d ) ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
				NINE_LEAD_RELAY_TABLE_LOGS,
				$status_filter,
				$status_filter,
				$form_filter,
				$form_filter,
				$per_page,
				$offset
			)
		);

		// Get all forms for filter dropdown.
		$forms = array();
		if ( class_exists( 'GFForms' ) ) {
			$forms = GFAPI::get_forms();
		}

		?>
		<div class="wrap nine-lead-relay-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<div class="nine-lead-relay-container">
				<!-- Filters -->
				<div class="nine-lead-relay-card nine-lead-relay-logs-filters-card">
					<form method="get" action="" class="nine-lead-relay-logs-filter-form">
						<input type="hidden" name="page" value="nine-lead-relay-logs" />
						<div class="nine-lead-relay-logs-filters">
							<div class="nine-lead-relay-filter-group">
								<label for="status-filter" class="nine-lead-relay-filter-label">
									<?php esc_html_e( 'Status', 'nine-lead-relay' ); ?>
								</label>
								<select name="status" id="status-filter" class="nine-lead-relay-filter-select">
									<option value=""><?php esc_html_e( 'All Statuses', 'nine-lead-relay' ); ?></option>
									<option value="success" <?php selected( $status_filter, 'success' ); ?>><?php esc_html_e( 'Success', 'nine-lead-relay' ); ?></option>
									<option value="failed" <?php selected( $status_filter, 'failed' ); ?>><?php esc_html_e( 'Failed', 'nine-lead-relay' ); ?></option>
								</select>
							</div>
							<div class="nine-lead-relay-filter-group">
								<label for="form-filter" class="nine-lead-relay-filter-label">
									<?php esc_html_e( 'Form', 'nine-lead-relay' ); ?>
								</label>
								<select name="form_id" id="form-filter" class="nine-lead-relay-filter-select">
									<option value="0"><?php esc_html_e( 'All Forms', 'nine-lead-relay' ); ?></option>
									<?php foreach ( $forms as $form ) : ?>
										<option value="<?php echo absint( $form['id'] ); ?>" <?php selected( $form_filter, $form['id'] ); ?>>
											<?php echo esc_html( $form['title'] ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="nine-lead-relay-filter-actions">
								<button type="submit" class="button button-primary nine-lead-relay-filter-btn">
									<span class="dashicons dashicons-filter"></span>
									<?php esc_html_e( 'Filter', 'nine-lead-relay' ); ?>
								</button>
								<?php if ( ! empty( $status_filter ) || $form_filter > 0 ) : ?>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=nine-lead-relay-logs' ) ); ?>" class="button button-secondary nine-lead-relay-filter-btn">
										<span class="dashicons dashicons-dismiss"></span>
										<?php esc_html_e( 'Clear', 'nine-lead-relay' ); ?>
									</a>
								<?php endif; ?>
							</div>
						</div>
					</form>
				</div>

				<!-- Logs Table -->
				<div class="nine-lead-relay-card">
					<?php if ( empty( $logs ) ) : ?>
						<p><?php esc_html_e( 'No submission logs found.', 'nine-lead-relay' ); ?></p>
					<?php else : ?>
						<?php
						$range_start = $offset + 1;
						$range_end   = $offset + count( $logs );

						// Build the pagination block once and reuse it top and bottom.
						$page_links = ( $total_pages > 1 )
							? paginate_links(
								array(
									'base'      => add_query_arg( 'paged', '%#%' ),
									'format'    => '',
									'prev_text' => '&lsaquo;',
									'next_text' => '&rsaquo;',
									'total'     => $total_pages,
									'current'   => $paged,
								)
							)
							: '';

						ob_start();
						?>
						<div class="tablenav-pages">
							<span class="displaying-num">
								<?php
								printf(
									/* translators: 1: first row number, 2: last row number, 3: total rows */
									esc_html__( 'Showing %1$d–%2$d of %3$d', 'nine-lead-relay' ),
									absint( $range_start ),
									absint( $range_end ),
									absint( $total_logs )
								);
								?>
							</span>
							<?php if ( $page_links ) : ?>
								<span class="pagination-links"><?php echo $page_links; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- paginate_links() returns safe markup. ?></span>
							<?php endif; ?>
						</div>
						<?php
						$pagination_html = ob_get_clean();
						?>
						<div class="nine-lead-relay-logs-tablenav tablenav top">
							<?php echo $pagination_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from escaped parts + paginate_links(). ?>
						</div>
						<table class="wp-list-table widefat fixed striped nine-lead-relay-logs-table">
							<thead>
								<tr>
									<th style="width: 10%;"><?php esc_html_e( 'Date', 'nine-lead-relay' ); ?></th>
									<th style="width: 12%;"><?php esc_html_e( 'Source', 'nine-lead-relay' ); ?></th>
									<th style="width: 16%;"><?php esc_html_e( 'Email', 'nine-lead-relay' ); ?></th>
									<th style="width: 6%;"><?php esc_html_e( 'Entry ID', 'nine-lead-relay' ); ?></th>
									<th style="width: 13%;"><?php esc_html_e( 'HighLevel Contact ID', 'nine-lead-relay' ); ?></th>
									<th style="width: 9%;"><?php esc_html_e( 'Status', 'nine-lead-relay' ); ?></th>
									<th style="width: 22%;"><?php esc_html_e( 'Error Message', 'nine-lead-relay' ); ?></th>
									<th style="width: 12%;"><?php esc_html_e( 'Actions', 'nine-lead-relay' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $logs as $log ) : ?>
									<?php
									$no_form   = ( 0 === (int) $log->form_id );
									$sending   = 'failed' === $log->status && ! empty( $log->locked_until ) && $log->locked_until > gmdate( 'Y-m-d H:i:s' );
									$form_name = __( 'Unknown Form', 'nine-lead-relay' );
									if ( ! $no_form && class_exists( 'GFForms' ) ) {
										$form = GFAPI::get_form( $log->form_id );
										if ( $form ) {
											$form_name = $form['title'];
										}
									}
									?>
									<tr>
										<td data-colname="<?php esc_attr_e( 'Date', 'nine-lead-relay' ); ?>"><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $log->created_at ) ) ); ?></td>
										<td data-colname="<?php esc_attr_e( 'Source', 'nine-lead-relay' ); ?>"><?php echo esc_html( $form_name ); ?></td>
										<td data-colname="<?php esc_attr_e( 'Email', 'nine-lead-relay' ); ?>">
											<?php
											// Pull the submitter email from the stored request payload.
											$log_email = '';
											if ( ! empty( $log->request_data ) ) {
												$decoded_request = json_decode( $log->request_data, true );
												if ( is_array( $decoded_request ) && ! empty( $decoded_request['email'] ) ) {
													$log_email = (string) $decoded_request['email'];
												}
											}
											?>
											<?php if ( '' !== $log_email ) : ?>
												<a href="<?php echo esc_url( 'mailto:' . $log_email ); ?>"><?php echo esc_html( $log_email ); ?></a>
											<?php else : ?>
												<span style="color: #999;">—</span>
											<?php endif; ?>
										</td>
										<td data-colname="<?php esc_attr_e( 'Entry ID', 'nine-lead-relay' ); ?>">
											<?php if ( $no_form ) : ?>
												<span style="color: #999;">—</span>
											<?php elseif ( class_exists( 'GFForms' ) ) : ?>
												<a href="<?php echo esc_url( admin_url( 'admin.php?page=gf_entries&view=entry&id=' . $log->form_id . '&lid=' . $log->entry_id ) ); ?>" target="_blank">
													#<?php echo absint( $log->entry_id ); ?>
												</a>
											<?php else : ?>
												#<?php echo absint( $log->entry_id ); ?>
											<?php endif; ?>
										</td>
										<td data-colname="<?php esc_attr_e( 'HighLevel Contact ID', 'nine-lead-relay' ); ?>">
											<?php if ( ! empty( $log->ghl_contact_id ) ) : ?>
												<code><?php echo esc_html( $log->ghl_contact_id ); ?></code>
											<?php else : ?>
												<span style="color: #999;">—</span>
											<?php endif; ?>
										</td>
										<td data-colname="<?php esc_attr_e( 'Status', 'nine-lead-relay' ); ?>">
											<?php if ( 'success' === $log->status ) : ?>
												<span style="color: #46b450; font-weight: 600;">
													<span class="dashicons dashicons-yes-alt" style="vertical-align: middle;"></span>
													<?php esc_html_e( 'Success', 'nine-lead-relay' ); ?>
												</span>
											<?php elseif ( 'pending' === $log->status || $sending ) : ?>
												<span style="color: #dba617; font-weight: 600;">
													<span class="dashicons dashicons-clock" style="vertical-align: middle;"></span>
													<?php esc_html_e( 'Pending', 'nine-lead-relay' ); ?>
												</span>
											<?php else : ?>
												<span style="color: #dc3232; font-weight: 600;">
													<span class="dashicons dashicons-dismiss" style="vertical-align: middle;"></span>
													<?php esc_html_e( 'Failed', 'nine-lead-relay' ); ?>
												</span>
											<?php endif; ?>
										</td>
										<td data-colname="<?php esc_attr_e( 'Error Message', 'nine-lead-relay' ); ?>">
											<?php
											// Field formatting warnings (unmatched options, skipped file fields…).
											$log_warnings = array();
											if ( ! empty( $log->response_data ) ) {
												$decoded_response = json_decode( $log->response_data, true );
												if ( is_array( $decoded_response ) && ! empty( $decoded_response['field_warnings'] ) && is_array( $decoded_response['field_warnings'] ) ) {
													$log_warnings = array_filter( $decoded_response['field_warnings'], 'is_string' );
												}
											}
											?>
											<?php if ( $sending ) : ?>
												<span class="description"><?php esc_html_e( 'Being sent now.', 'nine-lead-relay' ); ?></span>
											<?php elseif ( ! empty( $log->error_message ) ) : ?>
												<span style="color: #dc3232;"><?php echo esc_html( $log->error_message ); ?></span>
												<?php if ( 'failed' === $log->status && ! empty( $log->next_retry_at ) && (int) $log->retry_count < Nine_Lead_Relay_Retry::MAX_RETRIES ) : ?>
													<br /><span class="description">
														<?php
														$next_retry = max( time(), (int) strtotime( $log->next_retry_at . ' UTC' ) );
														printf(
															/* translators: 1: number of this retry, 2: most retries, 3: time of day. */
															esc_html__( 'Automatic retry %1$d of %2$d: %3$s', 'nine-lead-relay' ),
															absint( $log->retry_count ) + 1,
															absint( Nine_Lead_Relay_Retry::MAX_RETRIES ),
															esc_html( wp_date( get_option( 'time_format' ), $next_retry ) )
														);
														?>
													</span>
												<?php endif; ?>
											<?php elseif ( empty( $log_warnings ) ) : ?>
												<span style="color: #999;">—</span>
											<?php endif; ?>
											<?php foreach ( $log_warnings as $log_warning ) : ?>
												<span class="nine-lead-relay-log-field-warning"><span class="dashicons dashicons-warning"></span><?php echo esc_html( $log_warning ); ?></span>
											<?php endforeach; ?>
										</td>
										<td data-colname="<?php esc_attr_e( 'Actions', 'nine-lead-relay' ); ?>">
											<?php
											$has_details = ! empty( $log->request_data ) || ! empty( $log->response_data );
											$can_retry   = ( 'failed' === $log->status && ! $no_form && ! empty( $log->entry_id ) );
											?>
											<?php if ( $has_details ) : ?>
												<button type="button" class="button button-small nine-lead-relay-log-details-toggle" data-log-id="<?php echo absint( $log->id ); ?>">
													<span class="dashicons dashicons-visibility"></span>
													<span class="nine-lead-relay-log-details-label"><?php esc_html_e( 'View', 'nine-lead-relay' ); ?></span>
												</button>
											<?php endif; ?>
											<?php if ( $can_retry ) : ?>
												<button type="button" class="button button-small nine-lead-relay-log-retry" data-log-id="<?php echo absint( $log->id ); ?>">
													<span class="dashicons dashicons-update"></span>
													<?php esc_html_e( 'Retry', 'nine-lead-relay' ); ?>
												</button>
											<?php endif; ?>
											<?php if ( ! $has_details && ! $can_retry ) : ?>
												<span style="color: #999;">—</span>
											<?php endif; ?>
										</td>
									</tr>
									<?php if ( ! empty( $log->request_data ) || ! empty( $log->response_data ) ) : ?>
										<?php
										$pretty_request  = '';
										$pretty_response = '';
										if ( ! empty( $log->request_data ) ) {
											$decoded = json_decode( $log->request_data, true );
											$pretty_request = ( null !== $decoded )
												? wp_json_encode( $decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
												: $log->request_data;
										}
										if ( ! empty( $log->response_data ) ) {
											$decoded = json_decode( $log->response_data, true );
											$pretty_response = ( null !== $decoded )
												? wp_json_encode( $decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
												: $log->response_data;
										}
										?>
										<tr class="nine-lead-relay-log-details-row" id="nine-lead-relay-log-details-<?php echo absint( $log->id ); ?>" style="display: none;">
											<td colspan="8" style="background: #f6f7f7; padding: 16px;">
												<?php if ( ! empty( $pretty_request ) ) : ?>
													<div style="margin-bottom: 12px;">
														<strong style="display: block; margin-bottom: 4px; font-size: 12px; text-transform: uppercase; color: #50575e;">
															<?php esc_html_e( 'Request Data', 'nine-lead-relay' ); ?>
														</strong>
														<pre style="background: #fff; border: 1px solid #dcdcde; padding: 10px; margin: 0; max-height: 300px; overflow: auto; font-size: 12px; white-space: pre-wrap; word-break: break-word;"><?php echo esc_html( $pretty_request ); ?></pre>
													</div>
												<?php endif; ?>
												<?php if ( ! empty( $pretty_response ) ) : ?>
													<div>
														<strong style="display: block; margin-bottom: 4px; font-size: 12px; text-transform: uppercase; color: #50575e;">
															<?php esc_html_e( 'Response Data', 'nine-lead-relay' ); ?>
														</strong>
														<pre style="background: #fff; border: 1px solid #dcdcde; padding: 10px; margin: 0; max-height: 300px; overflow: auto; font-size: 12px; white-space: pre-wrap; word-break: break-word;"><?php echo esc_html( $pretty_response ); ?></pre>
													</div>
												<?php endif; ?>
											</td>
										</tr>
									<?php endif; ?>
								<?php endforeach; ?>
							</tbody>
						</table>
						<div class="nine-lead-relay-logs-tablenav tablenav bottom">
							<?php echo $pagination_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from escaped parts + paginate_links(). ?>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Display the Settings page.
	 *
	 * @since 1.0.0
	 */
	public function display_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'nine-lead-relay' ) );
		}

		// Get current tab.
		$active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'connection';

		// Load auth class.
		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-auth.php';
		$auth = new Nine_Lead_Relay_Auth();

		// Get current connection.
		$connection = $auth->get_connection();

		// Handle success/error messages.
		$success_message = '';
		$error_message   = '';

		if ( isset( $_GET['disconnected'] ) ) {
			$success_message = __( 'Successfully disconnected from GoHighLevel.', 'nine-lead-relay' );
		}
		?>
		<div class="wrap nine-lead-relay-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php if ( $success_message ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php echo esc_html( $success_message ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( $error_message ) : ?>
				<div class="notice notice-error is-dismissible">
					<p><?php echo esc_html( $error_message ); ?></p>
				</div>
			<?php endif; ?>

			<!-- Tabs -->
			<h2 class="nav-tab-wrapper">
				<a href="?page=nine-lead-relay-settings&tab=connection" class="nav-tab <?php echo 'connection' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Connection', 'nine-lead-relay' ); ?>
				</a>
				<a href="?page=nine-lead-relay-settings&tab=general" class="nav-tab <?php echo 'general' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'General', 'nine-lead-relay' ); ?>
				</a>
			</h2>

			<div class="nine-lead-relay-container">
				<?php if ( 'connection' === $active_tab ) : ?>
					<!-- Connection Tab -->
					<?php if ( $connection ) : ?>
						<!-- Connected State -->
						<div class="nine-lead-relay-card">
							<h2><?php esc_html_e( 'Connection Status', 'nine-lead-relay' ); ?></h2>
							<p>
								<span class="nine-lead-relay-status connected"><?php esc_html_e( 'Connected', 'nine-lead-relay' ); ?></span>
							</p>
							<table class="form-table">
								<tr>
									<th scope="row"><?php esc_html_e( 'Location Name', 'nine-lead-relay' ); ?></th>
									<td><strong><?php echo esc_html( $connection->location_name ); ?></strong></td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Location ID', 'nine-lead-relay' ); ?></th>
									<td><code><?php echo esc_html( $connection->location_id ); ?></code></td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Authentication Type', 'nine-lead-relay' ); ?></th>
									<td><?php esc_html_e( 'Private Integration Token', 'nine-lead-relay' ); ?></td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Connected Since', 'nine-lead-relay' ); ?></th>
									<td><?php echo esc_html( gmdate( 'F j, Y g:i a', strtotime( $connection->created_at ) ) ); ?></td>
								</tr>
							</table>
							<p>
								<button type="button" class="button button-secondary" id="nine-lead-relay-test-connection">
									<?php esc_html_e( 'Test Connection', 'nine-lead-relay' ); ?>
								</button>
								<button type="button" class="button button-secondary" id="nine-lead-relay-refresh-fields">
									<?php esc_html_e( 'Refresh Fields Cache', 'nine-lead-relay' ); ?>
								</button>
								<button type="button" class="button button-danger" id="nine-lead-relay-disconnect">
									<?php esc_html_e( 'Disconnect', 'nine-lead-relay' ); ?>
								</button>
							</p>
							<div id="nine-lead-relay-fields-info" style="margin-top: 20px; display: none;">
								<h3><?php esc_html_e( 'Available Fields', 'nine-lead-relay' ); ?></h3>
								<div id="nine-lead-relay-fields-list"></div>
							</div>
						</div>
					<?php else : ?>
						<!-- Not Connected State -->
						<div class="nine-lead-relay-card">
							<h2><?php esc_html_e( 'Connect to GoHighLevel', 'nine-lead-relay' ); ?></h2>
							
							<!-- Private Token Method -->
							<div>
								<h3><?php esc_html_e( 'Private Integration Token', 'nine-lead-relay' ); ?></h3>
								<p><?php esc_html_e( 'In HighLevel, go to Settings > Private Integrations, create an integration with the scopes below, then paste its token and your Location ID here.', 'nine-lead-relay' ); ?></p>

								<div class="notice notice-info inline nine-lead-relay-scopes-notice">
									<p>
										<strong><?php esc_html_e( 'Required scopes', 'nine-lead-relay' ); ?></strong><br />
										<?php esc_html_e( 'When creating the Private Integration in GoHighLevel, enable these scopes or the connection will fail with “The token is not authorized for this scope.”', 'nine-lead-relay' ); ?>
									</p>
									<ul class="nine-lead-relay-scopes-list">
										<li><?php esc_html_e( 'View Contacts', 'nine-lead-relay' ); ?> <span class="description"><?php esc_html_e( '(find existing contacts)', 'nine-lead-relay' ); ?></span></li>
										<li><?php esc_html_e( 'Edit Contacts', 'nine-lead-relay' ); ?> <span class="description"><?php esc_html_e( '(create &amp; update contacts)', 'nine-lead-relay' ); ?></span></li>
										<li><?php esc_html_e( 'View Custom Fields', 'nine-lead-relay' ); ?> <span class="description"><?php esc_html_e( '(field mapping)', 'nine-lead-relay' ); ?></span></li>
										<li><?php esc_html_e( 'View Tags', 'nine-lead-relay' ); ?> <span class="description"><?php esc_html_e( '(per-form tag picker)', 'nine-lead-relay' ); ?></span></li>
										<li><?php esc_html_e( 'View Opportunities', 'nine-lead-relay' ); ?> <span class="description"><?php esc_html_e( '(pipelines &amp; stages)', 'nine-lead-relay' ); ?></span></li>
										<li><?php esc_html_e( 'Edit Opportunities', 'nine-lead-relay' ); ?> <span class="description"><?php esc_html_e( '(create opportunities on submit)', 'nine-lead-relay' ); ?></span></li>
										<li><?php esc_html_e( 'View Locations', 'nine-lead-relay' ); ?> <span class="description"><?php esc_html_e( '(optional — only shows the location name)', 'nine-lead-relay' ); ?></span></li>
									</ul>
								</div>

								<form id="nine-lead-relay-token-form">
									<?php wp_nonce_field( 'nine_lead_relay_save_token', 'nine_lead_relay_token_nonce' ); ?>
									<table class="form-table">
										<tr>
											<th scope="row">
												<label for="ghl_location_id"><?php esc_html_e( 'Location ID', 'nine-lead-relay' ); ?></label>
											</th>
											<td>
												<input type="text" id="ghl_location_id" name="location_id" class="regular-text" required />
											</td>
										</tr>
										<tr>
											<th scope="row">
												<label for="nine_lead_relay_private_token"><?php esc_html_e( 'Private Token', 'nine-lead-relay' ); ?></label>
											</th>
											<td>
												<input type="text" id="nine_lead_relay_private_token" name="private_token" class="regular-text" required />
												<p class="description">
													<?php esc_html_e( 'Enter your GoHighLevel private integration token.', 'nine-lead-relay' ); ?>
												</p>
											</td>
										</tr>
									</table>
									<p>
										<button type="submit" class="button button-primary">
											<?php esc_html_e( 'Connect with Token', 'nine-lead-relay' ); ?>
										</button>
									</p>
								</form>
							</div>
						</div>
					<?php endif; ?>

				<?php elseif ( 'general' === $active_tab ) : ?>
					<!-- General Tab -->
					<div class="nine-lead-relay-card">
						<h2><?php esc_html_e( 'General Settings', 'nine-lead-relay' ); ?></h2>
						<?php $alert_settings = Nine_Lead_Relay_Retry::get_alert_settings(); ?>
						<p><?php esc_html_e( 'If HighLevel is down or busy, a lead is sent again automatically up to 3 times over about two and a half hours.', 'nine-lead-relay' ); ?></p>
						<form id="nine-lead-relay-alert-settings-form">
							<p>
								<label for="nine-lead-relay-alerts-enabled">
									<input type="checkbox" id="nine-lead-relay-alerts-enabled" value="1" <?php checked( $alert_settings['enabled'] ); ?> />
									<?php esc_html_e( 'Email me when a lead could not be sent', 'nine-lead-relay' ); ?>
								</label>
							</p>
							<p>
								<label for="nine-lead-relay-alerts-email"><?php esc_html_e( 'Send to', 'nine-lead-relay' ); ?></label><br />
								<input type="email" id="nine-lead-relay-alerts-email" class="regular-text" value="<?php echo esc_attr( $alert_settings['email'] ); ?>" required />
							</p>
							<p class="description"><?php esc_html_e( 'At most one email an hour. It names the form, entry and error.', 'nine-lead-relay' ); ?></p>
							<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'nine-lead-relay' ); ?></button></p>
						</form>
					</div>

					<div class="nine-lead-relay-card">
						<h2><?php esc_html_e( 'Import / Export Field Mappings', 'nine-lead-relay' ); ?></h2>
						<p><?php esc_html_e( 'Export a JSON backup of every form\'s field mappings, or restore them from a previously exported file. Restoring replaces the mappings of each form contained in the backup.', 'nine-lead-relay' ); ?></p>
						<p>
							<button type="button" class="button button-secondary js-nine-lead-relay-export-mappings">
								<span class="dashicons dashicons-download"></span>
								<?php esc_html_e( 'Export All Mappings', 'nine-lead-relay' ); ?>
							</button>
							<button type="button" class="button button-secondary js-nine-lead-relay-import-mappings" data-form-id="0" data-target="#nine-lead-relay-import-mappings-file">
								<span class="dashicons dashicons-upload"></span>
								<?php esc_html_e( 'Import Mappings', 'nine-lead-relay' ); ?>
							</button>
							<input type="file" id="nine-lead-relay-import-mappings-file" class="js-nine-lead-relay-import-file" accept="application/json,.json" style="display:none;" />
						</p>
						<p class="description">
							<?php esc_html_e( 'The exported file is portable JSON. Form IDs must match on the destination site; forms that are not found on this site are skipped during import.', 'nine-lead-relay' ); ?>
						</p>
					</div>

					<div class="nine-lead-relay-card">
						<h2><?php esc_html_e( 'Submission Logs', 'nine-lead-relay' ); ?></h2>
						<?php
						global $wpdb;
						$log_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', NINE_LEAD_RELAY_TABLE_LOGS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live count of the plugin's own log table.
						?>
						<p>
							<?php
							printf(
								/* translators: %d: number of log entries */
								esc_html( _n( 'There is currently %d log entry stored in the database.', 'There are currently %d log entries stored in the database.', $log_count, 'nine-lead-relay' ) ),
								esc_html( number_format_i18n( $log_count ) )
							);
							?>
						</p>
						<p>
							<button type="button" id="nine-lead-relay-clear-logs-btn" class="button button-secondary" <?php disabled( 0 === $log_count ); ?>>
								<span class="dashicons dashicons-trash"></span>
								<?php esc_html_e( 'Clear All Logs', 'nine-lead-relay' ); ?>
							</button>
							<span id="nine-lead-relay-clear-logs-status" style="margin-left: 10px;"></span>
						</p>
						<p class="description">
							<?php esc_html_e( 'Permanently deletes all submission logs from the database, and cancels any automatic retries that are waiting. This cannot be undone.', 'nine-lead-relay' ); ?>
						</p>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * AJAX handler: Save private token.
	 *
	 * @since 1.0.0
	 */
	public function ajax_save_token() {
		check_ajax_referer( 'nine_lead_relay_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'nine-lead-relay' ) ) );
		}

		$location_id = isset( $_POST['location_id'] ) ? sanitize_text_field( wp_unslash( $_POST['location_id'] ) ) : '';
		$token       = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';

		if ( empty( $location_id ) || empty( $token ) ) {
			wp_send_json_error( array( 'message' => __( 'Location ID and Token are required.', 'nine-lead-relay' ) ) );
		}

		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-auth.php';
		$auth   = new Nine_Lead_Relay_Auth();
		$result = $auth->save_private_token( $token, $location_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$missing_scopes = isset( $result['missing_scopes'] ) ? $result['missing_scopes'] : array();

		if ( ! empty( $missing_scopes ) ) {
			$message = sprintf(
				/* translators: %s: comma-separated list of scope names */
				__( 'Connected, but these scopes are missing: %s. Features that use them will be limited until you enable the scopes on the Private Integration in GoHighLevel and reconnect with the new token.', 'nine-lead-relay' ),
				implode( ', ', $missing_scopes )
			);
		} else {
			$message = __( 'Successfully connected with token!', 'nine-lead-relay' );
		}

		wp_send_json_success( array( 'message' => $message ) );
	}

	/**
	 * AJAX handler: Disconnect from HighLevel.
	 *
	 * @since 1.0.0
	 */
	public function ajax_disconnect() {
		check_ajax_referer( 'nine_lead_relay_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'nine-lead-relay' ) ) );
		}

		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-auth.php';
		$auth = new Nine_Lead_Relay_Auth();
		$auth->disconnect();

		wp_send_json_success( array( 'message' => __( 'Disconnected successfully.', 'nine-lead-relay' ) ) );
	}

	/**
	 * AJAX handler: Test connection.
	 *
	 * @since 1.0.0
	 */
	public function ajax_test_connection() {
		check_ajax_referer( 'nine_lead_relay_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'nine-lead-relay' ) ) );
		}

		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-api.php';
		$api    = new Nine_Lead_Relay_API();
		$result = $api->test_connection();

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => __( 'Connection test successful!', 'nine-lead-relay' ) ) );
	}

	/**
	 * AJAX handler: Get HighLevel fields.
	 *
	 * @since 1.0.0
	 */
	public function ajax_get_fields() {
		check_ajax_referer( 'nine_lead_relay_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'nine-lead-relay' ) ) );
		}

		$force_refresh = isset( $_POST['force_refresh'] ) && rest_sanitize_boolean( sanitize_text_field( wp_unslash( $_POST['force_refresh'] ) ) );

		// Clear all plugin transient caches.
		if ( $force_refresh ) {
			delete_transient( 'nine_lead_relay_pipelines_cache' );
		}

		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-api.php';
		$api    = new Nine_Lead_Relay_API();
		$fields = $api->get_all_fields( $force_refresh );

		if ( is_wp_error( $fields ) ) {
			wp_send_json_error( array( 'message' => $fields->get_error_message() ) );
		}

		wp_send_json_success( array( 'fields' => $fields ) );
	}

	/**
	 * AJAX handler: Save field mapping.
	 *
	 * @since 1.0.0
	 */
	public function ajax_save_mapping() {
		check_ajax_referer( 'nine_lead_relay_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'nine-lead-relay' ) ) );
		}

		$form_id        = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;
		$gf_field_id    = isset( $_POST['gf_field_id'] ) ? sanitize_text_field( wp_unslash( $_POST['gf_field_id'] ) ) : '';
		$ghl_field_key  = isset( $_POST['ghl_field_key'] ) ? sanitize_text_field( wp_unslash( $_POST['ghl_field_key'] ) ) : '';
		$ghl_field_type = isset( $_POST['ghl_field_type'] ) ? sanitize_text_field( wp_unslash( $_POST['ghl_field_type'] ) ) : 'TEXT';

		if ( empty( $form_id ) || empty( $gf_field_id ) || empty( $ghl_field_key ) ) {
			wp_send_json_error( array( 'message' => __( 'Missing required parameters.', 'nine-lead-relay' ) ) );
		}

		// Apply-tag mappings carry the tag names to apply; everything else stores null.
		$tag_names_json = null;

		if ( 'ghl_apply_tag' === $ghl_field_key ) {
			$raw_tags = isset( $_POST['tag_names'] ) ? (array) wp_unslash( $_POST['tag_names'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each tag is sanitized with sanitize_text_field() in the loop below.
			$tags     = array();
			$seen     = array();

			foreach ( $raw_tags as $tag ) {
				if ( ! is_string( $tag ) ) {
					continue;
				}

				$tag = sanitize_text_field( $tag );
				$key = strtolower( $tag );

				if ( '' === $tag || isset( $seen[ $key ] ) ) {
					continue;
				}

				$seen[ $key ] = true;
				$tags[]       = $tag;
			}

			$tag_names_json = wp_json_encode( $tags );
		}

		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-field-mapper.php';
		$mapper = new Nine_Lead_Relay_Field_Mapper();

		$result = $mapper->save_mapping( $form_id, $gf_field_id, $ghl_field_key, $ghl_field_type, $tag_names_json );

		if ( false === $result ) {
			wp_send_json_error( array( 'message' => __( 'Failed to save mapping.', 'nine-lead-relay' ) ) );
		}

		wp_send_json_success(
			array(
				'message'    => __( 'Mapping saved successfully.', 'nine-lead-relay' ),
				'mapping_id' => $result,
			)
		);
	}

	/**
	 * AJAX handler: Delete field mapping.
	 *
	 * @since 1.0.0
	 */
	public function ajax_delete_mapping() {
		check_ajax_referer( 'nine_lead_relay_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'nine-lead-relay' ) ) );
		}

		$mapping_id = isset( $_POST['mapping_id'] ) ? absint( $_POST['mapping_id'] ) : 0;

		if ( empty( $mapping_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid mapping ID.', 'nine-lead-relay' ) ) );
		}

		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-field-mapper.php';
		$mapper = new Nine_Lead_Relay_Field_Mapper();

		$result = $mapper->delete_mapping( $mapping_id );

		if ( ! $result ) {
			wp_send_json_error( array( 'message' => __( 'Failed to delete mapping.', 'nine-lead-relay' ) ) );
		}

		wp_send_json_success( array( 'message' => __( 'Mapping deleted successfully.', 'nine-lead-relay' ) ) );
	}

	/**
	 * AJAX handler: Clear all mappings for a form.
	 *
	 * @since 1.0.0
	 */
	public function ajax_clear_form_mappings() {
		check_ajax_referer( 'nine_lead_relay_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'nine-lead-relay' ) ) );
		}

		$form_id = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;

		if ( empty( $form_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid form ID.', 'nine-lead-relay' ) ) );
		}

		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-field-mapper.php';
		$mapper = new Nine_Lead_Relay_Field_Mapper();

		$result = $mapper->delete_form_mappings( $form_id );

		if ( ! $result ) {
			wp_send_json_error( array( 'message' => __( 'Failed to clear mappings.', 'nine-lead-relay' ) ) );
		}

		wp_send_json_success( array( 'message' => __( 'All mappings cleared successfully.', 'nine-lead-relay' ) ) );
	}

	/**
	 * AJAX handler: Export field mappings as JSON.
	 *
	 * When a form_id is supplied, exports just that form; otherwise exports a
	 * full backup of every form's mappings. The browser turns the response into
	 * a downloadable file.
	 *
	 * @since 1.7.0
	 */
	public function ajax_export_mappings() {
		check_ajax_referer( 'nine_lead_relay_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'nine-lead-relay' ) ) );
		}

		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-field-mapper.php';
		$mapper = new Nine_Lead_Relay_Field_Mapper();

		$form_id = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;

		if ( $form_id > 0 ) {
			$data     = $mapper->export_form_mappings( $form_id );
			$filename = 'nine-lead-relay-mappings-form-' . $form_id . '-' . gmdate( 'Ymd-His' ) . '.json';

			if ( empty( $data['mappings'] ) ) {
				wp_send_json_error( array( 'message' => __( 'This form has no mappings to export.', 'nine-lead-relay' ) ) );
			}
		} else {
			$data     = $mapper->export_all_mappings();
			$filename = 'nine-lead-relay-mappings-backup-' . gmdate( 'Ymd-His' ) . '.json';

			if ( empty( $data['forms'] ) ) {
				wp_send_json_error( array( 'message' => __( 'There are no mappings to export yet.', 'nine-lead-relay' ) ) );
			}
		}

		wp_send_json_success(
			array(
				'filename' => $filename,
				'json'     => wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			)
		);
	}

	/**
	 * AJAX handler: Import field mappings from an uploaded JSON payload.
	 *
	 * @since 1.7.0
	 */
	public function ajax_import_mappings() {
		check_ajax_referer( 'nine_lead_relay_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'nine-lead-relay' ) ) );
		}

		$raw_payload = isset( $_POST['payload'] ) ? wp_unslash( $_POST['payload'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON document; every decoded row is sanitized in Nine_Lead_Relay_Field_Mapper::sanitize_import_mapping().

		if ( '' === trim( (string) $raw_payload ) ) {
			wp_send_json_error( array( 'message' => __( 'No file contents were received.', 'nine-lead-relay' ) ) );
		}

		$decoded = json_decode( (string) $raw_payload, true );

		if ( null === $decoded && JSON_ERROR_NONE !== json_last_error() ) {
			wp_send_json_error( array( 'message' => __( 'The uploaded file is not valid JSON.', 'nine-lead-relay' ) ) );
		}

		$target_form_id = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;

		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-field-mapper.php';
		$mapper = new Nine_Lead_Relay_Field_Mapper();

		$result = $mapper->import_mappings( $decoded, $target_form_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		if ( 0 === $result['imported_mappings'] ) {
			$message = __( 'No mappings were imported.', 'nine-lead-relay' );

			if ( ! empty( $result['skipped_forms'] ) ) {
				$message = __( 'No mappings were imported. The form(s) in this file were not found on this site.', 'nine-lead-relay' );
			}

			wp_send_json_error( array( 'message' => $message ) );
		}

		$message = sprintf(
			/* translators: 1: number of mappings, 2: number of forms */
			_n(
				'Imported %1$d mapping across %2$d form.',
				'Imported %1$d mappings across %2$d form(s).',
				$result['imported_mappings'],
				'nine-lead-relay'
			),
			$result['imported_mappings'],
			$result['imported_forms']
		);

		if ( ! empty( $result['skipped_forms'] ) ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of skipped forms */
				_n(
					'%d form was skipped (not found on this site).',
					'%d forms were skipped (not found on this site).',
					count( $result['skipped_forms'] ),
					'nine-lead-relay'
				),
				count( $result['skipped_forms'] )
			);
		}

		wp_send_json_success(
			array(
				'message' => $message,
				'summary' => $result,
			)
		);
	}

	/**
	 * AJAX handler to toggle form integration enabled status.
	 *
	 * @since 1.0.0
	 */
	public function ajax_toggle_form() {
		check_ajax_referer( 'nine_lead_relay_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'nine-lead-relay' ) ) );
		}

		$form_id = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;
		// jQuery posts booleans as the strings "true"/"false"; a (bool) cast would read "false" as true.
		$enabled = isset( $_POST['enabled'] ) ? rest_sanitize_boolean( sanitize_text_field( wp_unslash( $_POST['enabled'] ) ) ) : false;

		if ( ! $form_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid form ID.', 'nine-lead-relay' ) ) );
		}

		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-field-mapper.php';
		$mapper = new Nine_Lead_Relay_Field_Mapper();

		$result = $mapper->toggle_form_enabled( $form_id, $enabled );

		if ( ! $result ) {
			wp_send_json_error( array( 'message' => __( 'Failed to update form status.', 'nine-lead-relay' ) ) );
		}

		$status_text = $enabled ? __( 'Active', 'nine-lead-relay' ) : __( 'Paused', 'nine-lead-relay' );
		$message     = $enabled ? __( 'Integration activated.', 'nine-lead-relay' ) : __( 'Integration paused.', 'nine-lead-relay' );

		wp_send_json_success(
			array(
				'message'     => $message,
				'status_text' => $status_text,
				'enabled'     => $enabled,
			)
		);
	}

	/**
	 * AJAX: Get pipelines from HighLevel API.
	 *
	 * @since 1.1.0
	 */
	public function ajax_get_pipelines() {
		check_ajax_referer( 'nine_lead_relay_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'nine-lead-relay' ) ) );
		}

		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-api.php';
		$api = new Nine_Lead_Relay_API();

		$pipelines = $api->get_pipelines();

		if ( is_wp_error( $pipelines ) ) {
			wp_send_json_error( array( 'message' => $pipelines->get_error_message() ) );
		}

		wp_send_json_success( array( 'pipelines' => $pipelines ) );
	}

	/**
	 * AJAX: Save opportunity settings for a form.
	 *
	 * @since 1.1.0
	 */
	public function ajax_save_opportunity_settings() {
		check_ajax_referer( 'nine_lead_relay_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'nine-lead-relay' ) ) );
		}

		$form_id           = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;
		$create_opportunity = isset( $_POST['create_opportunity'] ) ? absint( $_POST['create_opportunity'] ) : 0;
		$pipeline_id       = isset( $_POST['pipeline_id'] ) ? sanitize_text_field( wp_unslash( $_POST['pipeline_id'] ) ) : '';
		$pipeline_stage_id = isset( $_POST['pipeline_stage_id'] ) ? sanitize_text_field( wp_unslash( $_POST['pipeline_stage_id'] ) ) : '';

		if ( ! $form_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid form ID.', 'nine-lead-relay' ) ) );
		}

		if ( $create_opportunity && ( empty( $pipeline_id ) || empty( $pipeline_stage_id ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Please select a pipeline and stage.', 'nine-lead-relay' ) ) );
		}

		global $wpdb;

		$existing = $this->get_form_opportunity_settings( $form_id );

		if ( $existing ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$result = $wpdb->update(
				NINE_LEAD_RELAY_TABLE_FORM_SETTINGS,
				array(
					'create_opportunity' => $create_opportunity,
					'pipeline_id'        => $pipeline_id,
					'pipeline_stage_id'  => $pipeline_stage_id,
					'updated_at'         => current_time( 'mysql' ),
				),
				array( 'form_id' => $form_id ),
				array( '%d', '%s', '%s', '%s' ),
				array( '%d' )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$result = $wpdb->insert(
				NINE_LEAD_RELAY_TABLE_FORM_SETTINGS,
				array(
					'form_id'            => $form_id,
					'create_opportunity' => $create_opportunity,
					'pipeline_id'        => $pipeline_id,
					'pipeline_stage_id'  => $pipeline_stage_id,
					'created_at'         => current_time( 'mysql' ),
					'updated_at'         => current_time( 'mysql' ),
				),
				array( '%d', '%d', '%s', '%s', '%s', '%s' )
			);
		}

		if ( false === $result ) {
			wp_send_json_error( array( 'message' => __( 'Failed to save opportunity settings.', 'nine-lead-relay' ) ) );
		}

		wp_send_json_success( array( 'message' => __( 'Opportunity settings saved.', 'nine-lead-relay' ) ) );
	}

	/**
	 * AJAX: Get opportunity settings for a form.
	 *
	 * @since 1.1.0
	 */
	public function ajax_get_opportunity_settings() {
		check_ajax_referer( 'nine_lead_relay_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'nine-lead-relay' ) ) );
		}

		$form_id = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;

		if ( ! $form_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid form ID.', 'nine-lead-relay' ) ) );
		}

		$settings = $this->get_form_opportunity_settings( $form_id );

		wp_send_json_success(
			array(
				'settings' => $settings ? array(
					'create_opportunity' => (int) $settings->create_opportunity,
					'pipeline_id'        => $settings->pipeline_id,
					'pipeline_stage_id'  => $settings->pipeline_stage_id,
				) : array(
					'create_opportunity' => 0,
					'pipeline_id'        => '',
					'pipeline_stage_id'  => '',
				),
			)
		);
	}

	/**
	 * Get opportunity settings for a form from database.
	 *
	 * @since 1.1.0
	 * @param int $form_id Form ID.
	 * @return object|null Settings row or null.
	 */
	public function get_form_opportunity_settings( $form_id ) {
		global $wpdb;

		$table = NINE_LEAD_RELAY_TABLE_FORM_SETTINGS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE form_id = %d',
				$table,
				$form_id
			)
		);
	}

	/**
	 * AJAX: Get tags from HighLevel API for the connected location.
	 *
	 * @since 1.5.0
	 */
	public function ajax_get_location_tags() {
		check_ajax_referer( 'nine_lead_relay_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'nine-lead-relay' ) ) );
		}

		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-auth.php';
		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-api.php';

		$auth       = new Nine_Lead_Relay_Auth();
		$connection = $auth->get_connection();

		if ( ! $connection ) {
			wp_send_json_error( array( 'message' => __( 'No HighLevel connection found.', 'nine-lead-relay' ) ) );
		}

		$api  = new Nine_Lead_Relay_API();
		$tags = $api->get_tags( $connection->location_id );

		if ( is_wp_error( $tags ) ) {
			wp_send_json_error( array( 'message' => $tags->get_error_message() ) );
		}

		wp_send_json_success( array( 'tags' => $tags ) );
	}

	/**
	 * AJAX: Save tag settings for a form.
	 *
	 * @since 1.5.0
	 */
	public function ajax_save_form_tags() {
		check_ajax_referer( 'nine_lead_relay_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'nine-lead-relay' ) ) );
		}

		$form_id = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;

		if ( ! $form_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid form ID.', 'nine-lead-relay' ) ) );
		}

		$raw_tags = isset( $_POST['tags'] ) ? (array) wp_unslash( $_POST['tags'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each tag is sanitized with sanitize_text_field() in the loop below.
		$tags     = array();
		$seen     = array();

		foreach ( $raw_tags as $tag ) {
			if ( ! is_string( $tag ) ) {
				continue;
			}

			$tag = sanitize_text_field( $tag );
			$key = strtolower( $tag );

			if ( '' === $tag || isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = true;
			$tags[]       = $tag;
		}

		global $wpdb;

		$existing  = $this->get_form_opportunity_settings( $form_id );
		$tags_json = wp_json_encode( $tags );

		if ( $existing ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$result = $wpdb->update(
				NINE_LEAD_RELAY_TABLE_FORM_SETTINGS,
				array(
					'tags'       => $tags_json,
					'updated_at' => current_time( 'mysql' ),
				),
				array( 'form_id' => $form_id ),
				array( '%s', '%s' ),
				array( '%d' )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$result = $wpdb->insert(
				NINE_LEAD_RELAY_TABLE_FORM_SETTINGS,
				array(
					'form_id'    => $form_id,
					'tags'       => $tags_json,
					'created_at' => current_time( 'mysql' ),
					'updated_at' => current_time( 'mysql' ),
				),
				array( '%d', '%s', '%s', '%s' )
			);
		}

		if ( false === $result ) {
			wp_send_json_error( array( 'message' => __( 'Failed to save tag settings.', 'nine-lead-relay' ) ) );
		}

		wp_send_json_success( array( 'message' => __( 'Tag settings saved.', 'nine-lead-relay' ) ) );
	}

	/**
	 * AJAX: Get saved tag settings for a form.
	 *
	 * @since 1.5.0
	 */
	public function ajax_get_form_tags() {
		check_ajax_referer( 'nine_lead_relay_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'nine-lead-relay' ) ) );
		}

		$form_id = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;

		if ( ! $form_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid form ID.', 'nine-lead-relay' ) ) );
		}

		$settings = $this->get_form_opportunity_settings( $form_id );
		$tags     = array();

		if ( $settings && ! empty( $settings->tags ) ) {
			$decoded = json_decode( $settings->tags, true );

			if ( is_array( $decoded ) ) {
				$tags = array_values( array_filter( array_map( 'strval', $decoded ) ) );
			}
		}

		wp_send_json_success( array( 'tags' => $tags ) );
	}

	/**
	 * AJAX handler: Clear all submission logs.
	 *
	 * @since 1.3.1
	 */
	public function ajax_clear_logs() {
		check_ajax_referer( 'nine_lead_relay_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'nine-lead-relay' ) ) );
		}

		global $wpdb;
		$table  = NINE_LEAD_RELAY_TABLE_LOGS;

		// Not TRUNCATE: that reuses row IDs, and a send in progress still has one.
		$result = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin "clear logs" action on the plugin's own table.

		if ( false === $result ) {
			wp_send_json_error( array( 'message' => __( 'Failed to clear logs.', 'nine-lead-relay' ) ) );
		}

		wp_send_json_success( array( 'message' => __( 'All logs cleared.', 'nine-lead-relay' ) ) );
	}

	/**
	 * AJAX: Save the failure email settings.
	 *
	 * @since 1.10.0
	 */
	public function ajax_save_alert_settings() {
		check_ajax_referer( 'nine_lead_relay_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'nine-lead-relay' ) ) );
		}

		$enabled = isset( $_POST['enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );
		$email   = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';

		if ( ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a valid email address.', 'nine-lead-relay' ) ) );
		}

		$settings = get_option( 'nine_lead_relay_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();

		// The admin email is not stored, so that emails follow it when it changes.
		$is_admin_email = 0 === strcasecmp( $email, (string) get_option( 'admin_email' ) );

		$settings['email_notifications_enabled'] = $enabled ? '1' : '0';
		$settings['notification_email']          = $is_admin_email ? '' : $email;
		$settings['version']                     = NINE_LEAD_RELAY_VERSION;

		update_option( 'nine_lead_relay_settings', $settings );

		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'nine-lead-relay' ) ) );
	}

	/**
	 * AJAX: Retry a failed submission from its log entry.
	 *
	 * @since 1.5.2
	 */
	public function ajax_retry_submission() {
		check_ajax_referer( 'nine_lead_relay_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'nine-lead-relay' ) ) );
		}

		$log_id = isset( $_POST['log_id'] ) ? absint( $_POST['log_id'] ) : 0;

		if ( ! $log_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid log ID.', 'nine-lead-relay' ) ) );
		}

		require_once NINE_LEAD_RELAY_PATH . 'includes/class-nine-lead-relay-form-handler.php';
		$handler = new Nine_Lead_Relay_Form_Handler();

		$result = $handler->retry_submission( $log_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		if ( 'success' === $result['status'] && ! empty( $result['opportunity_failed'] ) ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %s: error message from HighLevel */
						__( 'The contact was sent to GoHighLevel, but its opportunity was not created: %s', 'nine-lead-relay' ),
						isset( $result['response_data']['opportunity']['message'] ) ? $result['response_data']['opportunity']['message'] : __( 'Unknown error.', 'nine-lead-relay' )
					),
				)
			);
		}

		if ( 'success' === $result['status'] ) {
			wp_send_json_success( array( 'message' => __( 'Retry succeeded. The contact was sent to GoHighLevel.', 'nine-lead-relay' ) ) );
		}

		wp_send_json_error(
			array(
				'message' => sprintf(
					/* translators: %s: error message from the retry attempt */
					__( 'Retry failed: %s', 'nine-lead-relay' ),
					$result['error_message'] ? $result['error_message'] : __( 'Unknown error.', 'nine-lead-relay' )
				),
			)
		);
	}
}
