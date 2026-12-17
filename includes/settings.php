<?php
/**
 * Plugin settings: auto convert on upload and keeping the originals.
 *
 * @package Upload_Converter_Webp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether new JPG/PNG uploads are converted to WebP automatically.
 *
 * @return bool
 */
function upload_converter_webp_auto_convert_enabled() {
	return '1' === get_option( 'upload_converter_webp_auto_convert', '1' );
}

/**
 * Settings shown on the page: option name => labels and messages.
 *
 * @return array
 */
function upload_converter_webp_settings_fields() {
	return array(
		'upload_converter_webp_auto_convert'  => array(
			'default' => '1',
			'title'   => __( 'Auto convert on upload', 'upload-converter-webp' ),
			'label'   => __( 'Convert JPG/PNG images to WebP automatically when they are uploaded', 'upload-converter-webp' ),
			'on'      => __( 'Auto convert is ON: every new JPG/PNG upload will be converted to WebP. Images already in the Media Library are not changed.', 'upload-converter-webp' ),
			'off'     => __( 'Auto convert is OFF: new uploads stay as JPG/PNG. You can still convert images one by one or with the bulk action.', 'upload-converter-webp' ),
		),
		'upload_converter_webp_keep_original' => array(
			'default' => '1',
			'title'   => __( 'Original files', 'upload-converter-webp' ),
			'label'   => __( 'Keep the original JPG/PNG file when converting images already in the Media Library', 'upload-converter-webp' ),
			/* translators: %s: backup folder name. */
			'on'      => sprintf( __( 'Originals will be kept: they are moved to the uploads/%s folder and can be viewed, restored or deleted in the Saved originals tab below. New uploads are saved as WebP only.', 'upload-converter-webp' ), UPLOAD_CONVERTER_WEBP_ORIGINALS_DIR ),
			'off'     => __( 'Originals will NOT be kept: after converting, the JPG/PNG file is deleted permanently and cannot be restored.', 'upload-converter-webp' ),
		),
	);
}

add_action(
	'admin_init',
	function () {
		foreach ( upload_converter_webp_settings_fields() as $option => $field ) {
			register_setting(
				'upload_converter_webp_settings',
				$option,
				array(
					'type'              => 'string',
					'default'           => $field['default'],
					'sanitize_callback' => function ( $value ) use ( $option, $field ) {
						static $noticed = array();

						$value = '1' === $value ? '1' : '0';

						// Tell the user what changed (once, sanitize can run twice on first save).
						if ( empty( $noticed[ $option ] ) && get_option( $option, $field['default'] ) !== $value ) {
							$noticed[ $option ] = true;
							add_settings_error(
								'upload_converter_webp_settings',
								$option . '_changed',
								'1' === $value ? $field['on'] : $field['off'],
								'1' === $value ? 'success' : 'warning'
							);
						}

						return $value;
					},
				)
			);
		}
	}
);

/**
 * AJAX: save one setting as soon as its switch is toggled.
 */
add_action(
	'wp_ajax_upload_converter_webp_save_setting',
	function () {
		check_ajax_referer( 'upload_converter_webp_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'You are not allowed to change these settings.', 'upload-converter-webp' ), 403 );
		}

		$fields = upload_converter_webp_settings_fields();
		$option = isset( $_POST['option'] ) ? sanitize_key( wp_unslash( $_POST['option'] ) ) : '';
		if ( ! isset( $fields[ $option ] ) ) {
			wp_send_json_error( __( 'Unknown setting.', 'upload-converter-webp' ), 400 );
		}

		$value = ( isset( $_POST['value'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['value'] ) ) ) ? '1' : '0';
		update_option( $option, $value );

		wp_send_json_success(
			array(
				'value'   => $value,
				'message' => '1' === $value ? $fields[ $option ]['on'] : $fields[ $option ]['off'],
			)
		);
	}
);

/**
 * Render the settings strip shown on the WebP Converter dashboard page.
 * Switches save instantly via AJAX; the form is a no-JS fallback.
 */
function upload_converter_webp_render_settings_section() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$icons = array(
		'upload_converter_webp_auto_convert'  => 'dashicons-upload',
		'upload_converter_webp_keep_original' => 'dashicons-backup',
	);
	?>
	<form action="options.php" method="post" class="upload-converter-webp-card upload-converter-webp-settings">
		<?php settings_fields( 'upload_converter_webp_settings' ); ?>
		<div class="upload-converter-webp-settings__list">
			<?php
			foreach ( upload_converter_webp_settings_fields() as $option => $field ) :
				$checked = '1' === get_option( $option, $field['default'] );
				$id      = 'upload-converter-webp-field-' . $option;
				?>
				<div class="upload-converter-webp-setting<?php echo $checked ? ' is-on' : ''; ?>">
					<span class="upload-converter-webp-setting__icon dashicons <?php echo esc_attr( $icons[ $option ] ?? 'dashicons-admin-generic' ); ?>" aria-hidden="true"></span>
					<div class="upload-converter-webp-setting__text">
						<label class="upload-converter-webp-setting__title" for="<?php echo esc_attr( $id ); ?>" title="<?php echo esc_attr( $field['label'] ); ?>"><?php echo esc_html( $field['title'] ); ?></label>
						<span class="upload-converter-webp-setting__hint" id="<?php echo esc_attr( $id ); ?>-hint" data-on="<?php echo esc_attr( $field['on'] ); ?>" data-off="<?php echo esc_attr( $field['off'] ); ?>"><?php echo esc_html( $checked ? $field['on'] : $field['off'] ); ?></span>
					</div>
					<span class="upload-converter-webp-switch">
						<input type="hidden" name="<?php echo esc_attr( $option ); ?>" value="0" />
						<input type="checkbox" role="switch" class="upload-converter-webp-switch__input" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $option ); ?>" value="1" data-option="<?php echo esc_attr( $option ); ?>" aria-describedby="<?php echo esc_attr( $id ); ?>-hint" <?php checked( $checked ); ?> />
						<span class="upload-converter-webp-switch__track" aria-hidden="true"></span>
					</span>
				</div>
			<?php endforeach; ?>
		</div>
		<noscript>
			<div class="upload-converter-webp-settings__footer">
				<?php submit_button( __( 'Save Settings', 'upload-converter-webp' ), 'primary', 'submit', false ); ?>
			</div>
		</noscript>
	</form>
	<?php
}
