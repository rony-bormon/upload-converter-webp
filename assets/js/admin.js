/* global jQuery, upload_converter_webp_ajax */
jQuery(function ($) {
	var i18n = upload_converter_webp_ajax.i18n;
	var $grid = $('#upload-converter-webp-selector');
	var $convertBtn = $('#upload-converter-webp-convert-selected');
	var $selectAll = $('#upload-converter-webp-select-all');
	var $count = $('#upload-converter-webp-selected-count');
	var busy = false;

	function format(str) {
		var args = Array.prototype.slice.call(arguments, 1);
		var i = 0;
		return str.replace(/%(\d\$)?[sd]/g, function () {
			return args[i++];
		});
	}

	var toast = window.uploadConverterWebpToast;

	/* Settings: save instantly when a switch is toggled ------------------- */

	function paintSetting($input) {
		var $row = $input.closest('.upload-converter-webp-setting');
		var $hint = $row.find('.upload-converter-webp-setting__hint');
		var on = $input.prop('checked');
		$row.toggleClass('is-on', on);
		$hint.text($hint.data(on ? 'on' : 'off'));
	}

	$('.upload-converter-webp-settings').on('change', '.upload-converter-webp-switch__input', function () {
		var $input = $(this);
		var on = $input.prop('checked');
		var $row = $input.closest('.upload-converter-webp-setting');

		paintSetting($input);
		$row.addClass('is-saving');
		$input.prop('disabled', true);

		$.post(upload_converter_webp_ajax.ajaxurl, {
			action: 'upload_converter_webp_save_setting',
			option: $input.data('option'),
			value: on ? '1' : '0',
			nonce: upload_converter_webp_ajax.nonce
		}).done(function (res) {
			if (res && res.success) {
				toast(res.data.message, on ? 'success' : 'warning');
			} else {
				$input.prop('checked', !on);
				paintSetting($input);
				toast((res && res.data) ? res.data : i18n.saveError, 'error');
			}
		}).fail(function () {
			$input.prop('checked', !on);
			paintSetting($input);
			toast(i18n.saveError, 'error');
		}).always(function () {
			$row.removeClass('is-saving');
			$input.prop('disabled', false).trigger('focus');
		});
	});

	/* Selection ------------------------------------------------------------ */

	function selectable() {
		return $grid.find('.upload-converter-webp-item:not(.is-done) input[type=checkbox]');
	}

	function updateSelection() {
		var $all = selectable();
		var n = $all.filter(':checked').length;

		$grid.find('.upload-converter-webp-item').each(function () {
			$(this).toggleClass('is-selected', $(this).find('input[type=checkbox]').prop('checked'));
		});

		$count.text(n ? format(i18n.selected, n) : '');
		$convertBtn.prop('disabled', busy || !n);
		$selectAll.prop('checked', $all.length > 0 && n === $all.length)
			.prop('indeterminate', n > 0 && n < $all.length);
	}

	$grid.on('change', 'input[type=checkbox]', updateSelection);

	// Click anywhere on a card toggles it.
	$grid.on('click', '.upload-converter-webp-item', function (e) {
		if (busy || $(this).hasClass('is-done') || $(e.target).closest('input, label, button').length) {
			return;
		}
		var $cb = $(this).find('input[type=checkbox]');
		$cb.prop('checked', !$cb.prop('checked')).trigger('change');
	});

	$selectAll.on('change', function () {
		selectable().prop('checked', this.checked);
		updateSelection();
	});

	updateSelection();

	/* Stats ---------------------------------------------------------------- */

	// A number can be shown twice (stat card and tab), so read the first.
	function readStat(name) {
		return parseInt(($('[data-stat=' + name + ']').first().text() || '0').replace(/\D/g, ''), 10) || 0;
	}

	function writeStat(name, value) {
		$('[data-stat=' + name + ']').text(Math.max(0, value).toLocaleString());
	}

	function paintPercent() {
		var pending = readStat('pending');
		var webp = readStat('webp');
		var total = pending + webp;
		var percent = total ? Math.round(webp / total * 100) : 0;

		$('[data-stat=percent]').text(percent);
		$('.upload-converter-webp-stat--progress .upload-converter-webp-meter > span').css('width', percent + '%');
	}

	function bumpStats(converted) {
		writeStat('pending', readStat('pending') - 1);
		if (converted) {
			writeStat('webp', readStat('webp') + 1);
		}
		paintPercent();
	}

	/* Batch convert -------------------------------------------------------- */

	var $progress = $('#upload-converter-webp-progress');
	var $bar = $('#upload-converter-webp-progress-bar');
	var $text = $('#upload-converter-webp-progress-text');
	var $log = $('#upload-converter-webp-log');

	$('#upload-converter-webp-log-toggle').on('click', function () {
		var open = $log.prop('hidden');
		$log.prop('hidden', !open);
		$(this).attr('aria-expanded', open).text(open ? i18n.hideDetails : i18n.showDetails);
	});

	function log(message, type) {
		$('<li/>').addClass(type ? 'is-' + type : '').text(message).appendTo($log);
		$log.scrollTop($log[0].scrollHeight);
	}

	/**
	 * Show "before → after  ·  60% smaller" inside an element.
	 */
	function renderSavings($el, data) {
		var $badge = $('<span class="upload-converter-webp-saving"/>').text(data.change)
			.toggleClass('is-larger', data.percent < 0);
		$el.empty()
			.append($('<span class="upload-converter-webp-size"/>').text(data.before + ' → ' + data.after))
			.append(' ')
			.append($badge);
	}

	/**
	 * Show a file name, cut in the middle so its end (".webp") stays visible.
	 */
	function setName($item, file) {
		var tail = /.{0,8}\.[a-z0-9]+$/i.exec(file);
		var tailText = tail ? tail[0] : '';
		$item.find('.upload-converter-webp-item__name').attr('title', file);
		$item.find('.upload-converter-webp-item__stem').text(file.slice(0, file.length - tailText.length));
		$item.find('.upload-converter-webp-item__tail').text(tailText);
	}

	/**
	 * Convert one grid item. Resolves with a toast list item (see toast.result()).
	 */
	function convertItem($item) {
		var name = $item.find('.upload-converter-webp-item__name').text();
		var deferred = $.Deferred();

		$item.removeClass('is-error').addClass('is-working');

		$.post(upload_converter_webp_ajax.ajaxurl, {
			action: 'upload_converter_webp_convert_single',
			id: $item.data('id'),
			nonce: upload_converter_webp_ajax.nonce
		}).always(function (res, status) {
			// On HTTP errors (e.g. 403) WordPress still sends a JSON message.
			var item = toast.result('success' === status ? res : (res && res.responseJSON), name);
			var $status = $item.find('.upload-converter-webp-item__status');

			$item.removeClass('is-working');

			if (item.ok) {
				$item.addClass('is-done');
				$status.text(i18n.converted);
				$item.find('.upload-converter-webp-item__ext').attr('class', 'upload-converter-webp-item__ext upload-converter-webp-item__ext--webp').text('WEBP');
				$item.data('savings', item.data);
				if (item.data.file) {
					setName($item, item.data.file);
				}
				renderSavings($item.find('.upload-converter-webp-item__meta'), item.data);
				log(name + ': ' + item.data.before + ' → ' + item.data.after + ' (' + item.data.change + ')', 'ok');
				bumpStats(true);
			} else if (item.skipped) {
				// Nothing to gain: the original stays and leaves the to-do list.
				$item.addClass('is-done is-kept');
				$status.text(i18n.kept);
				$item.find('.upload-converter-webp-item__meta').text(item.error);
				log(name + ': ' + item.error, 'kept');
				bumpStats(false);
			} else {
				$item.addClass('is-error');
				$status.text(item.error);
				log(name + ': ' + item.error, 'error');
			}

			$item.find('input[type=checkbox]').prop('checked', false);
			updateSelection();
			deferred.resolve(item);
		});

		return deferred.promise();
	}

	$convertBtn.on('click', function () {
		var $items = selectable().filter(':checked').closest('.upload-converter-webp-item');
		var total = $items.length;
		var done = 0;
		var results = [];

		if (!total || busy) {
			return;
		}

		busy = true;
		$convertBtn.addClass('is-busy').prop('disabled', true);
		$grid.find('input[type=checkbox]').prop('disabled', true);
		$selectAll.prop('disabled', true);
		$log.empty();
		$progress.removeClass('is-done').prop('hidden', false);

		function progress() {
			var pct = Math.round(done / total * 100);
			$bar.css('width', pct + '%');
			$text.text(format(i18n.progress, done, total));
		}

		function finish() {
			busy = false;
			$convertBtn.removeClass('is-busy');
			$grid.find('input[type=checkbox]').prop('disabled', false);
			$selectAll.prop('disabled', false);
			$progress.addClass('is-done');
			var summary = toast.summary(results);
			$text.text(summary.message);
			// Clear the selection, failed items included.
			$grid.find('input[type=checkbox]').prop('checked', false);
			toast(summary.message, summary.type, results);
			updateSelection();
		}

		function next(index) {
			if (index >= total) {
				finish();
				return;
			}

			convertItem($items.eq(index)).done(function (item) {
				results.push(item);
				done++;
				progress();
				next(index + 1);
			});
		}

		progress();
		next(0);
	});

	// Clear an error overlay on click so the image can be retried.
	$grid.on('click', '.upload-converter-webp-item.is-error .upload-converter-webp-item__status', function (e) {
		e.stopPropagation();
		$(this).closest('.upload-converter-webp-item').removeClass('is-error');
	});

	/* Saved originals ------------------------------------------------------ */

	var $originals = $('#upload-converter-webp-originals');

	// "View original" opens the same preview as the magnifier.
	$originals.on('click', '.upload-converter-webp-view-original', function () {
		$(this).closest('.upload-converter-webp-item').find('.upload-converter-webp-item__preview').trigger('click');
	});

	var wpI18n = window.wp && window.wp.i18n;
	var __ = wpI18n.__;
	var _n = wpI18n._n;
	var sprintf = wpI18n.sprintf;
	var DOMAIN = 'upload-converter-webp';

	/**
	 * Run one AJAX action on a saved-original card ("restore" or "delete").
	 * Resolves with true on success. "quiet" skips the per-item toast.
	 */
	function originalAction($item, kind, quiet) {
		var name = $item.find('.upload-converter-webp-item__name').attr('title');
		var deferred = $.Deferred();
		var restore = 'restore' === kind;

		if ($item.hasClass('is-working') || $item.hasClass('is-done')) {
			return deferred.resolve(false).promise();
		}

		$item.removeClass('is-error is-selected').addClass('is-working');
		$item.find('.upload-converter-webp-item__select input').prop('checked', false);
		$item.find('.upload-converter-webp-item__status').text(restore ? i18n.restoring : i18n.deleting);
		$item.find('.upload-converter-webp-item__actions .button').prop('disabled', true);

		$.post(upload_converter_webp_ajax.ajaxurl, {
			action: restore ? 'upload_converter_webp_restore_original' : 'upload_converter_webp_delete_original',
			id: $item.data('id'),
			nonce: upload_converter_webp_ajax.nonce
		}).always(function (res, status) {
			var response = 'success' === status ? res : (res && res.responseJSON);
			var $status = $item.find('.upload-converter-webp-item__status');

			$item.removeClass('is-working');

			if (response && response.success) {
				$item.addClass('is-done ' + (restore ? 'is-restored' : 'is-deleted'));
				$status.text(restore ? i18n.restored : i18n.deleted);
				$item.find('.upload-converter-webp-item__actions').remove();
				if (!restore) {
					$item.find('.upload-converter-webp-item__preview').remove();
				}
				writeStat('backups', readStat('backups') - 1);
				if (restore) {
					writeStat('webp', readStat('webp') - 1);
					writeStat('pending', readStat('pending') + 1);
					paintPercent();
				}
				if (!quiet) {
					toast(format(restore ? i18n.restoredMsg : i18n.deletedMsg, name), 'success');
				}
				deferred.resolve(true);
			} else {
				var message = (response && response.data) ? response.data : i18n.ajaxError;
				$item.addClass('is-error');
				$status.text(message);
				$item.find('.upload-converter-webp-item__actions .button').prop('disabled', false);
				if (!quiet) {
					toast(name + ': ' + message, 'error');
				}
				deferred.resolve(false, name + ': ' + message);
			}
			updateOriginalsSelection();
		});

		return deferred.promise();
	}

	function restoreItem($item) {
		return originalAction($item, 'restore');
	}

	$originals.on('click', '.upload-converter-webp-restore', function () {
		restoreItem($(this).closest('.upload-converter-webp-item'));
	});

	// Delete a saved original (asks first: it cannot be undone).
	$originals.on('click', '.upload-converter-webp-delete-original', function () {
		var $item = $(this).closest('.upload-converter-webp-item');
		var name = $item.find('.upload-converter-webp-item__name').attr('title');

		if (!$item.hasClass('is-working') && window.confirm(format(i18n.deleteAsk, name))) {
			originalAction($item, 'delete');
		}
	});

	$originals.on('click', '.upload-converter-webp-item.is-error .upload-converter-webp-item__status', function () {
		$(this).closest('.upload-converter-webp-item').removeClass('is-error');
	});

	/* Saved originals: selection and bulk actions ------------------------- */

	var $oSelectAll = $('#upload-converter-webp-originals-select-all');
	var $oCount = $('#upload-converter-webp-originals-count');
	var $oRestore = $('#upload-converter-webp-restore-selected');
	var $oDelete = $('#upload-converter-webp-delete-selected');
	var oBusy = false;

	function oSelectable() {
		return $originals.find('.upload-converter-webp-item:not(.is-done):not(.is-working) .upload-converter-webp-item__select input');
	}

	function oSelectedItems() {
		return oSelectable().filter(':checked').closest('.upload-converter-webp-item');
	}

	function updateOriginalsSelection() {
		if (!$originals.length) {
			return;
		}
		var $all = oSelectable();
		var $items = oSelectedItems();
		var n = $items.length;

		$originals.find('.upload-converter-webp-item').each(function () {
			$(this).toggleClass('is-selected', $(this).find('.upload-converter-webp-item__select input').prop('checked'));
		});

		if (!oBusy) {
			$oCount.text(n ? format(i18n.selected, n) : '');
		}
		// A missing original cannot be restored, only deleted.
		$oRestore.prop('disabled', oBusy || !$items.not('.is-missing').length);
		$oDelete.prop('disabled', oBusy || !n);
		$oSelectAll.prop('checked', $all.length > 0 && n === $all.length)
			.prop('indeterminate', n > 0 && n < $all.length)
			.prop('disabled', oBusy);
	}

	$originals.on('change', '.upload-converter-webp-item__select input', updateOriginalsSelection);

	// Click anywhere on a card toggles it.
	$originals.on('click', '.upload-converter-webp-item', function (e) {
		if (oBusy || $(this).is('.is-done, .is-working') || $(e.target).closest('input, label, button, a').length) {
			return;
		}
		var $cb = $(this).find('.upload-converter-webp-item__select input');
		$cb.prop('checked', !$cb.prop('checked')).trigger('change');
	});

	$oSelectAll.on('change', function () {
		oSelectable().prop('checked', this.checked);
		updateOriginalsSelection();
	});

	/**
	 * Restore or delete the selected originals one after another.
	 */
	function runBulk(kind) {
		var restore = 'restore' === kind;
		var $items = oSelectedItems();
		if (restore) {
			$items = $items.not('.is-missing');
		}
		var total = $items.length;
		var ok = 0;
		var errors = [];

		if (!total || oBusy) {
			return;
		}
		if (!restore && !window.confirm(sprintf(
			/* translators: %d: number of selected originals. */
			_n('Delete %d original?', 'Delete %d originals?', total, DOMAIN),
			total
		) + '\n\n' + __('The WebP images stay in your Media Library, but the originals cannot be restored afterwards.', DOMAIN))) {
			return;
		}

		oBusy = true;
		updateOriginalsSelection();

		(function next(index) {
			if (index >= total) {
				oBusy = false;
				var message = sprintf(restore ?
					/* translators: %d: number of restored originals. */
					_n('%d original restored to your Media Library.', '%d originals restored to your Media Library.', ok, DOMAIN) :
					/* translators: %d: number of deleted originals. */
					_n('%d original deleted. The WebP stays in your Media Library.', '%d originals deleted. The WebP images stay in your Media Library.', ok, DOMAIN), ok);
				if (errors.length) {
					/* translators: %d: number of failed images. */
					message += ' ' + sprintf(_n('%d failed.', '%d failed.', errors.length, DOMAIN), errors.length);
				}
				toast(message, errors.length ? (ok ? 'warning' : 'error') : 'success');
				$oCount.text('');
				updateOriginalsSelection();
				return;
			}

			/* translators: 1: current number, 2: total. */
			$oCount.text(sprintf(restore ? __('Restoring %1$d of %2$d…', DOMAIN) : __('Deleting %1$d of %2$d…', DOMAIN), index + 1, total));

			originalAction($items.eq(index), kind, true).done(function (done, error) {
				if (done) {
					ok++;
				} else if (error) {
					errors.push(error);
				}
				next(index + 1);
			});
		}(0));
	}

	$oRestore.on('click', function () {
		runBulk('restore');
	});

	$oDelete.on('click', function () {
		runBulk('delete');
	});

	updateOriginalsSelection();

	/* Lightbox ------------------------------------------------------------- */

	var $lightbox = $('#upload-converter-webp-lightbox');
	var $lbConvert = $('#upload-converter-webp-lightbox-convert');
	var $lbLabel = $lbConvert.find('.upload-converter-webp-lightbox__convert-label');
	var $lbRestore = $('#upload-converter-webp-lightbox-restore');
	var $lbRestoreLabel = $lbRestore.find('.upload-converter-webp-lightbox__restore-label');
	var $lbOpen = $('#upload-converter-webp-lightbox-open');
	var $lbItem = null;
	var lastFocus = null;

	function setLightboxButton(state, text) {
		$lbConvert.removeClass('is-busy is-done')
			.prop('disabled', 'idle' !== state)
			.addClass('busy' === state ? 'is-busy' : ('done' === state ? 'is-done' : ''));
		$lbLabel.text(text);
	}

	function closeLightbox() {
		$lightbox.prop('hidden', true);
		$('#upload-converter-webp-lightbox-image').attr('src', '');
		$lbItem = null;
		if (lastFocus) {
			lastFocus.focus();
		}
	}

	$('.upload-converter-webp-grid').on('click', '.upload-converter-webp-item__preview', function (e) {
		e.stopPropagation();
		lastFocus = this;
		$lbItem = $(this).closest('.upload-converter-webp-item');

		$('#upload-converter-webp-lightbox-image').attr({ src: $(this).data('full-url'), alt: $(this).data('title') });
		$lbOpen.attr('href', $(this).data('full-url'));

		// Saved originals: offer "Restore" instead of "Convert".
		var isOriginal = $lbItem.hasClass('is-original');
		$lbConvert.prop('hidden', isOriginal);
		$lbRestore.prop('hidden', !isOriginal);
		if (isOriginal) {
			var restored = $lbItem.hasClass('is-restored');
			$lbRestore.prop('disabled', restored || $lbItem.hasClass('is-working'));
			$lbRestoreLabel.text(restored ? i18n.restored : i18n.restore);
			$('#upload-converter-webp-lightbox-meta').text($lbItem.find('.upload-converter-webp-item__meta').text());
			$lightbox.prop('hidden', false);
			$('#upload-converter-webp-lightbox-close').trigger('focus');
			return;
		}
		$('#upload-converter-webp-lightbox-title').text($(this).data('title'));
		if ($lbItem.data('savings')) {
			renderSavings($('#upload-converter-webp-lightbox-meta'), $lbItem.data('savings'));
		} else {
			$('#upload-converter-webp-lightbox-meta').text($lbItem.find('.upload-converter-webp-item__meta').text());
		}

		if ($lbItem.hasClass('is-done')) {
			setLightboxButton('done', $lbItem.hasClass('is-kept') ? i18n.kept : i18n.converted);
		} else {
			setLightboxButton(busy ? 'busy' : 'idle', busy ? i18n.working : i18n.convertOne);
		}

		$lightbox.prop('hidden', false);
		$('#upload-converter-webp-lightbox-close').trigger('focus');
	});

	$lbRestore.on('click', function () {
		var $item = $lbItem;
		if (!$item) {
			return;
		}

		$lbRestore.prop('disabled', true);
		$lbRestoreLabel.text(i18n.restoring);

		restoreItem($item).done(function (ok) {
			if ($lbItem !== $item) {
				return;
			}
			$lbRestoreLabel.text(ok ? i18n.restored : i18n.restore);
			$lbRestore.prop('disabled', ok);
		});
	});

	$lbConvert.on('click', function () {
		var $item = $lbItem;
		if (!$item || busy || $item.hasClass('is-done')) {
			return;
		}

		setLightboxButton('busy', i18n.working);

		convertItem($item).done(function (item) {
			var summary = toast.summary([item]);
			toast(summary.message, summary.type, [item]);

			if ($lbItem !== $item) {
				return; // Lightbox was closed or switched meanwhile.
			}
			if (item.ok) {
				setLightboxButton('done', i18n.converted);
				renderSavings($('#upload-converter-webp-lightbox-meta'), item.data);
			} else if (item.skipped) {
				setLightboxButton('done', i18n.kept);
				$('#upload-converter-webp-lightbox-meta').text(item.error);
			} else {
				setLightboxButton('idle', i18n.convertOne);
				$('#upload-converter-webp-lightbox-meta').text(item.error);
			}
		});
	});

	$lightbox.on('click', function (e) {
		if (e.target === this || $(e.target).closest('#upload-converter-webp-lightbox-close').length) {
			closeLightbox();
		}
	});

	$(document).on('keydown', function (e) {
		if ($lightbox.prop('hidden')) {
			return;
		}
		if ('Escape' === e.key) {
			closeLightbox();
			return;
		}
		// Keep keyboard focus inside the open preview.
		if ('Tab' === e.key) {
			var $focusable = $lightbox.find('a[href]:visible, button:visible:not(:disabled)');
			if (!$focusable.length) {
				return;
			}
			var first = $focusable.get(0);
			var last = $focusable.get($focusable.length - 1);
			var inside = $.contains($lightbox[0], document.activeElement);
			if (e.shiftKey && (document.activeElement === first || !inside)) {
				e.preventDefault();
				last.focus();
			} else if (!e.shiftKey && (document.activeElement === last || !inside)) {
				e.preventDefault();
				first.focus();
			}
		}
	});
});
