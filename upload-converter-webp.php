<?php
/**
 * Plugin Name: Upload Converter Webp
 * Plugin URI:  https://adhayanrony.github.io/Portfolio
 * Description: Convert JPG, JPEG, PNG to WebP automatically on upload and via admin UI with AJAX support.
 * Version: 1.0
 * Author: Rony Bormon
 * Author URI: https://www.linkedin.com/in/rony-bormon
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: upload-converter-webp
 */

if (!defined('ABSPATH')) exit;

define('WPTURBO_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WPTURBO_EXCLUDED_FOLDERS', ['2020', 'acf-images']);
define('WPTURBO_PER_PAGE', 50);

// Includes
require_once WPTURBO_PLUGIN_DIR . 'includes/auto-convert.php';
require_once WPTURBO_PLUGIN_DIR . 'includes/admin-page.php';
require_once WPTURBO_PLUGIN_DIR . 'includes/grid-view.php';
require_once WPTURBO_PLUGIN_DIR . 'includes/list-view.php';
require_once WPTURBO_PLUGIN_DIR . 'includes/sidebar-modal.php';

// Register AJAX action
add_action('wp_ajax_wpturbo_convert_single', 'wpturbo_ajax_convert_single');

// Enqueue scripts/styles
add_action('admin_enqueue_scripts', function () {
    wp_enqueue_script('wpturbo-admin-js', plugins_url('assets/js/admin.js', __FILE__), ['jquery'], '1.0', true);
    wp_localize_script('wpturbo-admin-js', 'wpturbo_ajax', [
        'ajaxurl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('wpturbo_nonce'),
    ]);
    wp_enqueue_style(
        'wpturbo-admin-css',
        plugins_url('assets/css/admin.css', __FILE__),
        [],
        filemtime(plugin_dir_path(__FILE__) . 'assets/css/admin.css')
    );
});

// AJAX handler
function wpturbo_ajax_convert_single() {
    check_ajax_referer('wpturbo_nonce', 'nonce');
    $id = intval($_POST['id'] ?? 0);
    if (!$id) wp_send_json_error('Invalid image ID.');
    $file = get_attached_file($id);
    if (!$file || !file_exists($file)) wp_send_json_error('File not found.');
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png'])) wp_send_json_error('File format not supported.');

    $converted = wpturbo_convert_image_to_webp($file);
    if (isset($converted['path'])) {
        wp_delete_file($file); // Fixed: Replaced unlink with wp_delete_file
        update_attached_file($id, $converted['path']);
        wp_send_json_success('Converted to WebP successfully.');
    }
    wp_send_json_error($converted['error'] ?? 'Conversion failed.');
}

// Core conversion function
function wpturbo_convert_image_to_webp($file_path) {
    if (!extension_loaded('imagick') && !extension_loaded('gd')) {
        return ['error' => 'Neither Imagick nor GD extension is enabled.'];
    }

    $info = pathinfo($file_path);
    $dir = $info['dirname'];
    $base = $info['filename'];
    $webp_file = $dir . '/' . $base . '.webp';

    $counter = 1;
    while (file_exists($webp_file)) {
        $webp_file = $dir . '/' . $base . '-' . $counter . '.webp';
        $counter++;
    }

    $editor = wp_get_image_editor($file_path);
    if (is_wp_error($editor)) return ['error' => $editor->get_error_message()];

    $saved = $editor->save($webp_file, 'image/webp');
    if (is_wp_error($saved)) return ['error' => $saved->get_error_message()];
    if (!file_exists($saved['path'])) return ['error' => 'Failed to create WebP file.'];

    return $saved;
}

// Inline JS safely without heredoc
add_action('admin_enqueue_scripts', function($hook_suffix) {
    if ($hook_suffix !== 'upload.php') return;

    wp_enqueue_script(
        'ronybormon-admin-bulk-js',
        plugin_dir_url(__FILE__) . 'assets/js/admin-bulk.js',
        ['jquery'],
        '1.0',
        true
    );

    $inline_js = "
        jQuery(document).ready(function($){
            var \$bulkSelects = $('select[name=\"action\"], select[name=\"action2\"]');
            \$bulkSelects.each(function(){
                var \$select = $(this);
                var \$convertOption = \$select.find('option[value=\"wpturbo_convert_webp\"]');
                var \$deleteOption = \$select.find('option[value=\"delete\"]');

                if (\$convertOption.length && \$deleteOption.length) {
                    \$convertOption.detach();
                    \$deleteOption.after(\$convertOption);
                }
            });
        });
    ";

    wp_add_inline_script('ronybormon-admin-bulk-js', $inline_js);
});
