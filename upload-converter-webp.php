<?php
/**
 * Plugin Name:       Upload Converter for WebP
 * Plugin URI:        https://ronybormon.com/
 * Description:       Convert JPG, JPEG and PNG images to WebP automatically on upload, or from the Media Library and the WebP Converter dashboard.
 * Version:           1.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Rony Bormon
 * Author URI:        https://www.linkedin.com/in/rony-bormon
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       upload-converter-webp
 *
 * @package Upload_Converter_Webp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'UPLOAD_CONVERTER_WEBP_VERSION', '1.1' );
define( 'UPLOAD_CONVERTER_WEBP_PLUGIN_FILE', __FILE__ );
define( 'UPLOAD_CONVERTER_WEBP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'UPLOAD_CONVERTER_WEBP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'UPLOAD_CONVERTER_WEBP_PER_PAGE', 56 );
// Upload sub-folders whose images are never converted (see upload_converter_webp_is_excluded()).
// Empty by default: every folder is converted. Use the
// upload_converter_webp_excluded_folders filter to add some.
define( 'UPLOAD_CONVERTER_WEBP_EXCLUDED_FOLDERS', array() );
// Author's Facebook page (website and LinkedIn come from the header above).
define( 'UPLOAD_CONVERTER_WEBP_FACEBOOK_URL', 'https://www.facebook.com/Adhayanrony/' );

require_once UPLOAD_CONVERTER_WEBP_PLUGIN_DIR . 'includes/originals.php';
require_once UPLOAD_CONVERTER_WEBP_PLUGIN_DIR . 'includes/migrate.php';
require_once UPLOAD_CONVERTER_WEBP_PLUGIN_DIR . 'includes/settings.php';
require_once UPLOAD_CONVERTER_WEBP_PLUGIN_DIR . 'includes/auto-convert.php';
require_once UPLOAD_CONVERTER_WEBP_PLUGIN_DIR . 'includes/admin-page.php';
require_once UPLOAD_CONVERTER_WEBP_PLUGIN_DIR . 'includes/list-view.php';
require_once UPLOAD_CONVERTER_WEBP_PLUGIN_DIR . 'includes/sidebar-modal.php';
require_once UPLOAD_CONVERTER_WEBP_PLUGIN_DIR . 'includes/media-grid.php';

/**
 * Register the shared assets: the notification script and the stylesheet.
 *
 * Runs on admin_init so they exist before any screen calls wp_enqueue_media().
 */
function upload_converter_webp_register_assets() {
	wp_register_script(
		'upload-converter-webp-toast',
		UPLOAD_CONVERTER_WEBP_PLUGIN_URL . 'assets/js/toast.js',
		array( 'jquery', 'wp-a11y', 'wp-i18n' ),
		filemtime( UPLOAD_CONVERTER_WEBP_PLUGIN_DIR . 'assets/js/toast.js' ),
		true
	);
	// The notification strings live in toast.js and are translated through wp.i18n.
	wp_set_script_translations( 'upload-converter-webp-toast', 'upload-converter-webp' );
	wp_register_style(
		'upload-converter-webp-admin-css',
		UPLOAD_CONVERTER_WEBP_PLUGIN_URL . 'assets/css/admin.css',
		array(),
		filemtime( UPLOAD_CONVERTER_WEBP_PLUGIN_DIR . 'assets/css/admin.css' )
	);
}
add_action( 'admin_init', 'upload_converter_webp_register_assets' );

/**
 * Load the dashboard script and styles on the WebP Converter page only.
 *
 * @param string $hook_suffix Current admin page.
 */
function upload_converter_webp_enqueue_dashboard_assets( $hook_suffix ) {
	if ( 'toplevel_page_upload-converter-webp' !== $hook_suffix ) {
		return;
	}

	wp_enqueue_style( 'upload-converter-webp-admin-css' );
	wp_enqueue_script(
		'upload-converter-webp-admin-js',
		UPLOAD_CONVERTER_WEBP_PLUGIN_URL . 'assets/js/admin.js',
		array( 'jquery', 'wp-i18n', 'upload-converter-webp-toast' ),
		filemtime( UPLOAD_CONVERTER_WEBP_PLUGIN_DIR . 'assets/js/admin.js' ),
		true
	);
	wp_set_script_translations( 'upload-converter-webp-admin-js', 'upload-converter-webp' );
	wp_localize_script(
		'upload-converter-webp-admin-js',
		'upload_converter_webp_ajax',
		array(
			'ajaxurl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'upload_converter_webp_nonce' ),
			'i18n'    => array(
				/* translators: %d: number of selected images. */
				'selected'    => __( '%d selected', 'upload-converter-webp' ),
				/* translators: 1: images processed so far, 2: total images. */
				'progress'    => __( 'Converting %1$d of %2$d…', 'upload-converter-webp' ),
				'converted'   => __( 'Converted', 'upload-converter-webp' ),
				'convertOne'  => __( 'Convert to WebP', 'upload-converter-webp' ),
				'working'     => __( 'Converting…', 'upload-converter-webp' ),
				'kept'        => __( 'Kept original', 'upload-converter-webp' ),
				'saveError'   => __( 'Could not save the setting. Please try again.', 'upload-converter-webp' ),
				'showDetails' => __( 'Show details', 'upload-converter-webp' ),
				'hideDetails' => __( 'Hide details', 'upload-converter-webp' ),
				'restoring'   => __( 'Restoring…', 'upload-converter-webp' ),
				'restored'    => __( 'Restored', 'upload-converter-webp' ),
				/* translators: %s: file name. */
				'restoredMsg' => __( '%s restored to your Media Library.', 'upload-converter-webp' ),
				'restore'     => __( 'Restore original', 'upload-converter-webp' ),
				'ajaxError'   => __( 'Something went wrong. Please try again.', 'upload-converter-webp' ),
				/* translators: %s: file name. */
				'deleteAsk'   => __( "Delete the original %s?\n\nThe WebP image stays in your Media Library, but the original cannot be restored afterwards.", 'upload-converter-webp' ),
				'deleting'    => __( 'Deleting…', 'upload-converter-webp' ),
				'deleted'     => __( 'Original deleted', 'upload-converter-webp' ),
				/* translators: %s: file name. */
				'deletedMsg'  => __( 'Original %s deleted. The WebP stays in your Media Library.', 'upload-converter-webp' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'upload_converter_webp_enqueue_dashboard_assets' );

/**
 * AJAX: convert one attachment to WebP.
 */
function upload_converter_webp_ajax_convert_single() {
	check_ajax_referer( 'upload_converter_webp_nonce', 'nonce' );

	$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
	if ( ! $id ) {
		wp_send_json_error( __( 'Invalid image ID.', 'upload-converter-webp' ) );
	}
	if ( ! current_user_can( 'edit_post', $id ) ) {
		wp_send_json_error( __( 'You are not allowed to edit this file.', 'upload-converter-webp' ), 403 );
	}

	$result = upload_converter_webp_convert_attachment( $id );
	if ( is_wp_error( $result ) ) {
		if ( 'upload_converter_webp_larger' === $result->get_error_code() ) {
			// Not a failure: the original was smaller, so it was kept.
			wp_send_json_error(
				array(
					'skipped' => true,
					'message' => $result->get_error_message(),
				)
			);
		}
		wp_send_json_error( $result->get_error_message() );
	}

	$before  = $result['before'];
	$after   = $result['after'];
	$percent = $before ? (int) round( ( $before - $after ) / $before * 100 ) : 0;

	if ( $percent >= 0 ) {
		/* translators: %d: how much smaller the file got, in percent. */
		$change = sprintf( __( '%d%% smaller', 'upload-converter-webp' ), $percent );
	} else {
		/* translators: %d: how much larger the file got, in percent. */
		$change = sprintf( __( '%d%% larger', 'upload-converter-webp' ), abs( $percent ) );
	}

	wp_send_json_success(
		array(
			/* translators: 1: size before, 2: size after, 3: change such as "60% smaller". */
			'message' => sprintf( __( 'Converted to WebP: %1$s → %2$s (%3$s)', 'upload-converter-webp' ), size_format( $before, 1 ), size_format( $after, 1 ), $change ),
			'before'  => size_format( $before, 1 ),
			'after'   => size_format( $after, 1 ),
			'percent' => $percent,
			'change'  => $change,
			'bytes'   => array(
				'before' => (int) $before,
				'after'  => (int) $after,
			),
			'file'    => wp_basename( get_attached_file( $id ) ),
			'thumb'   => wp_get_attachment_image_url( $id, 'thumbnail' ),
		)
	);
}
add_action( 'wp_ajax_upload_converter_webp_convert_single', 'upload_converter_webp_ajax_convert_single' );

/**
 * Save a WebP copy of an image next to it.
 *
 * @param string $file_path Absolute path of a JPG/PNG file.
 * @return array Saved file data from WP_Image_Editor::save() (with 'path'),
 *               or [ 'error' => message ] on failure.
 */
function upload_converter_webp_convert_image_to_webp( $file_path ) {
	if ( ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
		return array( 'error' => __( 'This server cannot create WebP images. Ask your host to enable WebP support in Imagick or GD.', 'upload-converter-webp' ) );
	}

	// photo.jpg -> photo.webp (photo-1.webp, photo-2.webp… if taken).
	$dir       = dirname( $file_path );
	$base      = pathinfo( $file_path, PATHINFO_FILENAME );
	$webp_name = $base . '.webp';
	$i         = 1;
	while ( file_exists( path_join( $dir, $webp_name ) ) ) {
		$webp_name = $base . '-' . $i . '.webp';
		++$i;
	}

	$editor = wp_get_image_editor( $file_path );
	if ( is_wp_error( $editor ) ) {
		return array( 'error' => $editor->get_error_message() );
	}

	// Phone photos store their rotation in EXIF. Turn the pixels upright
	// first, as WordPress does for JPEG uploads, so the WebP and its
	// thumbnails are not shown sideways.
	$editor->maybe_exif_rotate();

	$saved = $editor->save( path_join( $dir, $webp_name ), 'image/webp' );
	if ( is_wp_error( $saved ) ) {
		return array( 'error' => $saved->get_error_message() );
	}
	if ( empty( $saved['path'] ) || ! file_exists( $saved['path'] ) ) {
		return array( 'error' => __( 'Failed to create the WebP file.', 'upload-converter-webp' ) );
	}

	return $saved;
}

/**
 * Whether a file sits in an upload folder that is excluded from conversion.
 *
 * Matches whole folder names inside the uploads directory, so "2020" excludes
 * uploads/2020/… but not a file called IMG_2020.jpg.
 *
 * @param string $file Absolute path.
 * @return bool
 */
function upload_converter_webp_is_excluded( $file ) {
	/**
	 * Filters the upload folders whose images are never converted to WebP.
	 *
	 * @param string[] $folders Folder names, e.g. array( '2020', 'acf-images' ). Default empty.
	 */
	$folders = (array) apply_filters( 'upload_converter_webp_excluded_folders', UPLOAD_CONVERTER_WEBP_EXCLUDED_FOLDERS );
	if ( ! $folders ) {
		return false;
	}

	$segments = explode( '/', dirname( upload_converter_webp_uploads_relative_path( $file ) ) );

	return (bool) array_intersect( $segments, array_map( 'strval', $folders ) );
}
