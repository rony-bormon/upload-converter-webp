<?php
if (!defined('ABSPATH')) exit;

add_action('admin_menu', function () {
    add_menu_page('WebP Converter Pro', 'WebP Converter', 'manage_options', 'webp-converter', 'wpturbo_render_converter_page', 'dashicons-format-image');
});

function wpturbo_render_converter_page() {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');

    // Properly unslash and sanitize _wpnonce and verify nonce for security
    if (isset($_GET['_wpnonce'])) {
        $nonce = sanitize_text_field(wp_unslash($_GET['_wpnonce']));
        if (!wp_verify_nonce($nonce, 'webp_converter_nonce')) {
            wp_die('Security check failed.');
        }
    }

    // Properly unslash and sanitize 'paged' and 's' query vars
    $paged = max(1, intval($_GET['paged'] ?? 1));
    $search = sanitize_text_field(wp_unslash($_GET['s'] ?? ''));

    $args = [
        'post_type'      => 'attachment',
        'post_mime_type' => ['image/jpeg', 'image/png', 'image/webp'],
        'posts_per_page' => defined('WPTURBO_PER_PAGE') ? WPTURBO_PER_PAGE : 50,
        'paged'          => $paged,
        's'              => $search,
    ];

    $images = get_posts($args);
    $jpeg_png = [];
    $webp = [];

    foreach ($images as $img) {
        $file = get_attached_file($img->ID);
        if (!$file || !file_exists($file)) continue;
        $skip = false;
        if (defined('WPTURBO_EXCLUDED_FOLDERS') && is_array(WPTURBO_EXCLUDED_FOLDERS)) {
            foreach (WPTURBO_EXCLUDED_FOLDERS as $folder) {
                if (strpos($file, $folder) !== false) $skip = true;
            }
        }
        if ($skip) continue;

        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if ($ext === 'webp') $webp[] = $img;
        else $jpeg_png[] = $img;
    }
?>
<div class="wrap">
    <h1>WebP Converter</h1>
    <form method="get" style="margin-bottom:15px;">
        <input type="hidden" name="page" value="webp-converter" />
        <input type="text" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Search images" style="width:300px;" />
        <input type="submit" class="button" value="Search" />
    </form>

    <button id="wpturbo-select-all" class="button">Select All</button>
    <button id="wpturbo-deselect-all" class="button">Deselect All</button>
    <button id="wpturbo-convert-selected" class="button button-primary">Convert Selected</button>

    <div id="wpturbo-status" style="margin-top:20px; max-height:300px; overflow-y:auto; border:1px solid #ddd; padding:10px; background:#fff;"></div>

    <form id="wpturbo-selector" style="margin-top:15px; display:grid; grid-template-columns:repeat(auto-fill,minmax(120px,1fr)); gap:20px;">
        <?php foreach ($jpeg_png as $img):
            $thumb = wp_get_attachment_image_url($img->ID, 'thumbnail');
            $full = wp_get_attachment_url($img->ID);
            $title = basename(get_attached_file($img->ID));
        ?>
        <div style="border:1px solid #ccc; padding:10px; border-radius:6px; background:#fafafa; position:relative;">
            <label style="position:absolute; top:5px; right:5px;">
                <input type="checkbox" name="selected[]" value="<?php echo esc_attr($img->ID); ?>" />
            </label>
            <img src="<?php echo esc_url($thumb); ?>" data-full-url="<?php echo esc_url($full); ?>" style="max-width:100%;" class="wpturbo-lightbox-trigger" />
            <small title="<?php echo esc_attr($title); ?>" style="display:block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?php echo esc_html($title); ?></small>
        </div>
        <?php endforeach; ?>
    </form>
</div>

<div id="wpturbo-lightbox-overlay" style="display:none; position:fixed; top:0; left:0; width:100vw; height:100vh; background:rgba(0,0,0,0.85); z-index:999999; justify-content:center; align-items:center;">
    <div id="wpturbo-lightbox-content" style="max-width:80vw; max-height:80vh; background:#fff; padding:15px; border-radius:10px;">
        <img id="wpturbo-lightbox-image" src="" alt="" style="max-width:100%; max-height:70vh;" />
        <div id="wpturbo-lightbox-title" style="margin-top:15px; text-align:center; font-weight:bold; color:#333;"></div>
    </div>
    <div id="wpturbo-lightbox-close" style="position:fixed; top:5vh; right:5vw; font-size:28px; background:#000; color:#fff; padding:5px 10px; border-radius:50%; cursor:pointer;">×</div>
</div>

<?php
}
