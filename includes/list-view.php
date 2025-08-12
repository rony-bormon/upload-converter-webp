<?php
if (!defined('ABSPATH')) {
    exit;
}

// ✅ Add Bulk action
add_filter('bulk_actions-upload', function ($bulk_actions) {
    $bulk_actions['wpturbo_convert_webp'] = 'Convert to WebP';
    return $bulk_actions;
});

// ✅ Bulk action handler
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
            wp_delete_file($file); // ✅ unlink() removed
            update_attached_file($id, $result['path']);
            $converted++;
        } else {
            $error_msg = isset($result['error']) ? $result['error'] : 'Conversion failed';
            $errors[] = basename($file) . ': ' . $error_msg;
        }
    }

    $redirect_url = add_query_arg('wpturbo_conv_count', $converted, $redirect_url);
    if (!empty($errors)) {
        $redirect_url = add_query_arg('wpturbo_conv_errors', urlencode(implode(', ', $errors)), $redirect_url);
    }

    // ✅ Add nonce
    $redirect_url = add_query_arg('_wpturbo_nonce', wp_create_nonce('wpturbo_bulk_action'), $redirect_url);

    return $redirect_url;
}, 10, 3);

// ✅ Show success/error notices with proper sanitization and unslash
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
        $errors_raw = wp_unslash($_GET['wpturbo_conv_errors']);
        $errors_decoded = urldecode($errors_raw);
        $errors = sanitize_textarea_field($errors_decoded);

        if (!empty($errors)) {
            echo '<div class="notice notice-error is-dismissible"><p>Errors: ' . esc_html($errors) . '</p></div>';
        }
    }
});

// ✅ Add "Convert to WebP" link to each image row in List View
add_filter('post_row_actions', function ($actions, $post) {
    if ($post->post_type !== 'attachment') {
        return $actions;
    }

    $file = get_attached_file($post->ID);
    if (!$file || !file_exists($file)) {
        return $actions;
    }

    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
        return $actions;
    }

    $new_actions = [];
    foreach ($actions as $key => $action) {
        $new_actions[$key] = $action;
        if ($key === 'download') {
            $new_actions['wpturbo_convert_webp'] = '<a href="#" class="wpturbo-convert-single" data-id="' . esc_attr($post->ID) . '" style="color:#0073aa;">Convert to WebP</a>';
        }
    }

    return $new_actions;
}, 10, 2);

// ✅ Enqueue JavaScript with inline script (no heredoc)
add_action('admin_enqueue_scripts', function ($hook_suffix) {
    if ($hook_suffix !== 'upload.php') {
        return;
    }

    // Add version '1.0' and load in footer (true)
    wp_register_script('ronybormon-listview-js', '', [], '1.0', true);
    wp_enqueue_script('ronybormon-listview-js');

    $nonce = wp_create_nonce('wpturbo_nonce');

    $inline_js = "jQuery(function ($) {
        $('.wpturbo-convert-single').on('click', function (e) {
            e.preventDefault();
            const link = $(this);
            const id = link.data('id');
            if (!id) return;

            link.text('Converting...');
            $.post(ajaxurl, {
                action: 'wpturbo_convert_single',
                id: id,
                nonce: '{$nonce}'
            }, function (res) {
                if (res.success) {
                    link.replaceWith('<span style=\"color:green;\">✔ Converted</span>');
                } else {
                    link.text('Convert to WebP');
                    alert(res.data);
                }
            }).fail(function () {
                link.text('Convert to WebP');
                alert('AJAX error');
            });
        });
    });";

    wp_add_inline_script('ronybormon-listview-js', $inline_js);
});
