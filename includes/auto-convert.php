<?php
/**
 * Convert JPG/PNG uploads to WebP as they are uploaded.
 *
 * @package Upload_Converter_Webp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Replace an uploaded JPG/PNG with a WebP copy, when auto convert is on.
 *
 * @param array $upload Uploaded file data: file, url and type.
 * @return array
 */
function upload_converter_webp_convert_on_upload( $upload ) {
	if ( ! upload_converter_webp_auto_convert_enabled() || empty( $upload['file'] ) || ! empty( $upload['error'] ) ) {
		return $upload;
	}

	if ( ! in_array( $upload['type'], array( 'image/jpeg', 'image/jpg', 'image/png' ), true ) ) {
		return $upload;
	}

	$file_path = $upload['file'];
	if ( upload_converter_webp_is_excluded( $file_path ) ) {
		return $upload;
	}

	$converted = upload_converter_webp_convert_image_to_webp( $file_path );
	if ( empty( $converted['path'] ) ) {
		return $upload; // Keep the original upload if conversion fails.
	}

	clearstatcache( true, $converted['path'] );
	$before = (int) filesize( $file_path );
	$after  = (int) filesize( $converted['path'] );
	if ( upload_converter_webp_is_larger( $before, $after ) ) {
		// The WebP would be larger: keep the upload as it is and mark it
		// once WordPress creates the attachment.
		wp_delete_file( $converted['path'] );
		$GLOBALS['upload_converter_webp_pending_skipped'][ wp_normalize_path( $file_path ) ] = array(
			'before' => $before,
			'after'  => $after,
		);
		return $upload;
	}

	// A new upload has no history to restore, so its JPG/PNG is not backed
	// up: only the WebP is kept. ("Original files" applies to converting
	// images that are already in the Media Library).
	wp_delete_file( $file_path );

	$upload['file'] = $converted['path'];
	$upload['url']  = trailingslashit( dirname( $upload['url'] ) ) . wp_basename( $converted['path'] );
	$upload['type'] = 'image/webp';

	return $upload;
}
add_filter( 'wp_handle_upload', 'upload_converter_webp_convert_on_upload' );

/**
 * Mark a new attachment whose upload was kept as JPG/PNG because the WebP
 * would have been larger.
 *
 * @param int $id Attachment ID.
 */
function upload_converter_webp_link_pending_skipped( $id ) {
	$key = wp_normalize_path( (string) get_attached_file( $id ) );
	if ( isset( $GLOBALS['upload_converter_webp_pending_skipped'][ $key ] ) ) {
		update_post_meta( $id, UPLOAD_CONVERTER_WEBP_SKIPPED_META, $GLOBALS['upload_converter_webp_pending_skipped'][ $key ] );
		unset( $GLOBALS['upload_converter_webp_pending_skipped'][ $key ] );
	}
}
add_action( 'add_attachment', 'upload_converter_webp_link_pending_skipped' );
