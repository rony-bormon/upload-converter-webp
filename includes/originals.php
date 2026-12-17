<?php
/**
 * Keeping, restoring and cleaning up original (JPG/PNG) files.
 *
 * @package Upload_Converter_Webp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'UPLOAD_CONVERTER_WEBP_ORIGINALS_DIR', 'webp-originals' );
define( 'UPLOAD_CONVERTER_WEBP_ORIGINAL_META', '_upload_converter_webp_original' );
// Set on images that were left as JPG/PNG because the WebP would be larger.
define( 'UPLOAD_CONVERTER_WEBP_SKIPPED_META', '_upload_converter_webp_skipped' );

/**
 * Whether original files should be kept after conversion.
 *
 * @return bool
 */
function upload_converter_webp_keep_original() {
	return '1' === get_option( 'upload_converter_webp_keep_original', '1' );
}

/**
 * Get the WP_Filesystem instance.
 *
 * @return WP_Filesystem_Base|false
 */
function upload_converter_webp_filesystem() {
	global $wp_filesystem;

	if ( ! $wp_filesystem ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
	}

	return $wp_filesystem ? $wp_filesystem : false;
}

/**
 * Path of a file relative to the uploads base directory.
 *
 * @param string $file Absolute path.
 * @return string
 */
function upload_converter_webp_uploads_relative_path( $file ) {
	$uploads = wp_get_upload_dir();
	$base    = trailingslashit( wp_normalize_path( $uploads['basedir'] ) );

	return ltrim( str_replace( $base, '', wp_normalize_path( $file ) ), '/' );
}

/**
 * Move a file into the originals backup folder.
 *
 * @param string $file Absolute path of the original file.
 * @return string|WP_Error Backup path relative to the uploads dir.
 */
function upload_converter_webp_backup_original( $file ) {
	$fs = upload_converter_webp_filesystem();
	if ( ! $fs ) {
		return new WP_Error( 'upload_converter_webp_fs', __( 'Could not access the filesystem.', 'upload-converter-webp' ) );
	}

	$uploads  = wp_get_upload_dir();
	$root_dir = trailingslashit( $uploads['basedir'] ) . UPLOAD_CONVERTER_WEBP_ORIGINALS_DIR;
	$sub_dir  = dirname( upload_converter_webp_uploads_relative_path( $file ) );
	$dest_dir = '.' === $sub_dir ? $root_dir : $root_dir . '/' . $sub_dir;

	if ( ! wp_mkdir_p( $dest_dir ) ) {
		return new WP_Error( 'upload_converter_webp_mkdir', __( 'Could not create the backup folder.', 'upload-converter-webp' ) );
	}

	// Prevent directory listing of the backup folder and each sub-folder.
	$dir = $root_dir;
	foreach ( array_merge( array( '' ), '.' === $sub_dir ? array() : explode( '/', $sub_dir ) ) as $part ) {
		$dir .= '' === $part ? '' : '/' . $part;
		if ( ! file_exists( $dir . '/index.php' ) ) {
			$fs->put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n", FS_CHMOD_FILE );
		}
	}

	$dest = $dest_dir . '/' . wp_unique_filename( $dest_dir, basename( $file ) );
	if ( ! $fs->move( $file, $dest ) ) {
		return new WP_Error( 'upload_converter_webp_move', __( 'Could not move the original file to the backup folder.', 'upload-converter-webp' ) );
	}

	return upload_converter_webp_uploads_relative_path( $dest );
}

/**
 * Delete an attachment's main file, its sub-sizes and its pre-scaled original.
 *
 * @param string     $file Attached file (absolute path).
 * @param array|bool $meta Attachment metadata.
 */
function upload_converter_webp_delete_attachment_files( $file, $meta ) {
	$dir = dirname( $file );

	if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
		foreach ( $meta['sizes'] as $size ) {
			if ( ! empty( $size['file'] ) ) {
				wp_delete_file( path_join( $dir, $size['file'] ) );
			}
		}
	}
	if ( ! empty( $meta['original_image'] ) ) {
		wp_delete_file( path_join( $dir, $meta['original_image'] ) );
	}
	wp_delete_file( $file );
}

/**
 * Point an attachment at a new file and rebuild its metadata.
 *
 * @param int    $id   Attachment ID.
 * @param string $file Absolute path of the new file.
 * @param string $mime Mime type of the new file.
 */
function upload_converter_webp_set_attachment_file( $id, $file, $mime ) {
	update_attached_file( $id, $file );
	wp_update_post(
		array(
			'ID'             => $id,
			'post_mime_type' => $mime,
		)
	);

	require_once ABSPATH . 'wp-admin/includes/image.php';
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
}

/**
 * Whether a WebP should be thrown away because it is not smaller than the original.
 *
 * @param int $before Original size in bytes.
 * @param int $after  WebP size in bytes.
 * @return bool
 */
function upload_converter_webp_is_larger( $before, $after ) {
	/**
	 * Filters whether a WebP that is not smaller than its original is discarded.
	 *
	 * @param bool $skip   True to keep the original instead. Default true.
	 * @param int  $before Original size in bytes.
	 * @param int  $after  WebP size in bytes.
	 */
	return $after >= $before && (bool) apply_filters( 'upload_converter_webp_skip_larger', true, $before, $after );
}

/**
 * Message shown when the original is kept because the WebP would be larger.
 *
 * @param int $before Original size in bytes.
 * @param int $after  WebP size in bytes.
 * @return string
 */
function upload_converter_webp_larger_message( $before, $after ) {
	return sprintf(
		/* translators: 1: original size, 2: WebP size. */
		__( 'The WebP (%2$s) would be larger than the original (%1$s), so the original was kept.', 'upload-converter-webp' ),
		size_format( $before, 1 ),
		size_format( $after, 1 )
	);
}

/**
 * Uploads-relative paths of an attachment's files, keyed by role.
 *
 * Keys: 'full', 'original' (the pre-scaled image) and 'size-{name}'.
 *
 * @param string     $file Attached file (absolute path).
 * @param array|bool $meta Attachment metadata.
 * @return string[]
 */
function upload_converter_webp_attachment_paths( $file, $meta ) {
	$dir   = dirname( upload_converter_webp_uploads_relative_path( $file ) );
	$dir   = '.' === $dir ? '' : $dir . '/';
	$paths = array( 'full' => $dir . wp_basename( $file ) );

	if ( ! empty( $meta['original_image'] ) ) {
		$paths['original'] = $dir . $meta['original_image'];
	}
	if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
		foreach ( $meta['sizes'] as $name => $size ) {
			if ( ! empty( $size['file'] ) ) {
				$paths[ 'size-' . $name ] = $dir . $size['file'];
			}
		}
	}

	return $paths;
}

/**
 * Point image links in post content at an attachment's new files.
 *
 * Each old file is replaced by the new file of the same role (full size,
 * original, or the same image size); a size that no longer exists falls
 * back to the full image. Links are matched on the uploads URL path, so
 * absolute and root-relative URLs are both updated.
 *
 * @param int      $id        Attachment ID.
 * @param string[] $old_paths Paths before the change, from upload_converter_webp_attachment_paths().
 * @param string[] $new_paths Paths after the change.
 * @return int Number of posts updated.
 */
function upload_converter_webp_update_post_links( $id, $old_paths, $new_paths ) {
	/**
	 * Filters whether links in post content are updated when an image is
	 * converted to WebP or restored.
	 *
	 * @param bool $update True to update links. Default true.
	 * @param int  $id     Attachment ID.
	 */
	if ( ! apply_filters( 'upload_converter_webp_update_post_content', true, $id ) ) {
		return 0;
	}

	$uploads = wp_get_upload_dir();
	$prefix  = trailingslashit( (string) wp_parse_url( $uploads['baseurl'], PHP_URL_PATH ) );

	$map   = array();
	$stems = array();
	foreach ( $old_paths as $key => $old ) {
		$new = isset( $new_paths[ $key ] ) ? $new_paths[ $key ] : $new_paths['full'];
		if ( $old === $new ) {
			continue;
		}
		$map[ $prefix . $old ] = $prefix . $new;
		// Same link inside JSON with escaped slashes (some blocks and builders).
		$map[ str_replace( '/', '\/', $prefix . $old ) ] = str_replace( '/', '\/', $prefix . $new );

		// photo-scaled-300x200.jpg -> photo, to find the posts cheaply.
		$stem = preg_replace( '/(-scaled)?(-\d+x\d+)?\.[a-z0-9]+$/i', '', wp_basename( $old ) );
		if ( '' !== $stem ) {
			$stems[ $stem ] = true;
		}
	}
	if ( ! $map ) {
		return 0;
	}

	global $wpdb;

	// One fully prepared query per file name; posts found twice are merged by ID.
	$posts = array();
	foreach ( array_keys( $stems ) as $stem ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The result changes with every conversion, so it is not cached.
		$found = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type NOT IN ( 'revision', 'attachment' ) AND post_content LIKE %s",
				'%' . $wpdb->esc_like( $stem ) . '%'
			)
		);
		foreach ( $found as $post ) {
			$posts[ $post->ID ] = $post;
		}
	}

	$updated = 0;
	foreach ( $posts as $post ) {
		$content = strtr( $post->post_content, $map );
		if ( $content === $post->post_content ) {
			continue;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Updating post content in place, without creating revisions; the post cache is cleared below.
		if ( $wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $post->ID ) ) ) {
			clean_post_cache( (int) $post->ID );
			++$updated;
		}
	}

	return $updated;
}

/**
 * Convert an existing JPG/PNG attachment to WebP.
 *
 * @param int $id Attachment ID.
 * @return array|WP_Error File sizes in bytes: [ 'before' => int, 'after' => int ].
 */
function upload_converter_webp_convert_attachment( $id ) {
	$file = get_attached_file( $id );
	if ( ! $file || ! file_exists( $file ) ) {
		return new WP_Error( 'upload_converter_webp_missing', __( 'File not found.', 'upload-converter-webp' ) );
	}

	$ext = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
	if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'png' ), true ) ) {
		return new WP_Error( 'upload_converter_webp_format', __( 'File format not supported.', 'upload-converter-webp' ) );
	}

	if ( upload_converter_webp_is_excluded( $file ) ) {
		return new WP_Error( 'upload_converter_webp_excluded', __( 'This image is in a folder that is excluded from conversion.', 'upload-converter-webp' ) );
	}

	// Right after an upload WordPress keeps creating the image sizes in the
	// background and saves the metadata when it is done. Converting before
	// then would get the WebP metadata overwritten, so wait for it.
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$age = time() - (int) get_post_time( 'U', true, $id );
	if ( $age < 5 * MINUTE_IN_SECONDS && wp_get_missing_image_subsizes( $id ) ) {
		return new WP_Error( 'upload_converter_webp_busy', __( 'WordPress is still creating the sizes of this new upload. Please try again in a moment.', 'upload-converter-webp' ) );
	}

	$old_meta  = wp_get_attachment_metadata( $id );
	$old_mime  = get_post_mime_type( $id );
	$before    = (int) filesize( $file );
	$converted = upload_converter_webp_convert_image_to_webp( $file );
	if ( ! isset( $converted['path'] ) ) {
		return new WP_Error( 'upload_converter_webp_convert', $converted['error'] ?? __( 'Conversion failed.', 'upload-converter-webp' ) );
	}

	clearstatcache( true, $converted['path'] );
	$after = (int) filesize( $converted['path'] );
	if ( upload_converter_webp_is_larger( $before, $after ) ) {
		// Not worth it: keep the original and remember why.
		wp_delete_file( $converted['path'] );
		update_post_meta(
			$id,
			UPLOAD_CONVERTER_WEBP_SKIPPED_META,
			array(
				'before' => $before,
				'after'  => $after,
			)
		);
		return new WP_Error( 'upload_converter_webp_larger', upload_converter_webp_larger_message( $before, $after ) );
	}

	$old_paths = upload_converter_webp_attachment_paths( $file, $old_meta );

	if ( upload_converter_webp_keep_original() ) {
		// Keep the true original: the pre-scaled image if WordPress scaled it.
		$original = ! empty( $old_meta['original_image'] ) ? path_join( dirname( $file ), $old_meta['original_image'] ) : $file;
		if ( ! file_exists( $original ) ) {
			$original = $file;
		}

		$backup = upload_converter_webp_backup_original( $original );
		if ( is_wp_error( $backup ) ) {
			wp_delete_file( $converted['path'] );
			return $backup;
		}

		update_post_meta(
			$id,
			UPLOAD_CONVERTER_WEBP_ORIGINAL_META,
			array(
				'backup' => $backup,
				'file'   => upload_converter_webp_uploads_relative_path( $original ),
				'mime'   => $old_mime,
			)
		);
	}

	upload_converter_webp_delete_attachment_files( $file, $old_meta );
	upload_converter_webp_set_attachment_file( $id, $converted['path'], 'image/webp' );
	delete_post_meta( $id, UPLOAD_CONVERTER_WEBP_SKIPPED_META );

	upload_converter_webp_update_post_links(
		$id,
		$old_paths,
		upload_converter_webp_attachment_paths( $converted['path'], wp_get_attachment_metadata( $id ) )
	);

	return array(
		'before' => $before,
		'after'  => $after,
	);
}

/**
 * Restore the original JPG/PNG of a converted attachment.
 *
 * @param int $id Attachment ID.
 * @return true|WP_Error
 */
function upload_converter_webp_restore_original( $id ) {
	$data = get_post_meta( $id, UPLOAD_CONVERTER_WEBP_ORIGINAL_META, true );
	if ( empty( $data['backup'] ) || empty( $data['file'] ) ) {
		return new WP_Error( 'upload_converter_webp_no_backup', __( 'No original file is saved for this image.', 'upload-converter-webp' ) );
	}

	$uploads = wp_get_upload_dir();
	$base    = trailingslashit( $uploads['basedir'] );
	$backup  = $base . $data['backup'];
	if ( ! file_exists( $backup ) ) {
		return new WP_Error( 'upload_converter_webp_no_backup', __( 'The original file is missing from the backup folder.', 'upload-converter-webp' ) );
	}

	$fs = upload_converter_webp_filesystem();
	if ( ! $fs ) {
		return new WP_Error( 'upload_converter_webp_fs', __( 'Could not access the filesystem.', 'upload-converter-webp' ) );
	}

	$target_dir = $base . dirname( $data['file'] );
	if ( ! wp_mkdir_p( $target_dir ) ) {
		return new WP_Error( 'upload_converter_webp_mkdir', __( 'Could not create the upload folder.', 'upload-converter-webp' ) );
	}

	$target = $target_dir . '/' . wp_unique_filename( $target_dir, basename( $data['file'] ) );
	if ( ! $fs->move( $backup, $target ) ) {
		return new WP_Error( 'upload_converter_webp_move', __( 'Could not restore the original file.', 'upload-converter-webp' ) );
	}

	$current      = get_attached_file( $id );
	$current_meta = wp_get_attachment_metadata( $id );
	$old_paths    = $current ? upload_converter_webp_attachment_paths( $current, $current_meta ) : array();
	if ( $current && file_exists( $current ) ) {
		upload_converter_webp_delete_attachment_files( $current, $current_meta );
	}

	$mime = ! empty( $data['mime'] ) ? $data['mime'] : wp_check_filetype( $target )['type'];
	upload_converter_webp_set_attachment_file( $id, $target, $mime );
	delete_post_meta( $id, UPLOAD_CONVERTER_WEBP_ORIGINAL_META );

	if ( $old_paths ) {
		upload_converter_webp_update_post_links(
			$id,
			$old_paths,
			upload_converter_webp_attachment_paths( get_attached_file( $id ), wp_get_attachment_metadata( $id ) )
		);
	}

	return true;
}

/**
 * Delete the saved original of a converted attachment, to free disk space.
 *
 * The WebP stays in the Media Library; only the backup JPG/PNG is removed,
 * so the image can no longer be restored.
 *
 * @param int $id Attachment ID.
 * @return true|WP_Error
 */
function upload_converter_webp_delete_original( $id ) {
	$data = get_post_meta( $id, UPLOAD_CONVERTER_WEBP_ORIGINAL_META, true );
	if ( empty( $data['backup'] ) ) {
		return new WP_Error( 'upload_converter_webp_no_backup', __( 'No original file is saved for this image.', 'upload-converter-webp' ) );
	}

	$uploads = wp_get_upload_dir();
	$backup  = trailingslashit( $uploads['basedir'] ) . $data['backup'];
	if ( file_exists( $backup ) ) {
		wp_delete_file( $backup );
		if ( file_exists( $backup ) ) {
			return new WP_Error( 'upload_converter_webp_delete', __( 'Could not delete the original file.', 'upload-converter-webp' ) );
		}
	}

	delete_post_meta( $id, UPLOAD_CONVERTER_WEBP_ORIGINAL_META );

	return true;
}

/**
 * Ignore a late metadata write that still describes the old JPG/PNG files of
 * an image that is now a WebP (for example from an upload that was still
 * creating its sizes when the image was converted). Files it lists that are
 * not part of the WebP are removed, as they are left-overs.
 *
 * @param array $data Metadata about to be saved.
 * @param int   $id   Attachment ID.
 * @return array
 */
function upload_converter_webp_ignore_stale_metadata( $data, $id ) {
	if ( empty( $data['file'] ) || preg_match( '/\.webp$/i', $data['file'] ) ) {
		return $data;
	}
	if ( 'image/webp' !== get_post_mime_type( $id ) || ! preg_match( '/\\.webp$/i', (string) get_attached_file( $id ) ) ) {
		return $data;
	}

	$current = wp_get_attachment_metadata( $id, true );
	if ( empty( $current['file'] ) || ! preg_match( '/\.webp$/i', $current['file'] ) ) {
		return $data;
	}

	$dir  = dirname( (string) get_attached_file( $id ) );
	$keep = upload_converter_webp_attachment_paths( get_attached_file( $id ), $current );
	if ( ! empty( $data['sizes'] ) && is_array( $data['sizes'] ) ) {
		foreach ( $data['sizes'] as $size ) {
			if ( ! empty( $size['file'] ) && ! preg_match( '/\.webp$/i', $size['file'] ) && ! in_array( $size['file'], array_map( 'wp_basename', $keep ), true ) ) {
				wp_delete_file( path_join( $dir, $size['file'] ) );
			}
		}
	}

	return $current;
}
add_filter( 'wp_update_attachment_metadata', 'upload_converter_webp_ignore_stale_metadata', 10, 2 );

// Delete the saved original when its attachment is deleted.
add_action(
	'delete_attachment',
	function ( $id ) {
		$data = get_post_meta( $id, UPLOAD_CONVERTER_WEBP_ORIGINAL_META, true );
		if ( ! empty( $data['backup'] ) ) {
			$uploads = wp_get_upload_dir();
			wp_delete_file( trailingslashit( $uploads['basedir'] ) . $data['backup'] );
		}
	}
);

// AJAX: restore original.
add_action(
	'wp_ajax_upload_converter_webp_restore_original',
	function () {
		check_ajax_referer( 'upload_converter_webp_nonce', 'nonce' );

		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		if ( ! $id ) {
			wp_send_json_error( __( 'Invalid image ID.', 'upload-converter-webp' ) );
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( __( 'You are not allowed to edit this file.', 'upload-converter-webp' ), 403 );
		}

		$result = upload_converter_webp_restore_original( $id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message() );
		}

		wp_send_json_success( __( 'Original image restored.', 'upload-converter-webp' ) );
	}
);

// AJAX: delete a saved original (keeps the WebP).
add_action(
	'wp_ajax_upload_converter_webp_delete_original',
	function () {
		check_ajax_referer( 'upload_converter_webp_nonce', 'nonce' );

		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		if ( ! $id ) {
			wp_send_json_error( __( 'Invalid image ID.', 'upload-converter-webp' ) );
		}
		if ( ! current_user_can( 'edit_post', $id ) || ! current_user_can( 'delete_post', $id ) ) {
			wp_send_json_error( __( 'You are not allowed to edit this file.', 'upload-converter-webp' ), 403 );
		}

		$result = upload_converter_webp_delete_original( $id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message() );
		}

		wp_send_json_success( __( 'Original file deleted.', 'upload-converter-webp' ) );
	}
);
