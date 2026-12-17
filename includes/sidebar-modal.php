<?php
/**
 * Attachment details: "Convert to WebP" / "Restore Original" button.
 *
 * @package Upload_Converter_Webp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Add button to Attachment Details modal.
add_filter(
	'attachment_fields_to_edit',
	function ( $form_fields, $post ) {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return $form_fields;
		}

		$file = get_attached_file( $post->ID );
		if ( ! $file || ! file_exists( $file ) ) {
			return $form_fields;
		}

		$ext = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );

		$skipped = get_post_meta( $post->ID, UPLOAD_CONVERTER_WEBP_SKIPPED_META, true );

		if ( in_array( $ext, array( 'jpg', 'jpeg', 'png' ), true ) && ! empty( $skipped['before'] ) ) {
			// Already tried: the WebP was larger, so the original was kept.
			$form_fields['upload_converter_webp_convert'] = array(
				'label' => esc_html__( 'WebP Conversion', 'upload-converter-webp' ),
				'input' => 'html',
				'html'  => '<p class="upload-converter-webp-convert-msg">' . esc_html( upload_converter_webp_larger_message( $skipped['before'], $skipped['after'] ) ) . '</p>',
			);
			return $form_fields;
		}

		if ( in_array( $ext, array( 'jpg', 'jpeg', 'png' ), true ) ) {
			$button = sprintf(
				'<button class="button upload-converter-webp-convert-sidebar" type="button" data-id="%1$s" data-action="upload_converter_webp_convert_single">%2$s</button>',
				esc_attr( $post->ID ),
				esc_html__( 'Convert to WebP', 'upload-converter-webp' )
			);
		} elseif ( 'webp' === $ext && get_post_meta( $post->ID, UPLOAD_CONVERTER_WEBP_ORIGINAL_META, true ) ) {
			$button = sprintf(
				'<button class="button upload-converter-webp-convert-sidebar" type="button" data-id="%1$s" data-action="upload_converter_webp_restore_original">%2$s</button>',
				esc_attr( $post->ID ),
				esc_html__( 'Restore Original', 'upload-converter-webp' )
			);
		} else {
			return $form_fields;
		}

		$form_fields['upload_converter_webp_convert'] = array(
			'label' => esc_html__( 'WebP Conversion', 'upload-converter-webp' ),
			'input' => 'html',
			'html'  => $button . '<div class="upload-converter-webp-convert-msg"></div>',
		);

		return $form_fields;
	},
	10,
	2
);

/**
 * Enqueue the sidebar modal script and pass AJAX data to it.
 */
function upload_converter_webp_enqueue_sidebar_modal_script() {
	if ( wp_script_is( 'upload-converter-webp-sidebar-modal-js', 'enqueued' ) ) {
		return;
	}

	wp_enqueue_script(
		'upload-converter-webp-sidebar-modal-js',
		UPLOAD_CONVERTER_WEBP_PLUGIN_URL . 'assets/js/sidebar-modal.js',
		array( 'jquery', 'upload-converter-webp-toast' ),
		filemtime( UPLOAD_CONVERTER_WEBP_PLUGIN_DIR . 'assets/js/sidebar-modal.js' ),
		true
	);

	wp_enqueue_style( 'upload-converter-webp-admin-css' );

	wp_localize_script(
		'upload-converter-webp-sidebar-modal-js',
		'upload_converter_webp_vars',
		array(
			'ajaxurl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'upload_converter_webp_nonce' ),
			'i18n'    => array(
				'working' => __( 'Working…', 'upload-converter-webp' ),
			),
		)
	);
}

// Media Library (grid/list) and the single attachment edit screen.
add_action(
	'admin_enqueue_scripts',
	function () {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		if ( 'upload' === $screen->base || ( 'post' === $screen->base && 'attachment' === $screen->post_type ) ) {
			upload_converter_webp_enqueue_sidebar_modal_script();
		}
	}
);

// Any other admin screen that opens the media modal (e.g. post editor).
add_action(
	'wp_enqueue_media',
	function () {
		if ( is_admin() ) {
			upload_converter_webp_enqueue_sidebar_modal_script();
		}
	}
);
