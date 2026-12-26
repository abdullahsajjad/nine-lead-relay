/**
 * Nine Lead Relay Admin JavaScript
 *
 * @package    Nine_Lead_Relay
 * @subpackage Nine_Lead_Relay/admin/js
 */

(function($) {
	'use strict';

	/**
	 * Nine Lead Relay Admin object
	 */
	var NineLeadRelayAdmin = {

		/**
		 * Initialize
		 */
		init: function() {
			console.log('Nine Lead Relay Admin initialized');
			this.bindEvents();
			this.initSearchableSelects();
			this.initFilterSelects();
			this.initTooltips();
			this.initMappingTypeInfo();
		},

		/**
		 * Initialize Tippy.js tooltips on elements with data-tippy-content.
		 */
		initTooltips: function() {
			if (typeof tippy === 'function') {
				tippy('[data-tippy-content]', {
					placement: 'top',
					arrow: true,
					animation: 'shift-away',
					duration: [150, 100],
					theme: 'nine-lead-relay'
				});
			}
		},

		/**
		 * Initialize searchable select dropdowns for HighLevel field selects.
		 */
		initSearchableSelects: function() {
			$('.nine-lead-relay-field-select').not('.nine-lead-relay-searchable-ready').each(function() {
				var $select = $(this);
				$select.addClass('nine-lead-relay-searchable-ready');

				// Create wrapper.
				var $wrapper = $('<div class="nine-lead-relay-searchable-select"></div>');
				$select.wrap($wrapper);
				$wrapper = $select.parent();

				// Get the currently selected text.
				var selectedText = $select.find('option:selected').text().trim() || '-- Do Not Map --';

				// Create the visible trigger button.
				var $trigger = $('<div class="nine-lead-relay-ss-trigger"><span class="nine-lead-relay-ss-trigger-text"></span><span class="nine-lead-relay-ss-arrow dashicons dashicons-arrow-down-alt2"></span></div>');
				$trigger.find('.nine-lead-relay-ss-trigger-text').text(selectedText);
				$wrapper.prepend($trigger);

				// Create the dropdown panel.
				var $dropdown = $('<div class="nine-lead-relay-ss-dropdown"></div>');
				var $search = $('<input type="text" class="nine-lead-relay-ss-search" placeholder="Search fields..." autocomplete="off">');
				var $list = $('<div class="nine-lead-relay-ss-list"></div>');
				$dropdown.append($search).append($list);
				$wrapper.append($dropdown);

				// Build the list items from select options.
				NineLeadRelayAdmin.buildSearchableList($select, $list);

				// Hide the original select.
				$select.hide();
			});
		},

		/**
		 * Rebuild a searchable select after its options have been dynamically changed.
		 * Destroys the old wrapper and re-initialises for the given <select>.
		 */
		rebuildSearchableSelect: function($select) {
			if (!$select.length) return;

			// If already wrapped, tear it down first.
			var $wrapper = $select.closest('.nine-lead-relay-searchable-select');
			if ($wrapper.length) {
				$wrapper.find('.nine-lead-relay-ss-trigger, .nine-lead-relay-ss-dropdown').remove();
				$select.unwrap();
				$select.removeClass('nine-lead-relay-searchable-ready').show();
			}

			// Re-initialise.
			NineLeadRelayAdmin.initSearchableSelects();

			// Re-init tooltips for any new tippy elements.
			NineLeadRelayAdmin.initTooltips();
		},

		/**
		 * Initialize searchable filter selects (logs page, etc.).
		 */
		initFilterSelects: function() {
			$('.nine-lead-relay-filter-select').not('.nine-lead-relay-fs-ready').each(function() {
				var $select = $(this);
				$select.addClass('nine-lead-relay-fs-ready');

				var selectedText = $select.find('option:selected').text().trim();
				var $wrap = $('<div class="nine-lead-relay-filter-select-wrap"></div>');
				$select.wrap($wrap);
				$wrap = $select.parent();

				var $trigger = $('<div class="nine-lead-relay-fs-trigger">' +
					'<span class="nine-lead-relay-fs-trigger-text"></span>' +
					'<span class="nine-lead-relay-fs-arrow dashicons dashicons-arrow-down-alt2"></span>' +
					'</div>');
				$trigger.find('.nine-lead-relay-fs-trigger-text').text(selectedText);
				$wrap.prepend($trigger);

				var $dropdown = $('<div class="nine-lead-relay-fs-dropdown"></div>');
				var $search = $('<input type="text" class="nine-lead-relay-fs-search" placeholder="Search..." autocomplete="off">');
				var $list = $('<div class="nine-lead-relay-fs-list"></div>');

				$select.find('option').each(function() {
					var $opt = $(this);
					var cls = 'nine-lead-relay-fs-item';
					if ($opt.is(':selected')) cls += ' nine-lead-relay-fs-selected';
					$list.append($('<div>').addClass(cls).attr('data-value', $opt.val()).text($opt.text()));
				});

				$dropdown.append($search).append($list);
				$wrap.append($dropdown);
				$select.hide();
			});

			// Toggle dropdown.
			$(document).on('click', '.nine-lead-relay-fs-trigger', function(e) {
				e.stopPropagation();
				var $wrap = $(this).closest('.nine-lead-relay-filter-select-wrap');
				var wasOpen = $wrap.hasClass('nine-lead-relay-fs-open');
				$('.nine-lead-relay-filter-select-wrap').removeClass('nine-lead-relay-fs-open');
				if (!wasOpen) {
					$wrap.addClass('nine-lead-relay-fs-open');
					$wrap.find('.nine-lead-relay-fs-search').val('').trigger('input').trigger('focus');
				}
			});

			// Search filter.
			$(document).on('input', '.nine-lead-relay-fs-search', function() {
				var query = $(this).val().toLowerCase();
				$(this).closest('.nine-lead-relay-fs-dropdown').find('.nine-lead-relay-fs-item').each(function() {
					var text = $(this).text().toLowerCase();
					$(this).toggleClass('nine-lead-relay-fs-hidden', query.length > 0 && text.indexOf(query) === -1);
				});
			});

			// Select item.
			$(document).on('click', '.nine-lead-relay-fs-item', function(e) {
				e.stopPropagation();
				var $item = $(this);
				var $wrap = $item.closest('.nine-lead-relay-filter-select-wrap');
				var val = $item.data('value');

				$wrap.find('.nine-lead-relay-fs-item').removeClass('nine-lead-relay-fs-selected');
				$item.addClass('nine-lead-relay-fs-selected');
				$wrap.find('.nine-lead-relay-fs-trigger-text').text($item.text());
				$wrap.find('select').val(val);
				$wrap.removeClass('nine-lead-relay-fs-open');
			});

			// Close on outside click.
			$(document).on('click', function() {
				$('.nine-lead-relay-filter-select-wrap').removeClass('nine-lead-relay-fs-open');
			});
		},

		/**
		 * Build list items from a select's options.
		 */
		buildSearchableList: function($select, $list) {
			$list.empty();
			$select.children().each(function() {
				var $el = $(this);
				if ($el.is('optgroup')) {
					var $group = $('<div class="nine-lead-relay-ss-group"></div>').append(
						$('<div class="nine-lead-relay-ss-group-label"></div>').text($el.attr('label') || '')
					);
					$el.children('option').each(function() {
						var $opt = $(this);
						var cls = 'nine-lead-relay-ss-item';
						if ($opt.is(':selected') && $opt.val()) cls += ' nine-lead-relay-ss-selected';
						if ($opt.data('suggested')) cls += ' nine-lead-relay-ss-suggested';
						$group.append($('<div>').addClass(cls).attr('data-value', $opt.val()).text($opt.text()));
					});
					$list.append($group);
				} else if ($el.is('option')) {
					var cls = 'nine-lead-relay-ss-item';
					if ($el.is(':selected') && $el.val()) cls += ' nine-lead-relay-ss-selected';
					$list.append($('<div>').addClass(cls).attr('data-value', $el.val()).text($el.text()));
				}
			});
		},

		/**
		 * Bind event handlers
		 */
		bindEvents: function() {

			// Searchable select events.
			$(document).on('click', '.nine-lead-relay-ss-trigger', function(e) {
				e.stopPropagation();
				var $wrapper = $(this).closest('.nine-lead-relay-searchable-select');
				var wasOpen = $wrapper.hasClass('nine-lead-relay-ss-open');
				// Close all others.
				$('.nine-lead-relay-searchable-select').removeClass('nine-lead-relay-ss-open');
				if (!wasOpen) {
					$wrapper.addClass('nine-lead-relay-ss-open');
					$wrapper.find('.nine-lead-relay-ss-search').val('').trigger('input').trigger('focus');
				}
			});

			$(document).on('input', '.nine-lead-relay-ss-search', function() {
				var query = $(this).val().toLowerCase();
				var $list = $(this).siblings('.nine-lead-relay-ss-list');
				$list.find('.nine-lead-relay-ss-item').each(function() {
					var text = $(this).text().toLowerCase();
					$(this).toggle(text.indexOf(query) > -1);
				});
				// Show/hide group labels if all items hidden.
				$list.find('.nine-lead-relay-ss-group').each(function() {
					var visible = $(this).find('.nine-lead-relay-ss-item:visible').length;
					$(this).toggle(visible > 0);
				});
			});

			$(document).on('click', '.nine-lead-relay-ss-item', function(e) {
				e.stopPropagation();
				var $item = $(this);
				var $wrapper = $item.closest('.nine-lead-relay-searchable-select');
				var $select = $wrapper.find('select');
				var $trigger = $wrapper.find('.nine-lead-relay-ss-trigger');
				var value = $item.data('value');
				var label = $item.text().trim() || '-- Do Not Map --';

				// Update visual state immediately.
				$wrapper.find('.nine-lead-relay-ss-item').removeClass('nine-lead-relay-ss-selected');
				if (value) $item.addClass('nine-lead-relay-ss-selected');
				$wrapper.find('.nine-lead-relay-ss-trigger-text').text(label);
				$wrapper.removeClass('nine-lead-relay-ss-open');

				// Only auto-save for field mapping selects, not opportunity selects.
				var selectId = $select.attr('id') || '';
				var isOpportunitySelect = selectId.indexOf('pipeline') > -1 || selectId.indexOf('stage') > -1;

				if (!isOpportunitySelect) {
					// Show saving state.
					$trigger.addClass('nine-lead-relay-ss-saving');
				}

				// Update the hidden select and trigger change.
				$select.val(value).trigger('change');
			});

			// Close on outside click.
			$(document).on('click', function() {
				$('.nine-lead-relay-searchable-select').removeClass('nine-lead-relay-ss-open');
			});

			// Prevent dropdown close when clicking inside it.
			$(document).on('click', '.nine-lead-relay-ss-dropdown', function(e) {
				e.stopPropagation();
			});
			// Save private token
			$(document).on('submit', '#nine-lead-relay-token-form', this.saveToken);

			// Disconnect
			$(document).on('click', '#nine-lead-relay-disconnect', this.disconnect);

			// Test connection
			$(document).on('click', '#nine-lead-relay-test-connection', this.testConnection);

			// Refresh fields
			$(document).on('click', '#nine-lead-relay-refresh-fields', this.refreshFields);

			// Field mapping events
			$(document).on('change', '.nine-lead-relay-field-select', this.saveMapping);
			$(document).on('change', '#nine-lead-relay-mapping-table .nine-lead-relay-field-select', this.onMappingTypeChange);
			$(document).on('click', '.js-nine-lead-relay-save-mappings', this.saveAllMappings);
			$(document).on('click', '#nine-lead-relay-apply-suggestions', this.applySuggestions);
			$(document).on('click', '.js-nine-lead-relay-smart-map', this.applySuggestions);
			$(document).on('click', '#nine-lead-relay-clear-mappings', this.clearMappings);
			$(document).on('click', '.nine-lead-relay-delete-form-mappings-btn', this.deleteFormMappings);

			// Import / export mappings (JSON).
			$(document).on('click', '.js-nine-lead-relay-export-mappings', this.exportMappings);
			$(document).on('click', '.js-nine-lead-relay-import-mappings', this.triggerImportPicker);
			$(document).on('change', '.js-nine-lead-relay-import-file', this.importMappingsFile);

			// Form toggle
			$(document).on('change', '.nine-lead-relay-toggle-checkbox', this.toggleForm);

			// Close mapping
			$(document).on('click', '.nine-lead-relay-close-mapping', this.closeMapping);

			// Copy button

			// Opportunity settings (form mapping page).
			$(document).on('change', '#nine-lead-relay-create-opportunity-toggle', this.toggleOpportunity);
			$(document).on('change', '#nine-lead-relay-pipeline-select', this.onPipelineChange);
			$(document).on('click', '#nine-lead-relay-save-opportunity-settings', this.saveOpportunitySettings);

			// Load opportunity settings if on field mapping page with a form selected.
			if ($('#nine-lead-relay-opportunity-settings-card').length && $('#current-form-id').length) {
				this.loadOpportunitySettings();
			}

			// Tags settings (form mapping page).
			$(document).on('focus input', '#nine-lead-relay-tags-input', this.onTagsInput);
			$(document).on('click', '#nine-lead-relay-tags-dropdown .nine-lead-relay-tags-option', this.onTagOptionClick);
			$(document).on('click', '#nine-lead-relay-tags-chips .nine-lead-relay-tag-chip-remove', this.onTagChipRemove);
			$(document).on('keydown', '#nine-lead-relay-tags-input', this.onTagsKeydown);
			$(document).on('click', '#nine-lead-relay-save-tags-settings', this.saveTagsSettings);

			// Close tags dropdown on outside click.
			$(document).on('click', function(e) {
				if (!$(e.target).closest('#nine-lead-relay-tags-multiselect').length) {
					$('#nine-lead-relay-tags-dropdown').addClass('nine-lead-relay-hidden');
				}
				if (!$(e.target).closest('.nine-lead-relay-mapping-tags-multiselect').length) {
					$('.js-mapping-tag-dropdown').addClass('nine-lead-relay-hidden');
				}
			});

			// Per-mapping tag picker (Apply Tag(s) mapping rows).
			$(document).on('focus input', '.js-mapping-tag-input', this.onMappingTagInput);
			$(document).on('click', '.js-mapping-tag-dropdown .nine-lead-relay-tags-option', this.onMappingTagOptionClick);
			$(document).on('click', '.js-mapping-tag-chips .nine-lead-relay-tag-chip-remove', this.onMappingTagChipRemove);
			$(document).on('keydown', '.js-mapping-tag-input', this.onMappingTagKeydown);

			// Load tag settings if on field mapping page with a form selected.
			if ($('#nine-lead-relay-tags-settings-card').length && $('#current-form-id').length) {
				this.loadTagsSettings();
			}

			// Retry a failed submission (logs page).
			$(document).on('click', '.nine-lead-relay-log-retry', this.retrySubmission);

			// Failure email settings (Settings > General).
			$('#nine-lead-relay-alert-settings-form').on('submit', this.saveAlertSettings);
		},

		/**
		 * Retry a failed submission from the logs page. Re-runs the full
		 * sequence and reloads so the row reflects the updated outcome.
		 */
		retrySubmission: function() {
			var button = $(this);
			var logId = button.data('log-id');

			if (!window.confirm('Retry sending this submission to GoHighLevel? This runs the full sequence, including creating an opportunity if that is enabled for the form.')) {
				return;
			}

			NineLeadRelayAdmin.showLoading(button);

			NineLeadRelayAdmin.ajax(
				'nine_lead_relay_retry_submission',
				{ log_id: logId },
				function(response) {
					NineLeadRelayAdmin.showNotice(response.message, 'success');
					setTimeout(function() { window.location.reload(); }, 1500);
				},
				function(error) {
					NineLeadRelayAdmin.showNotice(error.message, 'error');
					// The log row was updated with the new error; refresh to show it.
					setTimeout(function() { window.location.reload(); }, 2500);
				}
			);
		},

		/**
		 * Save who gets the failure email, and whether it is sent.
		 */
		saveAlertSettings: function(e) {
			e.preventDefault();
			var button = $(this).find('button[type="submit"]');

			button.prop('disabled', true);

			NineLeadRelayAdmin.ajax(
				'nine_lead_relay_save_alert_settings',
				{
					enabled: $('#nine-lead-relay-alerts-enabled').is(':checked') ? '1' : '0',
					email: $('#nine-lead-relay-alerts-email').val()
				},
				function(response) {
					button.prop('disabled', false);
					NineLeadRelayAdmin.showNotice(response.message, 'success');
				},
				function(error) {
					button.prop('disabled', false);
					NineLeadRelayAdmin.showNotice(error.message, 'error');
				}
			);
		},

		/**
		 * Save private token
		 */
		saveToken: function(e) {
			e.preventDefault();
			var form = $(this);
			var submitBtn = form.find('button[type="submit"]');

			var locationId = $('#ghl_location_id').val().trim();
			var token = $('#nine_lead_relay_private_token').val().trim();

			if (!locationId || !token) {
				alert('Both Location ID and Token are required.');
				return;
			}

			NineLeadRelayAdmin.showLoading(submitBtn);

			NineLeadRelayAdmin.ajax(
				'nine_lead_relay_save_token',
				{
					location_id: locationId,
					token: token
				},
				function(response) {
					NineLeadRelayAdmin.hideLoading(submitBtn);
					NineLeadRelayAdmin.showNotice(response.message, 'success');
					// Reload page to show connected state
					setTimeout(function() {
						window.location.reload();
					}, 1500);
				},
				function(error) {
					NineLeadRelayAdmin.hideLoading(submitBtn);
					NineLeadRelayAdmin.showNotice(error.message, 'error');
				}
			);
		},

		/**
		 * Disconnect from HighLevel
		 */
		disconnect: function(e) {
			e.preventDefault();

			if (!confirm('Are you sure you want to disconnect from GoHighLevel? Your field mappings will remain but you will need to reconnect to send data.')) {
				return;
			}

			var button = $(this);
			NineLeadRelayAdmin.showLoading(button);

			NineLeadRelayAdmin.ajax(
				'nine_lead_relay_disconnect',
				{},
				function(response) {
					NineLeadRelayAdmin.hideLoading(button);
					NineLeadRelayAdmin.showNotice(response.message, 'success');
					// Reload page to show disconnected state
					setTimeout(function() {
						window.location.href = window.location.pathname + '?page=nine-lead-relay-settings&tab=connection&disconnected=1';
					}, 1500);
				},
				function(error) {
					NineLeadRelayAdmin.hideLoading(button);
					NineLeadRelayAdmin.showNotice(error.message, 'error');
				}
			);
		},

		/**
		 * Test connection
		 */
		testConnection: function(e) {
			e.preventDefault();
			var button = $(this);
			var $status = $('.nine-lead-relay-status');

			NineLeadRelayAdmin.showLoading(button);

			NineLeadRelayAdmin.ajax(
				'nine_lead_relay_test_connection',
				{},
				function(response) {
					NineLeadRelayAdmin.hideLoading(button);
					NineLeadRelayAdmin.showNotice(response.message, 'success');
					$status.removeClass('disconnected failed').addClass('connected').text('Connected');
				},
				function(error) {
					NineLeadRelayAdmin.hideLoading(button);
					NineLeadRelayAdmin.showNotice(error.message, 'error');
					$status.removeClass('connected').addClass('failed').text('Connection Failed');
				}
			);
		},

		/**
		 * Refresh fields cache
		 */
		refreshFields: function(e) {
			e.preventDefault();
			var button = $(this);

			NineLeadRelayAdmin.showLoading(button);

			// Clear JS-side pipeline cache so next load fetches fresh.
			NineLeadRelayAdmin.pipelinesData = null;

			NineLeadRelayAdmin.ajax(
				'nine_lead_relay_get_fields',
				{
					force_refresh: true
				},
				function(response) {
					NineLeadRelayAdmin.hideLoading(button);
					NineLeadRelayAdmin.showNotice('All caches refreshed successfully!', 'success');

					// Display fields count
					var standardCount = response.fields.standard ? response.fields.standard.length : 0;
					var customCount = response.fields.custom ? response.fields.custom.length : 0;

					// Field names come from the CRM, so build nodes with .text() instead of HTML strings.
					var $out = $('<div></div>');
					$out.append($('<p></p>').append($('<strong></strong>').text('Standard Fields: ')).append(document.createTextNode(standardCount)));
					$out.append($('<p></p>').append($('<strong></strong>').text('Custom Fields: ')).append(document.createTextNode(customCount)));

					// Show detailed list
					if (customCount > 0) {
						$out.append($('<h4></h4>').text('Custom Fields:'));
						var $ul = $('<ul></ul>');
						response.fields.custom.forEach(function(field) {
							$ul.append($('<li></li>').text(field.name + ' (' + field.key + ') - ' + field.type));
						});
						$out.append($ul);
					}

					$('#nine-lead-relay-fields-list').empty().append($out.contents());
					$('#nine-lead-relay-fields-info').slideDown();
				},
				function(error) {
					NineLeadRelayAdmin.hideLoading(button);
					NineLeadRelayAdmin.showNotice(error.message, 'error');
				}
			);
		},

		/**
		 * Save field mapping
		 */
		saveMapping: function(e) {
			e.preventDefault();
			var select = $(this);

			// Skip opportunity pipeline/stage selects — they save via their own button.
			var selectId = select.attr('id') || '';
			if (selectId.indexOf('pipeline') > -1 || selectId.indexOf('stage') > -1) {
				return;
			}

			var row = select.closest('tr');
			var gfFieldId = select.data('gf-field-id');
			var nineNineLeadRelayFieldKey = select.val();
			var nineNineLeadRelayFieldType = select.find('option:selected').data('type') || 'TEXT';
			var formId = $('#current-form-id').val();
			var statusCell = row.find('.nine-lead-relay-mapping-status');

			// Reveal/hide the tag picker for Apply Tag(s) mappings.
			var isApplyTag = nineNineLeadRelayFieldKey === 'ghl_apply_tag';
			row.find('.nine-lead-relay-mapping-tag-picker').toggleClass('nine-lead-relay-hidden', !isApplyTag);
			if (isApplyTag) {
				NineLeadRelayAdmin.loadLocationTags();
			}

			// If empty value, delete the mapping
			if (!nineNineLeadRelayFieldKey) {
				var mappingId = row.data('mapping-id');
				if (mappingId) {
					NineLeadRelayAdmin.deleteMapping(mappingId, row, statusCell);
				}
				return;
			}

			var tagNames = isApplyTag ? NineLeadRelayAdmin.getMappingRowTags(row) : [];

			// Save mapping
			NineLeadRelayAdmin.ajax(
				'nine_lead_relay_save_mapping',
				{
					form_id: formId,
					gf_field_id: gfFieldId,
					ghl_field_key: nineNineLeadRelayFieldKey,
					ghl_field_type: nineNineLeadRelayFieldType,
					tag_names: tagNames
				},
				function(response) {
					// Update mapping ID
					row.data('mapping-id', response.mapping_id);

					// Update status
					if (isApplyTag && tagNames.length === 0) {
						statusCell.html(
							'<span class="dashicons dashicons-warning" style="color: #dba617;"></span> Pick tag(s) below'
						);
					} else {
						statusCell.html(
							'<span class="dashicons dashicons-yes-alt" style="color: #46b450;"></span> Mapped'
						);
					}

					// Flash saved indicator on the searchable trigger.
					var $wrapper = select.closest('.nine-lead-relay-searchable-select');
					if ($wrapper.length) {
						var $trigger = $wrapper.find('.nine-lead-relay-ss-trigger');
						$trigger.removeClass('nine-lead-relay-ss-saving').addClass('nine-lead-relay-ss-saved');
						setTimeout(function() { $trigger.removeClass('nine-lead-relay-ss-saved'); }, 1500);
					}
				},
				function(error) {
					// Remove saving state on error.
					var $wrapper = select.closest('.nine-lead-relay-searchable-select');
					if ($wrapper.length) {
						$wrapper.find('.nine-lead-relay-ss-trigger').removeClass('nine-lead-relay-ss-saving');
					}
					NineLeadRelayAdmin.showNotice(error.message, 'error');
				}
			);
		},

		/**
		 * Badge labels for HighLevel field dataTypes (English fallbacks; translated
		 * labels come from nineNineLeadRelayConnect.typeLabels).
		 */
		fieldTypeLabels: {
			TEXT: 'Text',
			LARGE_TEXT: 'Large Text',
			NUMERICAL: 'Number',
			MONETORY: 'Currency',
			PHONE: 'Phone',
			EMAIL: 'Email',
			DATE: 'Date',
			SINGLE_OPTIONS: 'Dropdown',
			RADIO: 'Radio',
			MULTIPLE_OPTIONS: 'Multi-select',
			CHECKBOX: 'Checkbox',
			TEXTBOX_LIST: 'Text List',
			FILE_UPLOAD: 'File',
			tag: 'Tag Action'
		},

		/**
		 * Render type badges and mapping warnings for every mapping row.
		 * Informational only — never affects saving.
		 */
		initMappingTypeInfo: function() {
			$('#nine-lead-relay-mapping-table tbody tr').each(function() {
				NineLeadRelayAdmin.updateMappingTypeInfo($(this));
			});
		},

		/**
		 * Change handler: refresh the row's type badge and warnings.
		 */
		onMappingTypeChange: function() {
			NineLeadRelayAdmin.updateMappingTypeInfo($(this).closest('tr'));
		},

		/**
		 * Normalise a choice/option label for loose comparison: ignores case,
		 * whitespace and straight/curly quote and inch/foot marks.
		 * Mirrors Nine_Lead_Relay_Field_Mapper::normalize_option() — keep in sync.
		 */
		normalizeOption: function(text) {
			var el = document.createElement('textarea');
			el.innerHTML = String(text == null ? '' : text);
			return el.value
				.replace(/["'`\u00B4\u201C\u201D\u201E\u2018\u2019\u201A\u2032\u2033]/g, '')
				.replace(/\s+/g, '')
				.toLowerCase();
		},

		/**
		 * Build the badge + warnings for one mapping row.
		 */
		updateMappingTypeInfo: function($row) {
			var $info = $row.find('.nine-lead-relay-mapping-type-info');
			if (!$info.length) {
				return;
			}

			var $select = $row.find('.nine-lead-relay-field-select');
			var $option = $select.find('option:selected');
			var key = $select.val();

			$info.empty();

			if (!key) {
				return;
			}

			var type = String($option.data('type') || '');
			var gfType = String($row.data('gf-type') || '');
			var gfChoices = $row.data('gf-choices');
			var options = $option.data('options');
			var labels = (window.nineNineLeadRelayConnect && nineNineLeadRelayConnect.typeLabels) || NineLeadRelayAdmin.fieldTypeLabels;
			var label = labels[type] || NineLeadRelayAdmin.fieldTypeLabels[type] || (type ? type.charAt(0) + type.slice(1).toLowerCase().replace(/_/g, ' ') : '');
			var i18n = $.extend({
				multiToSingle: 'This form field allows several choices, but the HighLevel field holds only one. Map it to a multi-select or checkbox field.',
				nineNineLeadRelayFileField: 'HighLevel file fields can\'t be filled through the API, so this value will be skipped. Map file uploads to a HighLevel text field to send the file URL.',
				fileToNonText: 'File uploads should map to a HighLevel text field, which receives the file URL.',
				unmatchedOpts: 'No matching HighLevel option for: %s. These are sent as typed and may not show in HighLevel.'
			}, (window.nineNineLeadRelayConnect && nineNineLeadRelayConnect.i18n) || {});
			var warnings = [];

			if (!Array.isArray(gfChoices)) {
				gfChoices = [];
			}
			if (!Array.isArray(options)) {
				options = null;
			}

			if (label) {
				$info.append($('<span class="nine-lead-relay-type-badge"></span>').addClass('nine-lead-relay-type-' + type.toLowerCase().replace(/_/g, '-')).text(label));
			}

			if (type === 'tag') {
				return;
			}

			var isSingleChoice = type === 'SINGLE_OPTIONS' || type === 'RADIO';
			var isMultiChoice = type === 'MULTIPLE_OPTIONS' || type === 'CHECKBOX';

			if ((gfType === 'checkbox' || gfType === 'multiselect') && isSingleChoice) {
				warnings.push(i18n.multiToSingle);
			}

			if (type === 'FILE_UPLOAD') {
				warnings.push(i18n.nineNineLeadRelayFileField);
			} else if (gfType === 'fileupload' && type !== 'TEXT' && type !== 'LARGE_TEXT') {
				warnings.push(i18n.fileToNonText);
			}

			// Option-match check for choice fields.
			if ((isSingleChoice || isMultiChoice) && options && gfChoices.length && gfType !== 'consent') {
				var normalized = {};
				$.each(options, function(i, opt) {
					normalized[NineLeadRelayAdmin.normalizeOption(opt)] = true;
				});

				var unmatched = [];
				$.each(gfChoices, function(i, choice) {
					var text = choice && choice.text != null ? choice.text : '';
					var value = choice && choice.value != null ? choice.value : '';
					if (!normalized[NineLeadRelayAdmin.normalizeOption(text)] && !normalized[NineLeadRelayAdmin.normalizeOption(value)]) {
						unmatched.push(text || value);
					}
				});

				if (unmatched.length) {
					warnings.push(i18n.unmatchedOpts.replace('%s', unmatched.join(', ')));
				}
			}

			$.each(warnings, function(i, text) {
				$info.append(
					$('<span class="nine-lead-relay-type-warning"></span>')
						.append('<span class="dashicons dashicons-warning"></span>')
						.append($('<span></span>').text(text))
				);
			});
		},

		/**
		 * Save all mappings at once (triggered by the Save button).
		 */
		saveAllMappings: function(e) {
			e.preventDefault();
			var $allBtns = $('.js-nine-lead-relay-save-mappings');
			var formId = $('#current-form-id').val();
			var pending = 0;
			var saved = 0;
			var total = 0;

			// Disable all save buttons and show saving state.
			$allBtns.prop('disabled', true).html('<span class="dashicons dashicons-update nine-lead-relay-spin"></span>');

			$('.nine-lead-relay-field-select').each(function() {
				var $select = $(this);
				var nineNineLeadRelayFieldKey = $select.val();
				var gfFieldId = $select.data('gf-field-id');
				var row = $select.closest('tr');
				var statusCell = row.find('.nine-lead-relay-mapping-status');

				if (!nineNineLeadRelayFieldKey) {
					return; // Skip unmapped fields.
				}

				total++;
				pending++;

				var nineNineLeadRelayFieldType = $select.find('option:selected').data('type') || 'TEXT';
				var tagNames = nineNineLeadRelayFieldKey === 'ghl_apply_tag' ? NineLeadRelayAdmin.getMappingRowTags(row) : [];

				NineLeadRelayAdmin.ajax(
					'nine_lead_relay_save_mapping',
					{
						form_id: formId,
						gf_field_id: gfFieldId,
						ghl_field_key: nineNineLeadRelayFieldKey,
						ghl_field_type: nineNineLeadRelayFieldType,
						tag_names: tagNames
					},
					function(response) {
						row.data('mapping-id', response.mapping_id);
						statusCell.html('<span class="dashicons dashicons-yes-alt" style="color: #46b450;"></span> Mapped');
						saved++;
						pending--;
						if (pending === 0) {
							$allBtns.prop('disabled', false).html('<span class="dashicons dashicons-saved"></span>');
							$allBtns.addClass('nine-lead-relay-btn-saved');
							NineLeadRelayAdmin.showNotice(saved + ' mapping(s) saved.', 'success');
							setTimeout(function() { $allBtns.removeClass('nine-lead-relay-btn-saved'); }, 2000);
						}
					},
					function(error) {
						pending--;
						if (pending === 0) {
							$allBtns.prop('disabled', false).html('<span class="dashicons dashicons-saved"></span>');
							NineLeadRelayAdmin.showNotice('Some mappings failed to save.', 'error');
						}
					}
				);
			});

			if (total === 0) {
				$allBtns.prop('disabled', false).html('<span class="dashicons dashicons-saved"></span>');
				NineLeadRelayAdmin.showNotice('No mappings to save.', 'info');
			}
		},

		/**
		 * Delete field mapping
		 */
		deleteMapping: function(mappingId, row, statusCell) {
			NineLeadRelayAdmin.ajax(
				'nine_lead_relay_delete_mapping',
				{
					mapping_id: mappingId
				},
				function(response) {
					// Update mapping ID
					row.data('mapping-id', '');

					// Update status
					statusCell.html(
						'<span class="dashicons dashicons-minus" style="color: #dba617;"></span> Not Mapped'
					);

					NineLeadRelayAdmin.showNotice(response.message, 'success');
				},
				function(error) {
					NineLeadRelayAdmin.showNotice(error.message, 'error');
				}
			);
		},

		/**
		 * Delete all mappings for a form from overview table
		 */
		deleteFormMappings: function(e) {
			e.preventDefault();

			if (!confirm('Are you sure you want to delete all field mappings for this form? This cannot be undone.')) {
				return;
			}

			var button = $(this);
			var formId = button.data('form-id');

			NineLeadRelayAdmin.showLoading(button);

			NineLeadRelayAdmin.ajax(
				'nine_lead_relay_clear_form_mappings',
				{
					form_id: formId
				},
				function(response) {
					NineLeadRelayAdmin.hideLoading(button);
					NineLeadRelayAdmin.showNotice(response.message, 'success');

					// Reload page to show updated state
					setTimeout(function() {
						window.location.reload();
					}, 1500);
				},
				function(error) {
					NineLeadRelayAdmin.hideLoading(button);
					NineLeadRelayAdmin.showNotice(error.message, 'error');
				}
			);
		},

		/**
		 * Download the current form's mappings (or a full backup) as JSON.
		 */
		exportMappings: function(e) {
			e.preventDefault();

			var button = $(this);
			// data-form-id present and > 0 => per-form export; absent/0 => full backup.
			var formId = parseInt(button.data('form-id'), 10) || 0;

			NineLeadRelayAdmin.ajax(
				'nine_lead_relay_export_mappings',
				{
					form_id: formId
				},
				function(response) {
					var blob = new Blob([response.json], { type: 'application/json' });
					var url = window.URL.createObjectURL(blob);
					var link = document.createElement('a');
					link.href = url;
					link.download = response.filename;
					document.body.appendChild(link);
					link.click();
					document.body.removeChild(link);
					window.URL.revokeObjectURL(url);

					NineLeadRelayAdmin.showNotice('Mappings exported.', 'success');
				},
				function(error) {
					NineLeadRelayAdmin.showNotice(error.message, 'error');
				}
			);
		},

		/**
		 * Open the file picker for a mapping import. The trigger button carries a
		 * data-target selector pointing at its paired hidden file input; when
		 * absent, the nearest sibling input is used.
		 */
		triggerImportPicker: function(e) {
			e.preventDefault();

			var button = $(this);
			var targetSel = button.data('target');
			var $input = targetSel ? $(targetSel) : button.closest('.nine-lead-relay-mapping-actions').find('.js-nine-lead-relay-import-file');

			if (!$input.length) {
				return;
			}

			// Remember the target form for this import on the input element.
			$input.data('form-id', parseInt(button.data('form-id'), 10) || 0);
			$input.val('');
			$input.trigger('click');
		},

		/**
		 * Read the chosen JSON file and send it to the importer.
		 */
		importMappingsFile: function(e) {
			var input = e.target;

			if (!input.files || !input.files.length) {
				return;
			}

			var file = input.files[0];
			var formId = parseInt($(input).data('form-id'), 10) || 0;

			var confirmMsg = formId > 0 ?
				'Importing will replace all current mappings for this form. Continue?' :
				'Importing will replace mappings for every form contained in the backup. Continue?';

			if (!confirm(confirmMsg)) {
				input.value = '';
				return;
			}

			var reader = new FileReader();

			reader.onload = function(ev) {
				NineLeadRelayAdmin.ajax(
					'nine_lead_relay_import_mappings',
					{
						form_id: formId,
						payload: ev.target.result
					},
					function(response) {
						NineLeadRelayAdmin.showNotice(response.message, 'success');
						setTimeout(function() { window.location.reload(); }, 1500);
					},
					function(error) {
						NineLeadRelayAdmin.showNotice(error.message, 'error');
					}
				);
			};

			reader.onerror = function() {
				NineLeadRelayAdmin.showNotice('Could not read the selected file.', 'error');
			};

			reader.readAsText(file);
			input.value = '';
		},

		/**
		 * Apply suggested field matches
		 */
		applySuggestions: function(e) {
			e.preventDefault();

			if (!confirm('Apply all suggested field mappings? This will overwrite existing mappings.')) {
				return;
			}

			var appliedCount = 0;

			$('.nine-lead-relay-field-select option[data-suggested="true"]').each(function() {
				var option = $(this);
				var select = option.closest('select');

				// Only apply if not already mapped
				if (!select.val()) {
					select.val(option.val()).trigger('change');
					appliedCount++;

					// Update searchable select trigger text.
					var $wrapper = select.closest('.nine-lead-relay-searchable-select');
					if ($wrapper.length) {
						$wrapper.find('.nine-lead-relay-ss-trigger-text').text(option.text().trim());
						$wrapper.find('.nine-lead-relay-ss-item').removeClass('nine-lead-relay-ss-selected');
						$wrapper.find('.nine-lead-relay-ss-item[data-value="' + option.val() + '"]').addClass('nine-lead-relay-ss-selected');
					}
				}
			});

			if (appliedCount > 0) {
				NineLeadRelayAdmin.showNotice('Applied ' + appliedCount + ' suggested mapping(s).', 'success');
			} else {
				NineLeadRelayAdmin.showNotice('No suggestions to apply.', 'info');
			}
		},

		/**
		 * Clear all form mappings
		 */
		clearMappings: function(e) {
			e.preventDefault();

			if (!confirm('Are you sure you want to clear all field mappings for this form? This cannot be undone.')) {
				return;
			}

			var button = $(this);
			var formId = $('#current-form-id').val();

			NineLeadRelayAdmin.showLoading(button);

			NineLeadRelayAdmin.ajax(
				'nine_lead_relay_clear_form_mappings',
				{
					form_id: formId
				},
				function(response) {
					NineLeadRelayAdmin.hideLoading(button);
					NineLeadRelayAdmin.showNotice(response.message, 'success');

					// Reload page to show cleared state
					setTimeout(function() {
						window.location.reload();
					}, 1500);
				},
				function(error) {
					NineLeadRelayAdmin.hideLoading(button);
					NineLeadRelayAdmin.showNotice(error.message, 'error');
				}
			);
		},

		/**
		 * Toggle form integration enabled status
		 */
		toggleForm: function(e) {
			var checkbox = $(this);

			// Skip if this is an opportunity toggle — handled separately.
			var id = checkbox.attr('id') || '';
			if (id === 'nine-lead-relay-create-opportunity-toggle') {
				return;
			}

			var formId = checkbox.data('form-id');
			var enabled = checkbox.is(':checked');
			var wrapper = checkbox.closest('.nine-lead-relay-toggle-wrapper');
			var label = wrapper.find('.nine-lead-relay-toggle-label');

			NineLeadRelayAdmin.ajax(
				'nine_lead_relay_toggle_form',
				{
					form_id: formId,
					enabled: enabled
				},
				function(response) {
					// Update label text
					label.text(response.status_text);
					NineLeadRelayAdmin.showNotice(response.message, 'success');
				},
				function(error) {
					// Revert checkbox on error
					checkbox.prop('checked', !enabled);
					NineLeadRelayAdmin.showNotice(error.message, 'error');
				}
			);
		},

		/**
		 * Close mapping editor
		 */
		closeMapping: function(e) {
			e.preventDefault();
			// Redirect to field mapping page without form_id parameter
			window.location.href = window.location.pathname + '?page=nine-lead-relay';
		},

		/**
		 * Pipelines data cache
		 */
		pipelinesData: null,

		/**
		 * Load opportunity settings for current form
		 */
		loadOpportunitySettings: function() {
			var formId = $('#current-form-id').val();
			if (!formId) return;

			NineLeadRelayAdmin.ajax(
				'nine_lead_relay_get_opportunity_settings',
				{ form_id: formId },
				function(response) {
					var settings = response.settings;
					if (settings.create_opportunity) {
						$('#nine-lead-relay-create-opportunity-toggle').prop('checked', true);
						$('#nine-lead-relay-opportunity-toggle-label').text('Enabled');
						$('#nine-lead-relay-opportunity-fields').removeClass('nine-lead-relay-hidden');
						NineLeadRelayAdmin.loadPipelines(settings.pipeline_id, settings.pipeline_stage_id);
					}
				}
			);
		},

		/**
		 * Toggle opportunity creation
		 */
		toggleOpportunity: function() {
			var enabled = $(this).is(':checked');
			var label = $('#nine-lead-relay-opportunity-toggle-label');

			if (enabled) {
				label.text('Enabled');
				$('#nine-lead-relay-opportunity-fields').removeClass('nine-lead-relay-hidden');
				NineLeadRelayAdmin.loadPipelines();
			} else {
				label.text('Disabled');
				$('#nine-lead-relay-opportunity-fields').addClass('nine-lead-relay-hidden');
			}
		},

		/**
		 * Load pipelines from HighLevel API.
		 *
		 * @param {string}  selectedPipelineId  Pre-selected pipeline ID.
		 * @param {string}  selectedStageId     Pre-selected stage ID.
		 * @param {string}  prefix              Element ID prefix (default '' = form mapping).
		 */
		loadPipelines: function(selectedPipelineId, selectedStageId, prefix) {
			prefix = prefix || '';
			var spinner = $('#nine-lead-relay-' + prefix + 'pipeline-spinner');

			spinner.removeClass('nine-lead-relay-hidden');

			// Use JS-cached data if available.
			if (NineLeadRelayAdmin.pipelinesData) {
				NineLeadRelayAdmin.populatePipelines(NineLeadRelayAdmin.pipelinesData, selectedPipelineId, selectedStageId, prefix);
				spinner.addClass('nine-lead-relay-hidden');
				return;
			}

			NineLeadRelayAdmin.ajax(
				'nine_lead_relay_get_pipelines',
				{},
				function(response) {
					spinner.addClass('nine-lead-relay-hidden');
					NineLeadRelayAdmin.pipelinesData = response.pipelines;
					NineLeadRelayAdmin.populatePipelines(response.pipelines, selectedPipelineId, selectedStageId, prefix);
				},
				function(error) {
					spinner.addClass('nine-lead-relay-hidden');
					NineLeadRelayAdmin.showNotice(error.message || 'Failed to load pipelines.', 'error');
				}
			);
		},

		/**
		 * Populate pipeline dropdown.
		 */
		populatePipelines: function(pipelines, selectedPipelineId, selectedStageId, prefix) {
			prefix = prefix || '';
			var select = $('#nine-lead-relay-' + prefix + 'pipeline-select');
			select.find('option:not(:first)').remove();

			if (!pipelines || !pipelines.length) {
				select.append('<option value="" disabled>No pipelines found</option>');
				NineLeadRelayAdmin.rebuildSearchableSelect(select);
				return;
			}

			pipelines.forEach(function(pipeline) {
				var option = $('<option></option>')
					.val(pipeline.id)
					.text(pipeline.name);

				if (selectedPipelineId && pipeline.id === selectedPipelineId) {
					option.prop('selected', true);
				}

				select.append(option);
			});

			NineLeadRelayAdmin.rebuildSearchableSelect(select);

			// If a pipeline was pre-selected, populate stages.
			if (selectedPipelineId) {
				NineLeadRelayAdmin.populateStages(selectedPipelineId, selectedStageId, prefix);
			}
		},

		/**
		 * Handle pipeline selection change (form mapping).
		 */
		onPipelineChange: function() {
			var pipelineId = $(this).val();
			NineLeadRelayAdmin.populateStages(pipelineId, null, '');
		},

		/**
		 * Populate stages dropdown based on selected pipeline.
		 */
		populateStages: function(pipelineId, selectedStageId, prefix) {
			prefix = prefix || '';
			var select = $('#nine-lead-relay-' + prefix + 'stage-select');
			select.find('option:not(:first)').remove();

			if (!pipelineId || !NineLeadRelayAdmin.pipelinesData) {
				select.prop('disabled', true);
				NineLeadRelayAdmin.rebuildSearchableSelect(select);
				return;
			}

			var pipeline = NineLeadRelayAdmin.pipelinesData.find(function(p) {
				return p.id === pipelineId;
			});

			if (!pipeline || !pipeline.stages || !pipeline.stages.length) {
				select.prop('disabled', true);
				NineLeadRelayAdmin.rebuildSearchableSelect(select);
				return;
			}

			pipeline.stages.forEach(function(stage) {
				var option = $('<option></option>')
					.val(stage.id)
					.text(stage.name);

				if (selectedStageId && stage.id === selectedStageId) {
					option.prop('selected', true);
				}

				select.append(option);
			});

			select.prop('disabled', false);
			NineLeadRelayAdmin.rebuildSearchableSelect(select);
		},

		/**
		 * Save opportunity settings
		 */
		saveOpportunitySettings: function(e) {
			e.preventDefault();
			var button = $(this);
			var formId = $('#current-form-id').val();
			var enabled = $('#nine-lead-relay-create-opportunity-toggle').is(':checked') ? 1 : 0;
			var pipelineId = $('#nine-lead-relay-pipeline-select').val();
			var stageId = $('#nine-lead-relay-stage-select').val();

			NineLeadRelayAdmin.showLoading(button);

			NineLeadRelayAdmin.ajax(
				'nine_lead_relay_save_opportunity_settings',
				{
					form_id: formId,
					create_opportunity: enabled,
					pipeline_id: pipelineId || '',
					pipeline_stage_id: stageId || ''
				},
				function(response) {
					NineLeadRelayAdmin.hideLoading(button);
					NineLeadRelayAdmin.showNotice(response.message, 'success');
				},
				function(error) {
					NineLeadRelayAdmin.hideLoading(button);
					NineLeadRelayAdmin.showNotice(error.message, 'error');
				}
			);
		},

		/**
		 * Location tags cache (null = not fetched yet) and selected tag names.
		 */
		locationTagsData: null,
		selectedTags: [],

		/**
		 * Load saved tag settings for current form.
		 */
		loadTagsSettings: function() {
			var formId = $('#current-form-id').val();
			if (!formId) return;

			NineLeadRelayAdmin.ajax(
				'nine_lead_relay_get_form_tags',
				{ form_id: formId },
				function(response) {
					NineLeadRelayAdmin.selectedTags = response.tags || [];
					NineLeadRelayAdmin.renderTagChips();
					NineLeadRelayAdmin.loadLocationTags();
				}
			);
		},

		/**
		 * Fetch available tags from HighLevel (cached). Failure is non-fatal:
		 * the input still works as free-text tag entry.
		 */
		loadLocationTags: function() {
			if (NineLeadRelayAdmin.locationTagsData !== null) return;

			var spinner = $('#nine-lead-relay-tags-spinner');
			spinner.removeClass('nine-lead-relay-hidden');

			NineLeadRelayAdmin.ajax(
				'nine_lead_relay_get_location_tags',
				{},
				function(response) {
					spinner.addClass('nine-lead-relay-hidden');
					NineLeadRelayAdmin.locationTagsData = response.tags || [];
				},
				function(error) {
					spinner.addClass('nine-lead-relay-hidden');
					NineLeadRelayAdmin.locationTagsData = [];

					var serverMsg = (error && error.message) ? error.message : '';
					var notice;

					if (/scope|not authorized/i.test(serverMsg)) {
						notice = 'Your existing GoHighLevel tags couldn\'t be loaded because the Private Integration is missing the "View Tags" scope. You can still type tag names below and they\'ll be applied on submission — but enable "View Tags" in GoHighLevel to pick from existing tags.';
					} else {
						notice = 'Your existing GoHighLevel tags couldn\'t be loaded' + (serverMsg ? ' (' + serverMsg + ')' : '') + '. You can still type tag names below and they\'ll be applied on submission.';
					}

					$('#nine-lead-relay-tags-load-error').removeClass('nine-lead-relay-hidden').find('p').text(notice);
				}
			);
		},

		/**
		 * Render selected tags as removable chips.
		 */
		renderTagChips: function() {
			var container = $('#nine-lead-relay-tags-chips');
			container.empty();

			NineLeadRelayAdmin.selectedTags.forEach(function(tag) {
				var chip = $('<span class="nine-lead-relay-tag-chip"></span>').text(tag);
				var remove = $('<button type="button" class="nine-lead-relay-tag-chip-remove" aria-label="Remove tag">&times;</button>');
				chip.append(remove);
				container.append(chip);
			});
		},

		/**
		 * Check if a tag is already selected (case-insensitive).
		 */
		isTagSelected: function(name) {
			var lower = name.toLowerCase();
			return NineLeadRelayAdmin.selectedTags.some(function(t) {
				return t.toLowerCase() === lower;
			});
		},

		/**
		 * Add a tag and refresh the chips.
		 */
		addTag: function(name) {
			name = String(name || '').trim();
			if (!name || NineLeadRelayAdmin.isTagSelected(name)) return;

			NineLeadRelayAdmin.selectedTags.push(name);
			NineLeadRelayAdmin.renderTagChips();
			$('#nine-lead-relay-tags-input').val('');
		},

		/**
		 * Build the suggestions dropdown from the current query.
		 */
		onTagsInput: function() {
			var rawQuery = String($(this).val()).trim();
			var query = rawQuery.toLowerCase();
			var dropdown = $('#nine-lead-relay-tags-dropdown');
			dropdown.empty();

			var available = (NineLeadRelayAdmin.locationTagsData || []).filter(function(tag) {
				var name = tag.name || '';
				return name &&
					!NineLeadRelayAdmin.isTagSelected(name) &&
					(!query || name.toLowerCase().indexOf(query) !== -1);
			});

			available.forEach(function(tag) {
				dropdown.append(
					$('<div class="nine-lead-relay-tags-option"></div>').text(tag.name).attr('data-name', tag.name)
				);
			});

			var exactMatch = (NineLeadRelayAdmin.locationTagsData || []).some(function(tag) {
				return (tag.name || '').toLowerCase() === query;
			});

			if (rawQuery && !exactMatch && !NineLeadRelayAdmin.isTagSelected(rawQuery)) {
				dropdown.append(
					$('<div class="nine-lead-relay-tags-option nine-lead-relay-tags-option-new"></div>')
						.text('Add "' + rawQuery + '" as new tag')
						.attr('data-name', rawQuery)
				);
			}

			dropdown.toggleClass('nine-lead-relay-hidden', dropdown.children().length === 0);
		},

		/**
		 * Select a tag from the dropdown.
		 */
		onTagOptionClick: function(e) {
			e.stopPropagation();
			NineLeadRelayAdmin.addTag($(this).attr('data-name'));
			$('#nine-lead-relay-tags-dropdown').addClass('nine-lead-relay-hidden');
			$('#nine-lead-relay-tags-input').trigger('focus');
		},

		/**
		 * Enter adds the typed tag.
		 */
		onTagsKeydown: function(e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				NineLeadRelayAdmin.addTag($(this).val());
				$('#nine-lead-relay-tags-dropdown').addClass('nine-lead-relay-hidden');
			}
		},

		/**
		 * Remove a chip.
		 */
		onTagChipRemove: function() {
			var index = $(this).closest('.nine-lead-relay-tag-chip').index();
			NineLeadRelayAdmin.selectedTags.splice(index, 1);
			NineLeadRelayAdmin.renderTagChips();
		},

		/**
		 * Save tag settings.
		 */
		saveTagsSettings: function(e) {
			e.preventDefault();
			var button = $(this);
			var formId = $('#current-form-id').val();

			NineLeadRelayAdmin.showLoading(button);

			NineLeadRelayAdmin.ajax(
				'nine_lead_relay_save_form_tags',
				{
					form_id: formId,
					tags: NineLeadRelayAdmin.selectedTags
				},
				function(response) {
					NineLeadRelayAdmin.hideLoading(button);
					NineLeadRelayAdmin.showNotice(response.message, 'success');
				},
				function(error) {
					NineLeadRelayAdmin.hideLoading(button);
					NineLeadRelayAdmin.showNotice(error.message, 'error');
				}
			);
		},

		/**
		 * Read the tag names from a mapping row's chips.
		 */
		getMappingRowTags: function(row) {
			return row.find('.js-mapping-tag-chips .nine-lead-relay-tag-chip').map(function() {
				return $(this).attr('data-name');
			}).get();
		},

		/**
		 * Add a tag chip to a mapping row's picker and save the mapping.
		 */
		addMappingTag: function($picker, name) {
			name = String(name || '').trim();
			if (!name) return;

			var row = $picker.closest('tr');
			var exists = NineLeadRelayAdmin.getMappingRowTags(row).some(function(t) {
				return t.toLowerCase() === name.toLowerCase();
			});
			if (exists) return;

			var chip = $('<span class="nine-lead-relay-tag-chip"></span>').text(name).attr('data-name', name);
			chip.append('<button type="button" class="nine-lead-relay-tag-chip-remove" aria-label="Remove tag">&times;</button>');
			$picker.find('.js-mapping-tag-chips').append(chip);
			$picker.find('.js-mapping-tag-input').val('');
			$picker.find('.js-mapping-tag-dropdown').addClass('nine-lead-relay-hidden');

			// Persist via the row's normal auto-save path.
			row.find('.nine-lead-relay-field-select').trigger('change');
		},

		/**
		 * Build the suggestions dropdown for a mapping row's tag input.
		 */
		onMappingTagInput: function() {
			var $input = $(this);
			var $picker = $input.closest('.nine-lead-relay-mapping-tag-picker');
			var row = $picker.closest('tr');
			var rawQuery = String($input.val()).trim();
			var query = rawQuery.toLowerCase();
			var dropdown = $picker.find('.js-mapping-tag-dropdown');
			dropdown.empty();

			var selected = NineLeadRelayAdmin.getMappingRowTags(row).map(function(t) {
				return t.toLowerCase();
			});

			var available = (NineLeadRelayAdmin.locationTagsData || []).filter(function(tag) {
				var name = tag.name || '';
				return name &&
					selected.indexOf(name.toLowerCase()) === -1 &&
					(!query || name.toLowerCase().indexOf(query) !== -1);
			});

			available.forEach(function(tag) {
				dropdown.append(
					$('<div class="nine-lead-relay-tags-option"></div>').text(tag.name).attr('data-name', tag.name)
				);
			});

			var exactMatch = (NineLeadRelayAdmin.locationTagsData || []).some(function(tag) {
				return (tag.name || '').toLowerCase() === query;
			});

			if (rawQuery && !exactMatch && selected.indexOf(query) === -1) {
				dropdown.append(
					$('<div class="nine-lead-relay-tags-option nine-lead-relay-tags-option-new"></div>')
						.text('Add "' + rawQuery + '" as new tag')
						.attr('data-name', rawQuery)
				);
			}

			dropdown.toggleClass('nine-lead-relay-hidden', dropdown.children().length === 0);
		},

		/**
		 * Select a tag from a mapping row's dropdown.
		 */
		onMappingTagOptionClick: function(e) {
			e.stopPropagation();
			var $picker = $(this).closest('.nine-lead-relay-mapping-tag-picker');
			NineLeadRelayAdmin.addMappingTag($picker, $(this).attr('data-name'));
			$picker.find('.js-mapping-tag-input').trigger('focus');
		},

		/**
		 * Enter adds the typed tag in a mapping row's picker.
		 */
		onMappingTagKeydown: function(e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				var $picker = $(this).closest('.nine-lead-relay-mapping-tag-picker');
				NineLeadRelayAdmin.addMappingTag($picker, $(this).val());
			}
		},

		/**
		 * Remove a chip from a mapping row's picker and save the mapping.
		 */
		onMappingTagChipRemove: function() {
			var row = $(this).closest('tr');
			$(this).closest('.nine-lead-relay-tag-chip').remove();
			row.find('.nine-lead-relay-field-select').trigger('change');
		},

		/**
		 * Show loading spinner
		 */
		showLoading: function(button) {
			if (button.find('.nine-lead-relay-spinner').length === 0) {
				button.append('<span class="nine-lead-relay-spinner"></span>');
			}
			button.prop('disabled', true);
		},

		/**
		 * Hide loading spinner
		 */
		hideLoading: function(button) {
			button.find('.nine-lead-relay-spinner').remove();
			button.prop('disabled', false);
		},

		/**
		 * Show centered toast message.
		 */
		showNotice: function(message, type) {
			type = type || 'info';

			// Remove any existing toast.
			$('.nine-lead-relay-toast').remove();

			var icon = type === 'success' ? 'dashicons-yes-alt' :
					   type === 'error'   ? 'dashicons-dismiss' :
					   'dashicons-info';

			// Messages can include text from the server or CRM, so insert them as text.
			var toast = $('<div></div>').addClass('nine-lead-relay-toast nine-lead-relay-toast-' + type)
				.append($('<span></span>').addClass('dashicons ' + icon))
				.append($('<span></span>').text(message));

			$('body').append(toast);

			// Trigger reflow then show.
			toast[0].offsetHeight; // eslint-disable-line no-unused-expressions
			toast.addClass('nine-lead-relay-toast-visible');

			// Auto-dismiss after 3 seconds.
			setTimeout(function() {
				toast.removeClass('nine-lead-relay-toast-visible');
				setTimeout(function() { toast.remove(); }, 300);
			}, 3000);
		},

		/**
		 * Make AJAX request
		 */
		ajax: function(action, data, successCallback, errorCallback) {
			data = data || {};
			data.action = action;
			data.nonce = nineNineLeadRelayConnect.nonce;

			$.ajax({
				url: nineNineLeadRelayConnect.ajaxUrl,
				type: 'POST',
				data: data,
				success: function(response) {
					if (response.success) {
						if (typeof successCallback === 'function') {
							successCallback(response.data);
						}
					} else {
						if (typeof errorCallback === 'function') {
							errorCallback(response.data);
						} else {
							NineLeadRelayAdmin.showNotice(response.data.message || 'An error occurred', 'error');
						}
					}
				},
				error: function(xhr, status, error) {
					if (typeof errorCallback === 'function') {
						errorCallback({ message: error });
					} else {
						NineLeadRelayAdmin.showNotice('AJAX request failed: ' + error, 'error');
					}
				}
			});
		}
	};

	/**
	 * Logs page: show/hide the request and response details for a row.
	 */
	function bindLogDetailsToggles() {
		var i18n = (window.nineNineLeadRelayConnect && nineNineLeadRelayConnect.i18n) || {};

		$(document).on('click', '.nine-lead-relay-log-details-toggle', function(e) {
			e.preventDefault();
			var row = document.getElementById('nine-lead-relay-log-details-' + this.getAttribute('data-log-id'));
			if (!row) { return; }
			var isHidden = row.style.display === 'none' || row.style.display === '';
			row.style.display = isHidden ? 'table-row' : 'none';
			$(this).find('.dashicons')
				.toggleClass('dashicons-visibility', !isHidden)
				.toggleClass('dashicons-hidden', isHidden);
			$(this).find('.nine-lead-relay-log-details-label').text(isHidden ? (i18n.logsHide || 'Hide') : (i18n.logsView || 'View'));
		});
	}

	/**
	 * Settings page: "Clear All Logs" button.
	 */
	function bindClearLogs() {
		var $btn = $('#nine-lead-relay-clear-logs-btn');
		if (!$btn.length) { return; }
		var i18n = (window.nineNineLeadRelayConnect && nineNineLeadRelayConnect.i18n) || {};
		var $status = $('#nine-lead-relay-clear-logs-status');

		$btn.on('click', function() {
			if (!window.confirm(i18n.clearLogsConfirm)) {
				return;
			}
			$btn.prop('disabled', true);
			$status.text(i18n.clearingLogs).css('color', '#50575e');

			$.post(nineNineLeadRelayConnect.ajaxUrl, { action: 'nine_lead_relay_clear_logs', nonce: nineNineLeadRelayConnect.nonce })
				.done(function(res) {
					if (res && res.success) {
						$status.text((res.data && res.data.message) || i18n.logsCleared).css('color', '#46b450');
						setTimeout(function() { window.location.reload(); }, 800);
					} else {
						$btn.prop('disabled', false);
						$status.text((res && res.data && res.data.message) || i18n.clearLogsFailed).css('color', '#dc3232');
					}
				})
				.fail(function() {
					$btn.prop('disabled', false);
					$status.text(i18n.networkError).css('color', '#dc3232');
				});
		});
	}

	/**
	 * Document ready
	 */
	$(document).ready(function() {
		NineLeadRelayAdmin.init();
		bindLogDetailsToggles();
		bindClearLogs();
	});

	// Expose to global scope for use in other scripts
	window.NineLeadRelayAdmin = NineLeadRelayAdmin;

})(jQuery);
