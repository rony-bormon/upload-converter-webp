<?php
/**
 * WebP Converter dashboard page.
 *
 * @package Upload_Converter_Webp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin menu icon: the plugin logo as a single-colour SVG.
 * WordPress recolours it to match the admin colour scheme.
 *
 * @return string
 */
function upload_converter_webp_menu_icon() {
	$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="24 14 80 80"><g fill="black">'
		. '<path d="M64 15 L84 37 H70.5 V55 H57.5 V37 H44 Z"/>'
		. '<path fill-rule="evenodd" d="M41 51h46a5 5 0 0 1 5 5v35a5 5 0 0 1-5 5H41a5 5 0 0 1-5-5V56a5 5 0 0 1 5-5zm1.5 5.5v34h43v-34z"/>'
		. '<circle cx="76" cy="66" r="5"/>'
		. '<path d="M41 91 V85 L57 67 L70 80 L75 75.5 L87 87.5 V91 Z"/>'
		. '</g></svg>';

	return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
}

add_action(
	'admin_menu',
	function () {
		add_menu_page(
			__( 'WebP Converter', 'upload-converter-webp' ),
			__( 'WebP Converter', 'upload-converter-webp' ),
			'manage_options',
			'upload-converter-webp',
			'upload_converter_webp_render_converter_page',
			upload_converter_webp_menu_icon()
		);
	}
);

/**
 * Human readable size of a file, or an empty string.
 *
 * @param string $file Absolute path.
 * @return string
 */
function upload_converter_webp_file_size( $file ) {
	return ( $file && file_exists( $file ) ) ? size_format( filesize( $file ), 1 ) : '';
}

/**
 * Print a file name that is cut in the middle when it is too long, so its
 * end (e.g. "-scaled.jpg") always stays visible.
 *
 * @param string $name File name.
 */
function upload_converter_webp_render_file_name( $name ) {
	$tail = preg_match( '/.{0,8}\.[a-z0-9]+$/i', $name, $match ) ? $match[0] : '';
	?>
	<span class="upload-converter-webp-item__name" title="<?php echo esc_attr( $name ); ?>"><span class="upload-converter-webp-item__stem"><?php echo esc_html( substr( $name, 0, strlen( $name ) - strlen( $tail ) ) ); ?></span><span class="upload-converter-webp-item__tail"><?php echo esc_html( $tail ); ?></span></span>
	<?php
}

/**
 * Numbers shown in the stat cards.
 *
 * @return array
 */
function upload_converter_webp_dashboard_stats() {
	$counts = (array) wp_count_attachments();
	$jpg    = (int) ( $counts['image/jpeg'] ?? 0 );
	$png    = (int) ( $counts['image/png'] ?? 0 );
	$webp   = (int) ( $counts['image/webp'] ?? 0 );

	$backups = new WP_Query(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => UPLOAD_CONVERTER_WEBP_ORIGINAL_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		)
	);

	// JPG/PNG images left as they are because the WebP would be larger.
	$kept = new WP_Query(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => array( 'image/jpeg', 'image/png' ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => UPLOAD_CONVERTER_WEBP_SKIPPED_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		)
	);

	$total   = $jpg + $png + $webp;
	$percent = $total ? round( $webp / $total * 100 ) : 0;

	return array(
		'pending' => max( 0, $jpg + $png - (int) $kept->found_posts ),
		'kept'    => (int) $kept->found_posts,
		'webp'    => $webp,
		'backups' => (int) $backups->found_posts,
		'percent' => $percent,
		'jpg'     => $jpg,
		'png'     => $png,
	);
}

/**
 * Name of the image library WordPress uses to write WebP files.
 *
 * Follows the same order as WordPress itself (the wp_image_editors list),
 * so the badge shows the library that really does the work.
 *
 * @return string "Imagick", "GD", another editor's class name, or "" if none.
 */
function upload_converter_webp_image_engine() {
	if ( ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
		return ''; // Also loads the core editor classes.
	}

	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
	$editors = (array) apply_filters( 'wp_image_editors', array( 'WP_Image_Editor_Imagick', 'WP_Image_Editor_GD' ) );
	foreach ( $editors as $editor ) {
		if ( ! is_string( $editor ) || ! class_exists( $editor ) ) {
			continue;
		}
		if ( ! call_user_func( array( $editor, 'test' ), array( 'mime_type' => 'image/webp' ) ) ) {
			continue;
		}
		if ( ! call_user_func( array( $editor, 'supports_mime_type' ), 'image/webp' ) ) {
			continue;
		}

		return str_replace( 'WP_Image_Editor_', '', $editor );
	}

	return '';
}

/**
 * Author website and LinkedIn links for the dashboard header.
 *
 * The URLs come from the plugin header (Plugin URI and Author URI), so they
 * only need to be changed in one place.
 */
function upload_converter_webp_render_author_links() {
	$header = get_file_data(
		UPLOAD_CONVERTER_WEBP_PLUGIN_FILE,
		array(
			'website'  => 'Plugin URI',
			'linkedin' => 'Author URI',
			'author'   => 'Author',
		)
	);

	$links = array(
		array(
			'url'   => $header['website'],
			'icon'  => 'dashicons-admin-site-alt3',
			'label' => __( 'Website', 'upload-converter-webp' ),
			'class' => 'is-website',
		),
		array(
			'url'   => $header['linkedin'],
			'icon'  => 'dashicons-linkedin',
			'label' => __( 'LinkedIn', 'upload-converter-webp' ),
			'class' => 'is-linkedin',
		),
		array(
			'url'   => UPLOAD_CONVERTER_WEBP_FACEBOOK_URL,
			'icon'  => 'dashicons-facebook-alt',
			'label' => __( 'Facebook', 'upload-converter-webp' ),
			'class' => 'is-facebook',
		),
	);
	?>
	<div class="upload-converter-webp-author">
		<?php if ( $header['author'] ) : ?>
			<span class="upload-converter-webp-author__by">
				<?php
				/* translators: %s: plugin author name. */
				echo wp_kses( sprintf( __( 'by %s', 'upload-converter-webp' ), '<strong>' . esc_html( $header['author'] ) . '</strong>' ), array( 'strong' => array() ) );
				?>
			</span>
		<?php endif; ?>
		<?php foreach ( $links as $link ) : ?>
			<?php
			if ( ! $link['url'] ) {
				continue;
			}
			?>
			<a class="upload-converter-webp-author__link <?php echo esc_attr( $link['class'] ); ?>" href="<?php echo esc_url( $link['url'] ); ?>" target="_blank" rel="noopener noreferrer">
				<span class="dashicons <?php echo esc_attr( $link['icon'] ); ?>" aria-hidden="true"></span>
				<?php echo esc_html( $link['label'] ); ?>
				<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'upload-converter-webp' ); ?></span>
			</a>
		<?php endforeach; ?>
	</div>
	<?php
}

/**
 * Dashboard URL for a view ("convert" or "originals").
 *
 * @param string $view View name.
 * @return string
 */
function upload_converter_webp_view_url( $view ) {
	$args = array( 'page' => 'upload-converter-webp' );
	if ( 'originals' === $view ) {
		$args['view'] = 'originals';
	}

	return add_query_arg( $args, admin_url( 'admin.php' ) );
}

/**
 * Tabs above the image grid: images to convert and saved originals.
 *
 * @param string $view  Current view.
 * @param array  $stats Dashboard stats.
 */
function upload_converter_webp_render_tabs( $view, $stats ) {
	$tabs = array(
		'convert'   => array( __( 'JPG & PNG images', 'upload-converter-webp' ), $stats['pending'], 'pending' ),
		'originals' => array( __( 'Saved originals', 'upload-converter-webp' ), $stats['backups'], 'backups' ),
	);
	?>
	<nav class="upload-converter-webp-tabs" aria-label="<?php esc_attr_e( 'Image lists', 'upload-converter-webp' ); ?>">
		<?php foreach ( $tabs as $key => $tab ) : ?>
			<a class="upload-converter-webp-tab<?php echo $key === $view ? ' is-active' : ''; ?>" href="<?php echo esc_url( upload_converter_webp_view_url( $key ) ); ?>"<?php echo $key === $view ? ' aria-current="page"' : ''; ?>>
				<?php echo esc_html( $tab[0] ); ?>
				<span class="upload-converter-webp-tab__count" data-stat="<?php echo esc_attr( $tab[2] ); ?>"><?php echo esc_html( number_format_i18n( $tab[1] ) ); ?></span>
			</a>
		<?php endforeach; ?>
	</nav>
	<?php
}

/**
 * "Delete original" icon button for a saved-originals card.
 */
function upload_converter_webp_render_delete_button() {
	?>
	<button type="button" class="button button-small upload-converter-webp-delete-original" title="<?php esc_attr_e( 'Delete original (keeps the WebP)', 'upload-converter-webp' ); ?>">
		<span class="dashicons dashicons-trash" aria-hidden="true"></span>
		<span class="screen-reader-text"><?php esc_html_e( 'Delete original (keeps the WebP)', 'upload-converter-webp' ); ?></span>
	</button>
	<?php
}

/**
 * Grid of converted images whose original JPG/PNG is saved, with
 * "View original" and "Restore" for each.
 *
 * @param int    $paged  Page number.
 * @param string $search Search words.
 */
function upload_converter_webp_render_originals( $paged, $search ) {
	$query = new WP_Query(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => UPLOAD_CONVERTER_WEBP_PER_PAGE,
			'paged'          => $paged,
			's'              => $search,
			'meta_key'       => UPLOAD_CONVERTER_WEBP_ORIGINAL_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		)
	);

	if ( ! $query->have_posts() ) {
		?>
		<div class="upload-converter-webp-empty">
			<span class="upload-converter-webp-empty__icon"><span class="dashicons dashicons-backup" aria-hidden="true"></span></span>
			<?php if ( $search ) : ?>
				<h3><?php esc_html_e( 'No saved originals match your search.', 'upload-converter-webp' ); ?></h3>
			<?php else : ?>
				<h3><?php esc_html_e( 'No originals saved yet', 'upload-converter-webp' ); ?></h3>
				<p><?php esc_html_e( 'When you convert images from your Media Library with "Original files" turned on, their JPG/PNG originals are listed here.', 'upload-converter-webp' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
		return;
	}

	$uploads = wp_get_upload_dir();
	?>
	<p class="upload-converter-webp-originals-intro">
		<?php
		/* translators: %s: folder name. */
		echo esc_html( sprintf( __( 'These images were converted to WebP. Their original files are saved in uploads/%s. View an original, restore it to put the JPG/PNG back in your Media Library, or delete it to free disk space (the WebP stays).', 'upload-converter-webp' ), UPLOAD_CONVERTER_WEBP_ORIGINALS_DIR ) );
		?>
	</p>
	<div class="upload-converter-webp-toolbar">
		<label class="upload-converter-webp-select-all">
			<input type="checkbox" id="upload-converter-webp-originals-select-all" />
			<?php esc_html_e( 'Select all on this page', 'upload-converter-webp' ); ?>
		</label>
		<span class="upload-converter-webp-selected-count" id="upload-converter-webp-originals-count" aria-live="polite"></span>
		<span class="upload-converter-webp-toolbar__actions">
			<button type="button" id="upload-converter-webp-restore-selected" class="button" disabled>
				<span class="dashicons dashicons-backup" aria-hidden="true"></span>
				<span class="upload-converter-webp-toolbar__label"><?php esc_html_e( 'Restore selected', 'upload-converter-webp' ); ?></span>
			</button>
			<button type="button" id="upload-converter-webp-delete-selected" class="button upload-converter-webp-button-danger" disabled>
				<span class="dashicons dashicons-trash" aria-hidden="true"></span>
				<span class="upload-converter-webp-toolbar__label"><?php esc_html_e( 'Delete selected', 'upload-converter-webp' ); ?></span>
			</button>
		</span>
	</div>
	<ul class="upload-converter-webp-grid upload-converter-webp-grid--originals" id="upload-converter-webp-originals">
		<?php
		foreach ( $query->posts as $img ) :
			$data   = get_post_meta( $img->ID, UPLOAD_CONVERTER_WEBP_ORIGINAL_META, true );
			$backup = ! empty( $data['backup'] ) ? trailingslashit( $uploads['basedir'] ) . $data['backup'] : '';
			$exists = $backup && file_exists( $backup );
			$name   = ! empty( $data['file'] ) ? wp_basename( $data['file'] ) : wp_basename( $backup );
			$ext    = strtoupper( pathinfo( $name, PATHINFO_EXTENSION ) );
			$ext    = 'JPEG' === $ext ? 'JPG' : $ext;
			$url    = $exists ? trailingslashit( $uploads['baseurl'] ) . str_replace( '%2F', '/', rawurlencode( $data['backup'] ) ) : '';
			$thumb  = wp_get_attachment_image_url( $img->ID, 'medium' );
			$sizes  = $exists
				/* translators: 1: original file size, 2: WebP file size. */
				? sprintf( __( 'Original %1$s · WebP %2$s', 'upload-converter-webp' ), size_format( filesize( $backup ), 1 ), upload_converter_webp_file_size( get_attached_file( $img->ID ) ) )
				: __( 'The original file is missing from the backup folder.', 'upload-converter-webp' );
			?>
			<li class="upload-converter-webp-item is-original<?php echo $exists ? '' : ' is-missing'; ?>" data-id="<?php echo esc_attr( $img->ID ); ?>">
				<label class="upload-converter-webp-item__select">
					<input type="checkbox" value="<?php echo esc_attr( $img->ID ); ?>" />
					<span class="screen-reader-text">
						<?php
						/* translators: %s: file name. */
						echo esc_html( sprintf( __( 'Select %s', 'upload-converter-webp' ), $name ) );
						?>
					</span>
				</label>
				<div class="upload-converter-webp-item__thumb">
					<img src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy" />
					<span class="upload-converter-webp-item__ext upload-converter-webp-item__ext--<?php echo esc_attr( strtolower( $ext ) ); ?>"><?php echo esc_html( $ext ); ?></span>
					<?php if ( $exists ) : ?>
						<button type="button" class="upload-converter-webp-item__preview" data-full-url="<?php echo esc_url( $url ); ?>" data-title="<?php echo esc_attr( $name ); ?>">
							<span class="dashicons dashicons-search" aria-hidden="true"></span>
							<span class="screen-reader-text"><?php esc_html_e( 'View original', 'upload-converter-webp' ); ?></span>
						</button>
					<?php endif; ?>
					<span class="upload-converter-webp-item__status" aria-hidden="true"></span>
				</div>
				<div class="upload-converter-webp-item__info">
					<?php upload_converter_webp_render_file_name( $name ); ?>
					<span class="upload-converter-webp-item__meta"><?php echo esc_html( $sizes ); ?></span>
					<?php if ( $exists ) : ?>
						<span class="upload-converter-webp-item__actions">
							<button type="button" class="button button-small upload-converter-webp-view-original" title="<?php esc_attr_e( 'View original', 'upload-converter-webp' ); ?>"><span aria-hidden="true"><?php echo esc_html_x( 'View', 'view the original image', 'upload-converter-webp' ); ?></span><span class="screen-reader-text"><?php esc_html_e( 'View original', 'upload-converter-webp' ); ?></span></button>
							<button type="button" class="button button-small upload-converter-webp-restore"><?php esc_html_e( 'Restore', 'upload-converter-webp' ); ?></button>
							<?php upload_converter_webp_render_delete_button(); ?>
						</span>
					<?php else : ?>
						<span class="upload-converter-webp-item__actions">
							<?php upload_converter_webp_render_delete_button(); ?>
						</span>
					<?php endif; ?>
				</div>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php
	$pagination = paginate_links(
		array(
			'base'      => add_query_arg( 'paged', '%#%' ),
			'format'    => '',
			'current'   => $paged,
			'total'     => $query->max_num_pages,
			'prev_text' => '&lsaquo;',
			'next_text' => '&rsaquo;',
		)
	);
	if ( $pagination ) {
		echo '<div class="upload-converter-webp-pagination">' . wp_kses_post( $pagination ) . '</div>';
	}
}

/**
 * Render the dashboard page.
 */
function upload_converter_webp_render_converter_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'upload-converter-webp' ) );
	}

	// Read-only list filters, no state is changed.
	$paged  = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$view   = isset( $_GET['view'] ) && 'originals' === $_GET['view'] ? 'originals' : 'convert'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	$query = new WP_Query(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => array( 'image/jpeg', 'image/png' ),
			'posts_per_page' => UPLOAD_CONVERTER_WEBP_PER_PAGE,
			'paged'          => $paged,
			's'              => $search,
			// Leave out images kept as JPG/PNG because the WebP was larger.
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => UPLOAD_CONVERTER_WEBP_SKIPPED_META,
					'compare' => 'NOT EXISTS',
				),
			),
		)
	);

	$stats        = upload_converter_webp_dashboard_stats();
	$engine       = upload_converter_webp_image_engine();
	$webp_support = '' !== $engine;
	?>
	<div class="wrap upload-converter-webp-wrap">
		<div class="upload-converter-webp-topbar">
			<div class="upload-converter-webp-brand">
				<img class="upload-converter-webp-brand__logo" src="<?php echo esc_url( UPLOAD_CONVERTER_WEBP_PLUGIN_URL . 'assets/images/logo.svg' ); ?>" width="40" height="40" alt="" />
				<div>
					<h1 class="upload-converter-webp-brand__name">
						<?php esc_html_e( 'WebP Converter', 'upload-converter-webp' ); ?>
						<span class="upload-converter-webp-version">v<?php echo esc_html( UPLOAD_CONVERTER_WEBP_VERSION ); ?></span>
					</h1>
					<p class="upload-converter-webp-brand__tagline"><?php esc_html_e( 'Convert JPG and PNG images to WebP for a faster site.', 'upload-converter-webp' ); ?></p>
				</div>
			</div>
			<div class="upload-converter-webp-topbar__side">
				<div class="upload-converter-webp-engine <?php echo $webp_support ? 'is-ok' : 'is-error'; ?>">
					<span class="upload-converter-webp-dot" aria-hidden="true"></span>
					<?php
					if ( $webp_support ) {
						/* translators: %s: image library name (Imagick or GD). */
						echo esc_html( sprintf( __( '%s · WebP supported', 'upload-converter-webp' ), $engine ) );
					} else {
						esc_html_e( 'WebP not supported on this server', 'upload-converter-webp' );
					}
					?>
				</div>
				<?php upload_converter_webp_render_author_links(); ?>
			</div>
		</div>

		<hr class="wp-header-end" />
		<?php settings_errors(); ?>

		<?php if ( ! $webp_support ) : ?>
			<div class="notice notice-error"><p><?php esc_html_e( 'Your server cannot create WebP images. Ask your host to enable WebP support in Imagick or GD.', 'upload-converter-webp' ); ?></p></div>
		<?php endif; ?>

		<div class="upload-converter-webp-stats">
			<div class="upload-converter-webp-stat">
				<span class="upload-converter-webp-stat__label"><?php esc_html_e( 'Pending', 'upload-converter-webp' ); ?></span>
				<span class="upload-converter-webp-stat__value" data-stat="pending"><?php echo esc_html( number_format_i18n( $stats['pending'] ) ); ?></span>
				<span class="upload-converter-webp-stat__sub">
					<?php
					/* translators: 1: number of JPG images, 2: number of PNG images. */
					echo esc_html( sprintf( __( '%1$s JPG · %2$s PNG', 'upload-converter-webp' ), number_format_i18n( $stats['jpg'] ), number_format_i18n( $stats['png'] ) ) );
					if ( $stats['kept'] ) {
						echo ' · ';
						/* translators: %s: number of images kept as JPG/PNG because the WebP would be larger. */
						echo esc_html( sprintf( _n( '%s kept as original', '%s kept as original', $stats['kept'], 'upload-converter-webp' ), number_format_i18n( $stats['kept'] ) ) );
					}
					?>
				</span>
			</div>
			<div class="upload-converter-webp-stat">
				<span class="upload-converter-webp-stat__label"><?php esc_html_e( 'WebP images', 'upload-converter-webp' ); ?></span>
				<span class="upload-converter-webp-stat__value" data-stat="webp"><?php echo esc_html( number_format_i18n( $stats['webp'] ) ); ?></span>
				<span class="upload-converter-webp-stat__sub"><?php esc_html_e( 'In your Media Library', 'upload-converter-webp' ); ?></span>
			</div>
			<div class="upload-converter-webp-stat">
				<span class="upload-converter-webp-stat__label"><?php esc_html_e( 'Originals saved', 'upload-converter-webp' ); ?></span>
				<span class="upload-converter-webp-stat__value" data-stat="backups"><?php echo esc_html( number_format_i18n( $stats['backups'] ) ); ?></span>
				<span class="upload-converter-webp-stat__sub">
					<?php if ( $stats['backups'] ) : ?>
						<a href="<?php echo esc_url( upload_converter_webp_view_url( 'originals' ) ); ?>"><?php esc_html_e( 'View and restore', 'upload-converter-webp' ); ?></a>
					<?php else : ?>
						<?php esc_html_e( 'Can be restored anytime', 'upload-converter-webp' ); ?>
					<?php endif; ?>
				</span>
			</div>
			<div class="upload-converter-webp-stat upload-converter-webp-stat--progress">
				<span class="upload-converter-webp-stat__label"><?php esc_html_e( 'Library optimized', 'upload-converter-webp' ); ?></span>
				<span class="upload-converter-webp-stat__value"><span data-stat="percent"><?php echo esc_html( $stats['percent'] ); ?></span>%</span>
				<div class="upload-converter-webp-meter" role="presentation"><span style="width:<?php echo esc_attr( $stats['percent'] ); ?>%"></span></div>
			</div>
		</div>

		<?php upload_converter_webp_render_settings_section(); ?>

		<div class="upload-converter-webp-card">
			<div class="upload-converter-webp-card__head">
				<?php upload_converter_webp_render_tabs( $view, $stats ); ?>
				<form method="get" class="upload-converter-webp-search" role="search">
					<input type="hidden" name="page" value="upload-converter-webp" />
					<?php if ( 'originals' === $view ) : ?>
						<input type="hidden" name="view" value="originals" />
					<?php endif; ?>
					<label class="screen-reader-text" for="upload-converter-webp-search-input"><?php esc_html_e( 'Search images', 'upload-converter-webp' ); ?></label>
					<input type="search" id="upload-converter-webp-search-input" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search images…', 'upload-converter-webp' ); ?>" />
					<button type="submit" class="button"><span class="dashicons dashicons-search" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Search', 'upload-converter-webp' ); ?></span></button>
				</form>
			</div>

			<?php if ( 'originals' === $view ) : ?>
				<?php upload_converter_webp_render_originals( $paged, $search ); ?>
			<?php elseif ( $query->have_posts() ) : ?>
				<div class="upload-converter-webp-toolbar">
					<label class="upload-converter-webp-select-all">
						<input type="checkbox" id="upload-converter-webp-select-all" />
						<?php esc_html_e( 'Select all on this page', 'upload-converter-webp' ); ?>
					</label>
					<span class="upload-converter-webp-selected-count" id="upload-converter-webp-selected-count" aria-live="polite"></span>
					<button type="button" id="upload-converter-webp-convert-selected" class="button button-primary" disabled>
						<span class="dashicons dashicons-update" aria-hidden="true"></span>
						<?php esc_html_e( 'Convert selected', 'upload-converter-webp' ); ?>
					</button>
				</div>

				<div class="upload-converter-webp-progress" id="upload-converter-webp-progress" hidden>
					<div class="upload-converter-webp-progress__top">
						<strong id="upload-converter-webp-progress-text"></strong>
						<button type="button" class="button-link" id="upload-converter-webp-log-toggle" aria-expanded="false"><?php esc_html_e( 'Show details', 'upload-converter-webp' ); ?></button>
					</div>
					<div class="upload-converter-webp-meter upload-converter-webp-meter--large"><span id="upload-converter-webp-progress-bar"></span></div>
					<ul class="upload-converter-webp-log" id="upload-converter-webp-log" hidden></ul>
				</div>

				<ul class="upload-converter-webp-grid" id="upload-converter-webp-selector">
					<?php
					foreach ( $query->posts as $img ) :
						$file = get_attached_file( $img->ID );
						if ( ! $file || ! file_exists( $file ) ) {
							continue;
						}
						if ( upload_converter_webp_is_excluded( $file ) ) {
							continue;
						}
						$meta  = wp_get_attachment_metadata( $img->ID );
						$name  = wp_basename( $file );
						$ext   = strtoupper( pathinfo( $file, PATHINFO_EXTENSION ) );
						$thumb = wp_get_attachment_image_url( $img->ID, 'medium' );
						$full  = wp_get_attachment_url( $img->ID );
						?>
						<li class="upload-converter-webp-item" data-id="<?php echo esc_attr( $img->ID ); ?>">
							<label class="upload-converter-webp-item__select">
								<input type="checkbox" value="<?php echo esc_attr( $img->ID ); ?>" />
								<span class="screen-reader-text">
									<?php
									/* translators: %s: file name. */
									echo esc_html( sprintf( __( 'Select %s', 'upload-converter-webp' ), $name ) );
									?>
								</span>
							</label>
							<div class="upload-converter-webp-item__thumb">
								<img src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy" />
								<span class="upload-converter-webp-item__ext upload-converter-webp-item__ext--<?php echo esc_attr( strtolower( $ext ) ); ?>"><?php echo esc_html( $ext ); ?></span>
								<button type="button" class="upload-converter-webp-item__preview" data-full-url="<?php echo esc_url( $full ); ?>" data-title="<?php echo esc_attr( $name ); ?>">
									<span class="dashicons dashicons-search" aria-hidden="true"></span>
									<span class="screen-reader-text"><?php esc_html_e( 'Preview', 'upload-converter-webp' ); ?></span>
								</button>
								<span class="upload-converter-webp-item__status" aria-hidden="true"></span>
							</div>
							<div class="upload-converter-webp-item__info">
								<?php upload_converter_webp_render_file_name( $name ); ?>
								<span class="upload-converter-webp-item__meta">
									<?php
									$parts = array_filter(
										array(
											upload_converter_webp_file_size( $file ),
											! empty( $meta['width'] ) ? $meta['width'] . '×' . $meta['height'] : '',
										)
									);
									echo esc_html( implode( ' · ', $parts ) );
									?>
								</span>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>

				<?php
				$pagination = paginate_links(
					array(
						'base'      => add_query_arg( 'paged', '%#%' ),
						'format'    => '',
						'current'   => $paged,
						'total'     => $query->max_num_pages,
						'prev_text' => '&lsaquo;',
						'next_text' => '&rsaquo;',
					)
				);
				if ( $pagination ) {
					echo '<div class="upload-converter-webp-pagination">' . wp_kses_post( $pagination ) . '</div>';
				}
				?>
			<?php else : ?>
				<div class="upload-converter-webp-empty">
					<span class="upload-converter-webp-empty__icon"><span class="dashicons dashicons-yes" aria-hidden="true"></span></span>
					<?php if ( $search ) : ?>
						<h3><?php esc_html_e( 'No JPG or PNG images match your search.', 'upload-converter-webp' ); ?></h3>
					<?php else : ?>
						<h3><?php esc_html_e( 'Your library is fully optimized', 'upload-converter-webp' ); ?></h3>
						<p><?php esc_html_e( 'There are no JPG or PNG images left to convert. New uploads will appear here.', 'upload-converter-webp' ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>

	<div class="upload-converter-webp-lightbox" id="upload-converter-webp-lightbox" role="dialog" aria-modal="true" aria-labelledby="upload-converter-webp-lightbox-title" hidden>
		<div class="upload-converter-webp-lightbox__inner">
			<button type="button" class="upload-converter-webp-lightbox__close" id="upload-converter-webp-lightbox-close">
				<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
				<span class="screen-reader-text"><?php esc_html_e( 'Close preview', 'upload-converter-webp' ); ?></span>
			</button>
			<img id="upload-converter-webp-lightbox-image" src="" alt="" />
			<div class="upload-converter-webp-lightbox__footer">
				<div class="upload-converter-webp-lightbox__info">
					<p class="upload-converter-webp-lightbox__title" id="upload-converter-webp-lightbox-title"></p>
					<p class="upload-converter-webp-lightbox__meta" id="upload-converter-webp-lightbox-meta"></p>
				</div>
				<a class="button" id="upload-converter-webp-lightbox-open" href="#" target="_blank" rel="noopener noreferrer">
					<span class="dashicons dashicons-external" aria-hidden="true"></span>
					<?php esc_html_e( 'Open full size', 'upload-converter-webp' ); ?>
					<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'upload-converter-webp' ); ?></span>
				</a>
				<button type="button" class="button button-primary" id="upload-converter-webp-lightbox-restore" hidden>
					<span class="dashicons dashicons-backup" aria-hidden="true"></span>
					<span class="upload-converter-webp-lightbox__restore-label"><?php esc_html_e( 'Restore original', 'upload-converter-webp' ); ?></span>
				</button>
				<button type="button" class="button button-primary" id="upload-converter-webp-lightbox-convert">
					<span class="dashicons dashicons-update" aria-hidden="true"></span>
					<span class="upload-converter-webp-lightbox__convert-label"><?php esc_html_e( 'Convert to WebP', 'upload-converter-webp' ); ?></span>
				</button>
			</div>
		</div>
	</div>
	<?php
}
