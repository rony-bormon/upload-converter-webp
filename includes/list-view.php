<?php
/**
 * Media Library list view: bulk action, row action and notifications.
 *
 * With JavaScript, conversions run over AJAX and the result is shown in the
 * plugin's notification (file names and sizes). Without JavaScript the bulk
 * action falls back to a normal request and a WordPress admin notice.
 *
 * @package Upload_Converter_Webp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Add "Convert to WebP" to the Media Library bulk actions.
 *
 * @param array $bulk_actions Bulk actions.
 * @return array
 */
function upload_converter_webp_list_bulk_actions( $bulk_actions ) {
	$bulk_actions['upload_converter_webp_convert_webp'] = __( 'Convert to WebP', 'upload-converter-webp' );
	return $bulk_actions;
}
add_filter( 'bulk_actions-upload', 'upload_converter_webp_list_bulk_actions' );

/**
 * No-JS fallback for the bulk action. WordPress has already checked the
 * bulk-media nonce before this filter runs.
 *
 * @param string $redirect_url Redirect URL.
 * @param string $action       Bulk action.
 * @param int[]  $post_ids     Selected attachment IDs.
 * @return string
 */
function upload_converter_webp_list_handle_bulk_action( $redirect_url, $action, $post_ids ) {
	if ( 'upload_converter_webp_convert_webp' !== $action ) {
		return $redirect_url;
	}

	$converted = 0;
	$failed    = 0;

	foreach ( array_map( 'absint', (array) $post_ids ) as $id ) {
		$file = get_attached_file( $id );
		if ( ! $file || ! file_exists( $file ) || ! current_user_can( 'edit_post', $id ) ) {
			continue;
		}

		$ext = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'png' ), true ) ) {
			continue;
		}

		if ( is_wp_error( upload_converter_webp_convert_attachment( $id ) ) ) {
			++$failed;
		} else {
			++$converted;
		}
	}

	return add_query_arg(
		array(
			'upload_converter_webp_converted' => $converted,
			'upload_converter_webp_failed'    => $failed,
			'_upload_converter_webp_nonce'    => wp_create_nonce( 'upload_converter_webp_bulk_action' ),
		),
		$redirect_url
	);
}
add_filter( 'handle_bulk_actions-upload', 'upload_converter_webp_list_handle_bulk_action', 10, 3 );

/**
 * Admin notice for the no-JS bulk action.
 */
function upload_converter_webp_list_bulk_notice() {
	if ( empty( $_GET['_upload_converter_webp_nonce'] ) || ! isset( $_GET['upload_converter_webp_converted'] ) ) {
		return;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_upload_converter_webp_nonce'] ) ), 'upload_converter_webp_bulk_action' ) ) {
		return;
	}

	$converted = absint( $_GET['upload_converter_webp_converted'] );
	$failed    = isset( $_GET['upload_converter_webp_failed'] ) ? absint( $_GET['upload_converter_webp_failed'] ) : 0;

	printf(
		'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
		/* translators: %d: number of converted images. */
		esc_html( sprintf( _n( '%d image converted to WebP.', '%d images converted to WebP.', $converted, 'upload-converter-webp' ), $converted ) )
	);

	if ( $failed ) {
		printf(
			'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
			/* translators: %d: number of images that failed to convert. */
			esc_html( sprintf( _n( '%d image could not be converted.', '%d images could not be converted.', $failed, 'upload-converter-webp' ), $failed ) )
		);
	}
}
add_action( 'admin_notices', 'upload_converter_webp_list_bulk_notice' );

/**
 * Add a "Convert to WebP" link to each JPG/PNG row in the list view.
 *
 * @param array   $actions Row actions.
 * @param WP_Post $post    Attachment.
 * @return array
 */
function upload_converter_webp_list_row_action( $actions, $post ) {
	if ( 'attachment' !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
		return $actions;
	}

	if ( ! in_array( get_post_mime_type( $post ), array( 'image/jpeg', 'image/png' ), true ) ) {
		return $actions;
	}

	// Already tried: the WebP was larger, so the original was kept.
	if ( get_post_meta( $post->ID, UPLOAD_CONVERTER_WEBP_SKIPPED_META, true ) ) {
		return $actions;
	}

	$link = sprintf(
		'<a href="#" class="upload-converter-webp-convert-single" data-id="%1$d">%2$s</a>',
		absint( $post->ID ),
		esc_html__( 'Convert to WebP', 'upload-converter-webp' )
	);

	$new_actions = array();
	foreach ( $actions as $key => $action ) {
		$new_actions[ $key ] = $action;
		if ( 'download' === $key ) {
			$new_actions['upload_converter_webp_convert_webp'] = $link;
		}
	}
	if ( ! isset( $new_actions['upload_converter_webp_convert_webp'] ) ) {
		$new_actions['upload_converter_webp_convert_webp'] = $link;
	}

	return $new_actions;
}
add_filter( 'media_row_actions', 'upload_converter_webp_list_row_action', 10, 2 );

/**
 * Load the list view script on the Media Library.
 *
 * @param string $hook_suffix Current admin page.
 */
function upload_converter_webp_list_enqueue( $hook_suffix ) {
	if ( 'upload.php' !== $hook_suffix || ! current_user_can( 'upload_files' ) ) {
		return;
	}

	wp_enqueue_style( 'upload-converter-webp-admin-css' );
	wp_enqueue_script(
		'upload-converter-webp-media-list-js',
		UPLOAD_CONVERTER_WEBP_PLUGIN_URL . 'assets/js/media-list.js',
		array( 'jquery', 'upload-converter-webp-toast' ),
		filemtime( UPLOAD_CONVERTER_WEBP_PLUGIN_DIR . 'assets/js/media-list.js' ),
		true
	);
	wp_localize_script(
		'upload-converter-webp-media-list-js',
		'upload_converter_webp_list',
		array(
			'ajaxurl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'upload_converter_webp_nonce' ),
			'i18n'    => array(
				'convert'          => __( 'Convert to WebP', 'upload-converter-webp' ),
				'working'          => __( 'Converting…', 'upload-converter-webp' ),
				'converted'        => __( 'Converted', 'upload-converter-webp' ),
				'kept'             => __( 'Kept original', 'upload-converter-webp' ),
				/* translators: 1: current image number, 2: total images. */
				'progress'         => __( 'Converting %1$d of %2$d…', 'upload-converter-webp' ),
				'nothingToConvert' => __( 'None of the selected files are JPG or PNG images.', 'upload-converter-webp' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'upload_converter_webp_list_enqueue' );
