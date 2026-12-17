<?php
/**
 * One-time migration from the old "wpturbo" prefix to "upload_converter_webp".
 *
 * Earlier builds stored their settings and the saved-original data under
 * wpturbo_* names. This moves them to the new names once, so no setting or
 * backup is lost.
 *
 * @package Upload_Converter_Webp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Data version. Raise it and add a step below when stored data changes.
 */
define( 'UPLOAD_CONVERTER_WEBP_DB_VERSION', 2 );

/**
 * Run pending migrations. Cheap on every request: one autoloaded option read.
 */
function upload_converter_webp_maybe_migrate() {
	$version = (int) get_option( 'upload_converter_webp_db_version', 0 );
	if ( $version >= UPLOAD_CONVERTER_WEBP_DB_VERSION ) {
		return;
	}

	if ( $version < 1 ) {
		upload_converter_webp_migrate_from_wpturbo();
	}
	if ( $version < 2 ) {
		upload_converter_webp_protect_backup_folders();
	}

	update_option( 'upload_converter_webp_db_version', UPLOAD_CONVERTER_WEBP_DB_VERSION );
}

/**
 * Add an index.php to every existing backup sub-folder, so their file lists
 * cannot be browsed on servers that allow directory listing.
 */
function upload_converter_webp_protect_backup_folders() {
	$uploads = wp_get_upload_dir();
	$root    = trailingslashit( $uploads['basedir'] ) . UPLOAD_CONVERTER_WEBP_ORIGINALS_DIR;
	$fs      = upload_converter_webp_filesystem();
	if ( ! $fs || ! is_dir( $root ) ) {
		return;
	}

	$dirs = array( $root );
	while ( $dirs ) {
		$dir = array_pop( $dirs );
		if ( ! file_exists( $dir . '/index.php' ) ) {
			$fs->put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n", FS_CHMOD_FILE );
		}
		$dirs = array_merge( $dirs, (array) glob( $dir . '/*', GLOB_ONLYDIR ) );
	}
}
add_action( 'init', 'upload_converter_webp_maybe_migrate', 1 );

/**
 * Move the old wpturbo_* options and post meta to the new names.
 */
function upload_converter_webp_migrate_from_wpturbo() {
	global $wpdb;

	$options = array(
		'wpturbo_auto_convert'  => 'upload_converter_webp_auto_convert',
		'wpturbo_keep_original' => 'upload_converter_webp_keep_original',
	);
	foreach ( $options as $old => $new ) {
		$value = get_option( $old, null );
		if ( null === $value ) {
			continue;
		}
		if ( null === get_option( $new, null ) ) {
			update_option( $new, $value );
		}
		delete_option( $old );
	}

	// Saved originals: rename the meta key in place, keeping every value.
	$old_key = '_wpturbo_original';
	$new_key = UPLOAD_CONVERTER_WEBP_ORIGINAL_META;

	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery -- One-time rename of a meta key; no API does this in bulk.
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", $old_key ) );
	if ( $ids ) {
		$wpdb->update( $wpdb->postmeta, array( 'meta_key' => $new_key ), array( 'meta_key' => $old_key ) );
		foreach ( $ids as $id ) {
			wp_cache_delete( (int) $id, 'post_meta' );
		}
	}
	// phpcs:enable
}
