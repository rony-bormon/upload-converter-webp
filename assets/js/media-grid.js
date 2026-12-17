/**
 * Media Library (grid mode): file name, size and a format badge (WEBP/JPG/PNG)
 * on every image, and a "Convert to WebP" button next to "Delete permanently"
 * in bulk select mode.
 */
/* global jQuery, wp, upload_converter_webp_grid */
(function ($, wp) {
	if (!wp || !wp.media || !wp.media.view || !wp.media.view.AttachmentsBrowser) {
		return;
	}

	var i18n = upload_converter_webp_grid.i18n;
	var CONVERTIBLE = ['image/jpeg', 'image/png'];

	function format(str) {
		var args = Array.prototype.slice.call(arguments, 1);
		var i = 0;
		return str.replace(/%(\d\$)?[sd]/g, function () {
			return args[i++];
		});
	}

	var toast = window.uploadConverterWebpToast;

	/* Tile caption and format badge -------------------------------------- */

	// Like the WebP Converter dashboard, each image tile shows its full file
	// name (with .jpg / .png / .webp), its size and dimensions, and a format
	// badge. This replaces the title-only overlay WordPress draws. A tile
	// re-renders when its model changes, so it follows a convert or restore.
	var Attachment = wp.media.view.Attachment;
	var renderTile = Attachment.prototype.render;

	Attachment.prototype.render = function () {
		renderTile.apply(this, arguments);

		var model = this.model;
		var filename = model.get('filename') || '';
		if ('image' !== model.get('type') || !filename) {
			return this;
		}

		var match = /\.([a-z0-9]+)$/i.exec(filename);
		var ext = (match ? match[1] : (model.get('subtype') || '')).toUpperCase();
		if ('JPEG' === ext) {
			ext = 'JPG';
		}

		var meta = [];
		if (model.get('filesizeHumanReadable')) {
			meta.push(model.get('filesizeHumanReadable'));
		}
		if (model.get('width') && model.get('height')) {
			meta.push(model.get('width') + '×' + model.get('height'));
		}

		// Cut long names in the middle so the end (e.g. "-scaled.webp") stays visible.
		var tail = /.{0,8}\.[a-z0-9]+$/i.exec(filename);
		var tailText = tail ? tail[0] : '';
		var $name = $('<span class="upload-converter-webp-caption__name"/>')
			.attr('title', filename)
			.append($('<span class="upload-converter-webp-caption__stem"/>').text(filename.slice(0, filename.length - tailText.length)))
			.append($('<span class="upload-converter-webp-caption__ext"/>').text(tailText));

		var $caption = $('<div class="upload-converter-webp-caption" aria-hidden="true"/>')
			.append($name)
			.append($('<span class="upload-converter-webp-caption__meta"/>').text(meta.join(' · ')));

		if (ext) {
			$('<span class="upload-converter-webp-format"/>')
				.toggleClass('is-webp', 'WEBP' === ext)
				.text(ext)
				.appendTo($caption);
		}

		this.$el.addClass('upload-converter-webp-tile').append($caption);

		return this;
	};

	/* Button ------------------------------------------------------------- */

	var ConvertButton = wp.media.view.Button.extend({
		// 'media-button' keeps WordPress from hiding it in bulk select mode.
		className: 'media-button upload-converter-webp-media-convert',

		initialize: function () {
			wp.media.view.Button.prototype.initialize.apply(this, arguments);
			this.busy = false;
			this.controller.on('selection:toggle select:activate', this.toggleDisabled, this);
			this.controller.on('select:activate', this.show, this);
			this.controller.on('select:deactivate', this.hide, this);
		},

		convertibleModels: function () {
			return this.controller.state().get('selection').filter(function (model) {
				return -1 !== CONVERTIBLE.indexOf(model.get('mime'));
			});
		},

		toggleDisabled: function () {
			this.model.set('disabled', this.busy || !this.controller.state().get('selection').length);
		},

		show: function () {
			this.$el.removeClass('hidden');
			this.toggleDisabled();
		},

		hide: function () {
			this.$el.addClass('hidden');
		},

		render: function () {
			this.model.set('size', '', { silent: true });
			wp.media.view.Button.prototype.render.apply(this, arguments);
			this.$el.toggleClass('hidden', !this.controller.isModeActive('select'));
			this.$el.toggleClass('is-busy', this.busy);
			return this;
		},

		click: function () {
			if (this.model.get('disabled')) {
				return;
			}

			var view = this;
			var selection = this.controller.state().get('selection');
			var models = this.convertibleModels();
			var skipped = selection.length - models.length;
			var index = 0;
			var results = [];

			if (this.busy) {
				return;
			}

			if (!models.length) {
				toast(i18n.nothingToConvert, 'warning');
				return;
			}

			this.busy = true;
			this.toggleDisabled();

			function next() {
				if (index >= models.length) {
					finish();
					return;
				}

				var model = models[index];
				var name = model.get('filename') || model.get('title');
				view.model.set('text', format(i18n.progress, index + 1, models.length));

				$.post(upload_converter_webp_grid.ajaxurl, {
					action: 'upload_converter_webp_convert_single',
					id: model.get('id'),
					nonce: upload_converter_webp_grid.nonce
				}).always(function (res, status) {
					var item = toast.result('success' === status ? res : (res && res.responseJSON), name);
					results.push(item);
					if (item.ok) {
						// Reload the attachment so the grid shows the WebP file.
						model.fetch();
					}
					index++;
					next();
				});
			}

			function finish() {
				var summary = toast.summary(results, skipped);

				view.busy = false;
				view.model.set('text', i18n.convert);
				selection.reset();
				view.toggleDisabled();

				// Leave bulk select mode, as the "Cancel" button would.
				if (view.controller.isModeActive('select')) {
					view.controller.deactivateMode('select').activateMode('edit');
				}

				toast(summary.message, summary.type, results);
			}

			next();
		}
	});

	/* Add the button to the grid toolbar --------------------------------- */

	var createToolbar = wp.media.view.AttachmentsBrowser.prototype.createToolbar;

	wp.media.view.AttachmentsBrowser.prototype.createToolbar = function () {
		createToolbar.apply(this, arguments);

		// Only in the Media Library grid (not in the post editor's media modal).
		if (!this.controller.isModeActive || !this.controller.isModeActive('grid')) {
			return;
		}

		this.toolbar.set('uploadConverterWebpConvertButton', new ConvertButton({
			text: i18n.convert,
			controller: this.controller,
			priority: -79
		}).render());
	};
})(jQuery, window.wp);
