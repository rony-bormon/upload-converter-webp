/**
 * Media Library (list view): converts over AJAX and reports the result in the
 * plugin notification, with each file's name and size change.
 */
/* global jQuery, upload_converter_webp_list */
jQuery(function ($) {
	var i18n = upload_converter_webp_list.i18n;
	var toast = window.uploadConverterWebpToast;
	var ACTION = 'upload_converter_webp_convert_webp';
	var busy = false;

	function format(str) {
		var args = Array.prototype.slice.call(arguments, 1);
		var i = 0;
		return str.replace(/%(\d\$)?[sd]/g, function () {
			return args[i++];
		});
	}

	// Put "Convert to WebP" right after "Delete permanently" in the bulk menus.
	$('select[name="action"], select[name="action2"]').each(function () {
		var $convert = $(this).find('option[value="' + ACTION + '"]');
		var $delete = $(this).find('option[value="delete"]');
		if ($convert.length && $delete.length) {
			$delete.after($convert.detach());
		}
	});

	var $list = $('#the-list');
	if (!$list.length) {
		return; // Grid mode.
	}

	function rowFileName($row) {
		var $p = $row.find('.filename').first().clone();
		$p.find('.screen-reader-text').remove();
		return $.trim($p.text()) || $.trim($row.find('.column-title strong a').first().text());
	}

	/**
	 * Convert one row. Resolves with a toast list item.
	 */
	function convertRow($row) {
		var id = $row.find('.upload-converter-webp-convert-single').data('id');
		var name = rowFileName($row);
		var $link = $row.find('.upload-converter-webp-convert-single');
		var deferred = $.Deferred();

		$link.text(i18n.working);

		$.post(upload_converter_webp_list.ajaxurl, {
			action: 'upload_converter_webp_convert_single',
			id: id,
			nonce: upload_converter_webp_list.nonce
		}).always(function (res, status) {
			var item = toast.result('success' === status ? res : (res && res.responseJSON), name);

			if (item.ok) {
				var data = item.data;

				// Show the new file in the row.
				var $p = $row.find('.filename').first();
				var $sr = $p.find('.screen-reader-text').detach();
				$p.text(' ' + data.file).prepend($sr);
				if (data.thumb) {
					$row.find('.media-icon img').attr('src', data.thumb).removeAttr('srcset sizes');
				}
				$link.replaceWith($('<span class="upload-converter-webp-list-done"/>').text(i18n.converted));
			} else if (item.skipped) {
				$link.replaceWith($('<span class="upload-converter-webp-list-kept"/>').text(i18n.kept).attr('title', item.error));
			} else {
				$link.text(i18n.convert);
			}

			deferred.resolve(item);
		});

		return deferred.promise();
	}

	function clearSelection() {
		$list.find('input[name="media[]"]').prop('checked', false);
		$('#cb-select-all-1, #cb-select-all-2').prop('checked', false);
		$('select[name="action"], select[name="action2"]').val('-1');
	}

	/* Single row link ----------------------------------------------------- */

	$list.on('click', '.upload-converter-webp-convert-single', function (e) {
		e.preventDefault();
		if (busy) {
			return;
		}
		busy = true;
		convertRow($(this).closest('tr')).done(function (item) {
			busy = false;
			var s = toast.summary([item]);
			toast(s.message, s.type, [item]);
		});
	});

	/* Bulk action --------------------------------------------------------- */

	$('#doaction, #doaction2').on('click', function (e) {
		var $button = $(this);
		var $select = 'doaction' === this.id ? $('#bulk-action-selector-top') : $('#bulk-action-selector-bottom');

		if (ACTION !== $select.val()) {
			return; // Some other bulk action: let WordPress handle it.
		}
		e.preventDefault();

		if (busy) {
			return;
		}

		var $checked = $list.find('input[name="media[]"]:checked');
		var $rows = $checked.closest('tr').filter(function () {
			return $(this).find('.upload-converter-webp-convert-single').length > 0;
		});
		var skipped = $checked.length - $rows.length;

		if (!$checked.length) {
			return;
		}
		if (!$rows.length) {
			clearSelection();
			toast(i18n.nothingToConvert, 'warning');
			return;
		}

		var label = $button.val();
		var results = [];
		busy = true;
		$('#doaction, #doaction2').prop('disabled', true);

		function next(index) {
			if (index >= $rows.length) {
				busy = false;
				$('#doaction, #doaction2').prop('disabled', false).val(label);
				clearSelection();
				var s = toast.summary(results, skipped);
				toast(s.message, s.type, results);
				return;
			}

			$button.val(format(i18n.progress, index + 1, $rows.length));
			convertRow($rows.eq(index)).done(function (item) {
				results.push(item);
				next(index + 1);
			});
		}

		next(0);
	});
});
