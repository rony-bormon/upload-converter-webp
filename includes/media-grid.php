<?php
/**
 * Media Library grid: format badges and the "Convert to WebP" bulk button.
 *
 * @package Upload_Converter_Webp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_enqueue_scripts',
	function ( $hook_suffix ) {
		if ( 'upload.php' !== $hook_suffix || ! current_user_can( 'upload_files' ) ) {
			return;
		}

		wp_enqueue_style( 'upload-converter-webp-admin-css' );

		wp_enqueue_script(
			'upload-converter-webp-media-grid-js',
			UPLOAD_CONVERTER_WEBP_PLUGIN_URL . 'assets/js/media-grid.js',
			array( 'jquery', 'media-views', 'upload-converter-webp-toast' ),
			filemtime( UPLOAD_CONVERTER_WEBP_PLUGIN_DIR . 'assets/js/media-grid.js' ),
			true
		);

		wp_localize_script(
			'upload-converter-webp-media-grid-js',
			'upload_converter_webp_grid',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'upload_converter_webp_nonce' ),
				'i18n'    => array(
					'convert'          => __( 'Convert to WebP', 'upload-converter-webp' ),
					/* translators: 1: current image number, 2: total images. */
					'progress'         => __( 'Converting %1$d of %2$d…', 'upload-converter-webp' ),
					'nothingToConvert' => __( 'None of the selected files are JPG or PNG images.', 'upload-converter-webp' ),
				),
			)
		);
	}
);
