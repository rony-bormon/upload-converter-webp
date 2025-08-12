<?php
if (!defined('ABSPATH')) exit;

// Add button to Attachment Details modal
add_filter('attachment_fields_to_edit', function ($form_fields, $post) {
    $file = get_attached_file($post->ID);
    if (!$file || !file_exists($file)) return $form_fields;

    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png'])) return $form_fields;

    $button = '<button class="button" type="button" id="wpturbo-convert-sidebar" data-id="' . esc_attr($post->ID) . '">Convert to WebP</button>';
    $form_fields['wpturbo_convert'] = [
        'label' => 'WebP Conversion',
        'input' => 'html',
        'html'  => $button . '<div id="wpturbo-convert-msg" style="margin-top:5px;"></div>',
    ];

    return $form_fields;
}, 10, 2);

// Enqueue JS file and pass nonce safely
add_action('admin_enqueue_scripts', function ($hook) {
    $screen = get_current_screen();
    if ($screen && $screen->base === 'upload') {
        // Adjust path according to your plugin folder structure
        wp_enqueue_script('wpturbo-sidebar-modal-js', plugin_dir_url(__FILE__) . 'js/sidebar-modal.js', ['jquery'], '1.0', true);
        
        // Pass nonce to JS safely
        wp_localize_script('wpturbo-sidebar-modal-js', 'wpturbo_vars', [
            'nonce' => esc_attr(wp_create_nonce('wpturbo_nonce')),
            'ajaxurl' => admin_url('admin-ajax.php'),
        ]);
    }
});
