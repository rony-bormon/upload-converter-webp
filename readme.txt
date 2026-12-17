=== Upload Converter for WebP ===
Contributors: ronybormon
Donate link: https://ronybormon.com/
Tags: webp, image optimization, convert, jpg to webp, png to webp
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Convert JPG and PNG images to WebP on upload or in bulk, keep the originals and restore them any time.

== Description ==

**Upload Converter for WebP** turns your JPG, JPEG and PNG images into WebP, a modern format that is usually much smaller, so your pages load faster.

It uses the image library that WordPress already uses on your server (Imagick or GD). Nothing is sent to an external service.

= Features =

* **Auto convert on upload**: new JPG/PNG uploads are saved as WebP. You can turn this on or off from the dashboard.
* **WebP Converter dashboard**: see how many images are left, pick images and convert them in one go, with a progress bar.
* **Media Library support**:
    * Grid view: a "Convert to WebP" button in Bulk select mode.
    * List view: a "Convert to WebP" bulk action and a link on every JPG/PNG row.
    * Attachment details: a "Convert to WebP" button for a single image.
* **Keep the originals**: the original JPG/PNG is moved to `wp-content/uploads/webp-originals/` and can be restored with one click (**Restore Original** in the attachment details). You can turn this off to delete originals instead. New uploads are saved as WebP only: their JPG/PNG is not kept.
* **Clear results**: after converting, a notification lists every file with its size before and after, and how much space was saved.
* Image sizes (thumbnails, medium, large…) are regenerated as WebP.
* **Links in your posts follow along**: image addresses in post content are updated to the WebP files, and back again when you restore.
* **Never bigger**: if the WebP would be larger than the original, the original is kept.
* Translation ready.

== Installation ==

1. Upload the `upload-converter-webp` folder to `/wp-content/plugins/`, or install the plugin from **Plugins → Add New**.
2. Activate it from the **Plugins** screen.
3. Open **WebP Converter** in the admin menu to see your images and choose your settings.

Your server needs WebP support in Imagick or GD. The dashboard shows whether it is available.

== Frequently Asked Questions ==

= Is automatic conversion turned on? =

Yes, **Auto convert on upload** is on by default. Turn it off on the WebP Converter dashboard if you want new uploads to stay as JPG/PNG.

= Are my original images deleted? =

For new uploads, yes: an uploaded JPG/PNG is saved as WebP only, and the JPG/PNG is not kept. For images already in your Media Library, not by default. With **Original files** turned on, their originals are moved to `wp-content/uploads/webp-originals/` and you can restore them. If you turn it off, originals are deleted after converting and cannot be restored.

= Where can I see the saved originals? =

On the WebP Converter dashboard, open the **Saved originals** tab (or click **View and restore** under "Originals saved"). Each image has **View original**, **Restore** and a delete button.

= How do I restore an original image? =

Click **Restore** in the **Saved originals** tab, or open the image in the Media Library and click **Restore Original** in the attachment details.

= Can I delete the originals to free disk space? =

Yes. In the **Saved originals** tab, click the trash button on an image. The original JPG/PNG is deleted and the WebP stays in your Media Library. This cannot be undone.

= What happens to the images already used in my posts? =

The attachment (and featured images) switch to the new WebP file and its image sizes are regenerated. Image addresses in the content of your posts and pages are updated to the WebP files automatically, and changed back when you restore the original.

Only post content is updated. Page builders or custom fields that store image addresses elsewhere may still point at the old file: re-select the image there, or use a search and replace tool. Developers can turn the update off with the `upload_converter_webp_update_post_content` filter.

= Why was an image kept as JPG/PNG? =

Some images, mostly small or simple PNGs, get bigger as WebP. In that case the WebP is thrown away and the original is kept, and you will see "Kept original" with both sizes. These images no longer show in the dashboard list. Developers can change this with the `upload_converter_webp_skip_larger` filter.

= What if my server does not support WebP? =

The dashboard shows "WebP not supported on this server" and no image is changed. Ask your host to enable WebP support in Imagick or GD.

= Can I skip some folders? =

Yes. By default every folder is converted. Use the `upload_converter_webp_excluded_folders` filter to return a list of upload folder names that should never be converted, for example:

    add_filter( 'upload_converter_webp_excluded_folders', function () {
        return array( 'acf-images' );
    } );

= What is removed when I delete the plugin? =

The plugin settings and the "kept as original" notes. Saved originals in `wp-content/uploads/webp-originals/` are kept so that no image is lost.

== Changelog ==

= 1.1 =
* New: when converting images already in the Media Library, originals are kept in `wp-content/uploads/webp-originals/` and can be restored with one click (setting, on by default). New uploads are saved as WebP only.
* New: "Auto convert on upload" can be turned off on the dashboard (on by default, as before).
* New: "Convert to WebP" button in the Media Library grid (Bulk select) and in the attachment details.
* New: list view converts without reloading the page.
* New: notification after converting, with each file's size before and after.
* New: redesigned WebP Converter dashboard with stats, search and preview.
* New: "Saved originals" tab on the dashboard to view, restore or delete each saved original.
* New: image addresses in post content are updated when an image is converted or restored.
* New: if the WebP would be larger than the original, the original is kept.
* Change: no folders are excluded by default any more (1.0 skipped `2020` and `acf-images`). Use the `upload_converter_webp_excluded_folders` filter to exclude folders.
* Fix: photos taken on phones are no longer saved sideways.
* Fix: the dashboard shows the image library that really writes WebP files (Imagick or GD).
* Fix: images with "2020" in the file name were never converted. Only real excluded folders are skipped now.
* Fix: the bulk action ran twice and could show a wrong count.
* Fix: the "Convert to WebP" row link now shows in the Media Library list view.
* Dev: all code now uses the `upload_converter_webp` prefix. The dashboard address is now `admin.php?page=upload-converter-webp`.
* Requires WordPress 5.8 (first version with WebP support) and PHP 7.4.

= 1.0 =
* Initial release: automatic WebP conversion on upload, dashboard conversion and a Media Library bulk action.

== Upgrade Notice ==

= 1.1 =
Originals are now kept for restore (uses some disk space; can be turned off). Image links in posts update automatically. Folders 2020 and acf-images are no longer skipped. Images converted with 1.0 cannot be restored.
