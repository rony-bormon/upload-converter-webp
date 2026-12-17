/**
 * Attachment details: "Convert to WebP" and "Restore Original" buttons.
 */
/* global jQuery, wp, upload_converter_webp_vars */
jQuery(function ($) {
	var vars = upload_converter_webp_vars;
	var toast = window.uploadConverterWebpToast;

	function attachmentModel(id) {
		return (wp.media && wp.media.attachment) ? wp.media.attachment(id) : null;
	}

	// The single "Edit Media" screen (post.php) shows the file outside any
	// media modal, so it is refreshed by reloading the page.
	function onEditMediaScreen($btn) {
		return $('body').hasClass('post-type-attachment') && !$btn.closest('.media-modal').length;
	}

	$(document).on('click', '.upload-converter-webp-convert-sidebar', function () {
		var $btn = $(this);
		var id = $btn.data('id');
		var isRestore = 'upload_converter_webp_restore_original' === $btn.data('action');
		var $msg = $btn.siblings('.upload-converter-webp-convert-msg');
		var model = attachmentModel(id);
		var editScreen = onEditMediaScreen($btn);
		// Read the name now: it changes once the attachment is refreshed.
		var name = (model && (model.get('filename') || model.get('title'))) || '#' + id;

		$btn.prop('disabled', true);
		$msg.removeClass('is-success is-error').text(vars.i18n.working);

		$.post(vars.ajaxurl, {
			action: $btn.data('action'),
			id: id,
			nonce: vars.nonce
		}).always(function (res, status) {
			var response = 'success' === status ? res : (res && res.responseJSON);
			var item;

			if (isRestore) {
				// Restore answers with a plain message.
				item = response && response.success ?
					{ name: name, ok: true, message: response.data } :
					toast.result(response, name);
			} else {
				item = toast.result(response, name);
			}

			if (!item.ok) {
				if (item.skipped) {
					// The WebP would be larger: the original is kept, nothing to retry.
					$msg.text('ℹ ' + item.error);
					$btn.remove();
					toast(toast.summary([item]).message, 'warning', [item]);
				} else {
					$msg.addClass('is-error').text('✖ ' + item.error);
					$btn.prop('disabled', false);
					toast(item.error, 'error');
				}
				return;
			}

			$msg.addClass('is-success').text('✔ ' + (isRestore ? item.message : item.data.message));
			$btn.remove();

			if (isRestore) {
				toast(item.message, 'success');
			} else {
				var s = toast.summary([item]);
				toast(s.message, s.type, [item]);
			}

			if (editScreen) {
				setTimeout(function () {
					window.location.reload();
				}, 1500);
				return;
			}

			// The old file is gone: reload the attachment, then redraw the
			// details so the preview, file name and buttons show the new file.
			if (model) {
				model.fetch().done(function () {
					var frame = wp.media.frame;
					if (frame && frame.model === model && 'function' === typeof frame.rerender) {
						frame.rerender(model);
					}
				});
			}
		});
	});
});
