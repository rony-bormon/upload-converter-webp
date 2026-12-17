/**
 * Shared notification (toast) and conversion-result helpers.
 *
 * Usage:
 *   uploadConverterWebpToast( 'Message', 'success' | 'warning' | 'error' );
 *   uploadConverterWebpToast( 'Message', 'success', items );
 *
 * Each item comes from uploadConverterWebpToast.result( ajaxResponse, fileName ):
 *   { name, ok: true, data }                   converted
 *   { name, ok: false, skipped: true, error }  original kept (WebP would be larger)
 *   { name, ok: false, error }                 failed
 *
 * uploadConverterWebpToast.summary( items, notImages ) builds the headline and type.
 */
/* global jQuery, wp */
(function ($, wp) {
	var __ = wp.i18n.__;
	var _n = wp.i18n._n;
	var _x = wp.i18n._x;
	var sprintf = wp.i18n.sprintf;

	var UNITS = [
		_x('B', 'unit symbol for bytes', 'upload-converter-webp'),
		_x('KB', 'unit symbol for kilobytes', 'upload-converter-webp'),
		_x('MB', 'unit symbol for megabytes', 'upload-converter-webp'),
		_x('GB', 'unit symbol for gigabytes', 'upload-converter-webp')
	];
	var ICONS = { success: 'yes', warning: 'warning', error: 'no-alt' };
	var DURATION = { plain: 5000, list: 10000 };
	var $toast = null;

	// Same output as PHP size_format( $bytes, 1 ).
	function sizeFormat(bytes) {
		var u = 0;
		while (bytes >= 1024 && u < UNITS.length - 1) {
			bytes /= 1024;
			u++;
		}
		return (u ? bytes.toFixed(1) : Math.round(bytes)) + ' ' + UNITS[u];
	}

	// "IMG_20220503_191127-scaled.jpg" -> "IMG_20220503_1…-scaled.jpg": keeps the extension visible.
	function shorten(name, max) {
		if (!name || name.length <= max) {
			return name;
		}
		var tail = Math.min(12, Math.floor(max / 2));
		return name.slice(0, max - tail - 1) + '…' + name.slice(-tail);
	}

	function totals(items) {
		var before = 0;
		var after = 0;
		$.each(items, function (i, item) {
			if (item.ok && item.data && item.data.bytes) {
				before += item.data.bytes.before;
				after += item.data.bytes.after;
			}
		});
		if (!before) {
			return '';
		}
		if (after <= before) {
			/* translators: 1: total bytes saved, e.g. "101.3 KB", 2: percent saved. */
			return sprintf(__('%1$s saved · %2$d%% smaller overall', 'upload-converter-webp'), sizeFormat(before - after), Math.round((before - after) / before * 100));
		}
		/* translators: %s: total size increase, e.g. "12.5 KB". */
		return sprintf(__('%s larger overall', 'upload-converter-webp'), sizeFormat(after - before));
	}

	function renderRow(item) {
		var state = item.ok ? 'is-ok' : (item.skipped ? 'is-skipped' : 'is-error');
		var icon = item.ok ? 'dashicons-format-image' : (item.skipped ? 'dashicons-info-outline' : 'dashicons-warning');
		var $row = $('<li class="upload-converter-webp-toast__row"/>').addClass(state);
		var $info = $('<span class="upload-converter-webp-toast__info"/>');

		$('<span class="upload-converter-webp-toast__file dashicons" aria-hidden="true"/>').addClass(icon).appendTo($row);
		$('<span class="upload-converter-webp-toast__name"/>').text(shorten(item.name, 40)).attr('title', item.name).appendTo($info);

		if (item.ok && item.data) {
			$('<span class="upload-converter-webp-toast__meta"/>')
				.append($('<span/>').text(item.data.before))
				.append('<span class="upload-converter-webp-toast__arrow" aria-hidden="true">→</span>')
				.append($('<strong/>').text(item.data.after))
				.appendTo($info);
			$row.append($info);

			$('<span class="upload-converter-webp-toast__badge"/>')
				.text((item.data.percent >= 0 ? '−' : '+') + Math.abs(item.data.percent) + '%')
				.attr('title', item.data.change)
				.toggleClass('is-larger', item.data.percent < 0)
				.appendTo($row);
		} else {
			$('<span class="upload-converter-webp-toast__meta"/>').text(item.error || '').appendTo($info);
			$row.append($info);
		}

		return $row;
	}

	function hide() {
		if ($toast) {
			$toast.prop('hidden', true).removeClass('is-leaving');
		}
	}

	function fadeOut() {
		$toast.addClass('is-leaving');
		setTimeout(hide, 180);
	}

	var toast = function (message, type, items) {
		type = ICONS[type] ? type : 'success';
		items = Array.isArray(items) ? items : [];

		if (!$toast) {
			$toast = $('<div class="upload-converter-webp-toast" hidden/>').appendTo('body');
			$toast.on('click', '.upload-converter-webp-toast__close', hide);
			// The timer bar drives auto-dismiss; it pauses on hover (CSS).
			$toast.on('animationend', '.upload-converter-webp-toast__timer span', fadeOut);
		}

		var subtitle = totals(items);
		var $head = $('<div class="upload-converter-webp-toast__head"/>');

		$('<span class="upload-converter-webp-toast__icon" aria-hidden="true"/>')
			.append($('<span class="dashicons"/>').addClass('dashicons-' + ICONS[type]))
			.appendTo($head);

		var $titles = $('<div class="upload-converter-webp-toast__titles"/>').appendTo($head);
		$('<p class="upload-converter-webp-toast__title"/>').text(message).appendTo($titles);
		if (subtitle) {
			$('<p class="upload-converter-webp-toast__subtitle"/>').text(subtitle).appendTo($titles);
		}

		$('<button type="button" class="upload-converter-webp-toast__close"/>')
			.attr('aria-label', __('Dismiss this notification', 'upload-converter-webp'))
			.append('<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>')
			.appendTo($head);

		$toast.empty()
			.removeClass('is-success is-warning is-error is-leaving')
			.addClass('is-' + type)
			.append($head);

		if (items.length) {
			var $list = $('<ul class="upload-converter-webp-toast__list"/>');
			$.each(items, function (i, item) {
				$list.append(renderRow(item));
			});
			$toast.append($list);
		}

		$('<span class="upload-converter-webp-toast__timer" aria-hidden="true"><span></span></span>')
			.find('span').css('animation-duration', (items.length ? DURATION.list : DURATION.plain) + 'ms').end()
			.appendTo($toast);

		// Replay the entrance animation when a new message replaces an open one.
		$toast.prop('hidden', false).css('animation', 'none');
		void $toast[0].offsetWidth;
		$toast.css('animation', '');

		// Screen readers get the message from wp.a11y.speak().
		if (wp.a11y && wp.a11y.speak) {
			wp.a11y.speak(subtitle ? message + ' ' + subtitle : message, 'error' === type ? 'assertive' : 'polite');
		}
	};

	/**
	 * Turn a wpajax response of upload_converter_webp_convert_single into a list item.
	 *
	 * @param {Object|undefined} res  AJAX response (undefined when the request failed).
	 * @param {string}           name File name to show.
	 * @return {Object} Item for the toast list.
	 */
	toast.result = function (res, name) {
		var data = res ? res.data : null;

		if (res && res.success) {
			return { name: name, ok: true, data: data };
		}
		if (data && data.skipped) {
			return { name: name, ok: false, skipped: true, error: data.message };
		}
		return {
			name: name,
			ok: false,
			error: ('string' === typeof data && data) ? data : __('Something went wrong. Please try again.', 'upload-converter-webp')
		};
	};

	/**
	 * Headline and type for a finished batch.
	 *
	 * @param {Object[]} items     Items from toast.result().
	 * @param {number}   notImages Selected files that were not JPG/PNG.
	 * @return {{message: string, type: string}}
	 */
	toast.summary = function (items, notImages) {
		var ok = 0;
		var kept = 0;
		var failed = 0;
		var parts = [];

		$.each(items, function (i, item) {
			if (item.ok) {
				ok++;
			} else if (item.skipped) {
				kept++;
			} else {
				failed++;
			}
		});

		if (ok || (!kept && !failed)) {
			/* translators: %d: number of converted images. */
			parts.push(sprintf(_n('%d image converted to WebP.', '%d images converted to WebP.', ok, 'upload-converter-webp'), ok));
		}
		if (kept) {
			/* translators: %d: number of images left unchanged. */
			parts.push(sprintf(_n('%d kept as original (the WebP would be larger).', '%d kept as originals (the WebP would be larger).', kept, 'upload-converter-webp'), kept));
		}
		if (failed) {
			/* translators: %d: number of images that failed to convert. */
			parts.push(sprintf(_n('%d failed.', '%d failed.', failed, 'upload-converter-webp'), failed));
		}
		if (notImages) {
			/* translators: %d: number of selected files that are not JPG or PNG images. */
			parts.push(sprintf(_n('%d skipped (not a JPG or PNG).', '%d skipped (not JPG or PNG).', notImages, 'upload-converter-webp'), notImages));
		}

		var type = 'success';
		if (failed) {
			type = (ok || kept) ? 'warning' : 'error';
		} else if (!ok) {
			type = 'warning';
		}

		return { message: parts.join(' '), type: type };
	};

	window.uploadConverterWebpToast = toast;
})(jQuery, window.wp);
