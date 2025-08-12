<?php
if (!defined('ABSPATH')) {
    exit;
}

// ✅ Add "Convert to WebP" option in Bulk Actions
add_filter('bulk_actions-upload', function ($bulk_actions) {
    $bulk_actions['wpturbo_convert_webp'] = 'Convert to WebP';
    return $bulk_actions;
});

// ✅ Handle Bulk Action
add_filter('handle_bulk_actions-upload', function ($redirect_url, $action, $post_ids) {
    if ($action !== 'wpturbo_convert_webp') {
        return $redirect_url;
    }

    $converted = 0;
    $errors = [];

    foreach ($post_ids as $id) {
        $file = get_attached_file($id);
        if (!$file || !file_exists($file)) {
            continue;
        }

        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
            continue;
        }

        $result = wpturbo_convert_image_to_webp($file);
        if (isset($result['path'])) {
            wp_delete_file($file); // safer than unlink()
            update_attached_file($id, $result['path']);
            $converted++;
        } else {
            $error_msg = isset($result['error']) ? $result['error'] : 'Conversion failed';
            $errors[] = basename($file) . ': ' . $error_msg;
        }
    }

    // Pass results via query string
    $redirect_url = add_query_arg('wpturbo_conv_count', $converted, $redirect_url);

    if (!empty($errors)) {
        $redirect_url = add_query_arg('wpturbo_conv_errors', urlencode(implode(', ', $errors)), $redirect_url);
    }

    // Add nonce to secure notice display
    $redirect_url = add_query_arg('_wpturbo_nonce', wp_create_nonce('wpturbo_bulk_action'), $redirect_url);

    return $redirect_url;
}, 10, 3);

// ✅ Show success/error messages in admin notices
add_action('admin_notices', function () {
    if (empty($_GET['_wpturbo_nonce'])) {
        return;
    }

    $nonce = sanitize_text_field(wp_unslash($_GET['_wpturbo_nonce']));

    if (!wp_verify_nonce($nonce, 'wpturbo_bulk_action')) {
        return;
    }

    if (!empty($_GET['wpturbo_conv_count'])) {
        $count = intval($_GET['wpturbo_conv_count']);
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($count) . ' images converted to WebP successfully.</p></div>';
    }

    if (!empty($_GET['wpturbo_conv_errors'])) {
        $errors_raw = isset($_GET['wpturbo_conv_errors']) ? wp_unslash($_GET['wpturbo_conv_errors']) : '';
        $errors = sanitize_textarea_field($errors_raw);
        if (!empty($errors)) {
            echo '<div class="notice notice-error is-dismissible"><p>Errors: ' . esc_html($errors) . '</p></div>';
        }
    }
});

// ✅ Load JS only on Media Library (upload.php)
add_action('admin_enqueue_scripts', function ($hook_suffix) {
    if ($hook_suffix !== 'upload.php') {
        return;
    }

    // Register script with empty src, version '1.0', and load in footer (true)
    wp_register_script('ronybormon-admin-bulk-js', '', [], '1.0', true);
    wp_enqueue_script('ronybormon-admin-bulk-js');

    // Inline JS moved from heredoc to normal string
    $inline_js = "jQuery(document).ready(function($){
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
    });";

    wp_add_inline_script('ronybormon-admin-bulk-js', $inline_js);
});
