<?php
/**
 * Uninstall cleanup.
 *
 * Removes the plugin settings (and the "WebP was larger" notes) from every site. Saved originals in
 * uploads/webp-originals are left in place so no images are lost.
 *
 * @package Upload_Converter_Webp
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete this plugin's options and notes on the current site.
 */
function upload_converter_webp_uninstall_site() {
	$options = array(
		'upload_converter_webp_keep_original',
		'upload_converter_webp_auto_convert',
		'upload_converter_webp_db_version',
		// Left over from builds that used the old "wpturbo" prefix.
		'wpturbo_keep_original',
		'wpturbo_auto_convert',
	);
	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// Only a note that an image was kept because its WebP was larger.
	// The backup records are kept, with the backups, so they can still be restored.
	delete_post_meta_by_key( '_upload_converter_webp_skipped' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $upload_converter_webp_site_id ) {
		switch_to_blog( $upload_converter_webp_site_id );
		upload_converter_webp_uninstall_site();
		restore_current_blog();
	}
} else {
	upload_converter_webp_uninstall_site();
}
