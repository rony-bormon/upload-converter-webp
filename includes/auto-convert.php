<?php
if (!defined('ABSPATH')) exit;

// Hook into the file upload handler
add_filter('wp_handle_upload', function ($upload) {
    // Allowed image types for conversion
    $allowed_types = ['image/jpeg', 'image/png', 'image/jpg'];
    
    // Proceed only if uploaded file type is allowed
    if (in_array($upload['type'], $allowed_types)) {
        $file_path = $upload['file'];
        
        // Skip conversion if file is in an excluded folder
        foreach (WPTURBO_EXCLUDED_FOLDERS as $folder) {
            if (strpos($file_path, $folder) !== false) {
                return $upload;
            }
        }

        // Try converting the file to WebP format
        $converted = wpturbo_convert_image_to_webp($file_path);
        
        if ($converted && isset($converted['path'])) {
            // Delete the original file using WordPress function
            wp_delete_file($file_path);

            // Update the upload array with new WebP file info
            $upload['file'] = $converted['path'];
            $upload['url']  = str_replace(basename($upload['url']), basename($converted['path']), $upload['url']);
            $upload['type'] = 'image/webp';
        }
    }

    return $upload;
});
