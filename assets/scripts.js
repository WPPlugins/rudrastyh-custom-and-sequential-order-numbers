jQuery(function ($) {
	'use strict';

	var $table = $('#cson-rules-table');
	var $rows = $table.find('tbody');
	var template = document.getElementById('cson-rule-template');
	var nextIndex = 0;

	if (!$table.length || !template) {
		return;
	}

	$rows.find('.cson-rule-row').each(function () {
		var index = parseInt($(this).attr('data-index'), 10);
		if (!isNaN(index) && index >= nextIndex) {
			nextIndex = index + 1;
		}
		updateValueGroups($(this));
	});
	$(document.body).trigger('wc-enhanced-select-init');
	initializeEnhancedSelects($rows);

	function updateValueGroups($row) {
		var condition = $row.find('.cson-rule-condition').val();

		$row.find('.cson-rule-value-group').each(function () {
			var $group = $(this);
			var active = $group.attr('data-condition') === condition;
			$group.prop('hidden', !active);
			var $select = $group.find('select');
			$select.prop('disabled', !active);
			if (active && $select.attr('data-cson-enhanced') === 'yes') {
				$select.addClass('wc-enhanced-select');
			}
		});
	}

	function initializeEnhancedSelects($context) {
		$context.find('.cson-rule-value-group:not([hidden]) select.wc-enhanced-select').each(function () {
			var $select = $(this);
			if (!$select.hasClass('enhanced') && $.fn.selectWoo) {
				$select.selectWoo({
					minimumResultsForSearch: 10,
					allowClear: !!$select.data('allow_clear'),
					placeholder: $select.data('placeholder'),
				}).addClass('enhanced');
			}
		});
	}

	function updateEmptyMessage() {
		$('.cson-rules-empty').prop('hidden', $rows.find('.cson-rule-row').length > 0);
	}

	$('#cson-add-rule').on('click', function () {
		var rowContent = template.content.cloneNode(true);
		var $newRow = $(rowContent).find('.cson-rule-row');

		$newRow.attr('data-index', nextIndex);
		$newRow.find('[name], [id], [for]').each(function () {
			var $element = $(this);
			['name', 'id', 'for'].forEach(function (attribute) {
				var value = $element.attr(attribute);
				if (value) {
					$element.attr(attribute, value.replace(/__index__/g, nextIndex));
				}
			});
		});

		$rows.append(rowContent);
		nextIndex++;
		updateValueGroups($rows.find('.cson-rule-row').last());
		$(document.body).trigger('wc-enhanced-select-init');
		initializeEnhancedSelects($rows.find('.cson-rule-row').last());
		updateEmptyMessage();
	});

	$table.on('change', '.cson-rule-condition', function () {
		updateValueGroups($(this).closest('.cson-rule-row'));
		$(document.body).trigger('wc-enhanced-select-init');
		initializeEnhancedSelects($(this).closest('.cson-rule-row'));
	});

	$table.on('click', '.cson-remove-rule', function () {
		$(this).closest('.cson-rule-row').remove();
		updateEmptyMessage();
	});

	updateEmptyMessage();
});
