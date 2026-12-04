<?php
/**
 * Field schema: the single source for every custom field.
 *
 * One array drives three things:
 *  1. register_post_meta() (REST + Block Bindings),
 *  2. the "Details" meta box in the editor,
 *  3. sanitising on save.
 *
 * To add a field, add one line here. Keys are prefixed "ms_".
 *
 * Field types: text, textarea, url, date, bool, select (needs 'options').
 * Optional: 'help', 'column' (show in admin list), 'placeholder'.
 */

defined( 'ABSPATH' ) || exit;

function ms_fields(): array {
	static $fields = null;
	if ( null !== $fields ) {
		return $fields;
	}

	$fields = array(
		'artist'     => array(
			'ms_born'        => array(
				'label'       => __( 'Born / based', 'ms-core' ),
				'type'        => 'text',
				'placeholder' => 'b. 1985, Palermo. Lives and works in Milan',
			),
			'ms_website'     => array(
				'label' => __( 'Website', 'ms-core' ),
				'type'  => 'url',
			),
			'ms_instagram'   => array(
				'label' => __( 'Instagram URL', 'ms-core' ),
				'type'  => 'url',
			),
			'ms_represented' => array(
				'label'  => __( 'Represented by the gallery', 'ms-core' ),
				'type'   => 'bool',
				'column' => true,
			),
		),
		'exhibition' => array(
			'ms_show_type'     => array(
				'label'   => __( 'Type', 'ms-core' ),
				'type'    => 'select',
				'options' => array(
					'solo'  => __( 'Solo show', 'ms-core' ),
					'group' => __( 'Group show', 'ms-core' ),
				),
				'default' => 'solo',
				'column'  => true,
				'help'    => __( 'Solo shows are listed as "Our exhibitions" on the artist page, group shows (and fairs) as "Other exhibitions".', 'ms-core' ),
			),
			'ms_start_date'    => array(
				'label'  => __( 'Start date', 'ms-core' ),
				'type'   => 'date',
				'column' => true,
			),
			'ms_end_date'      => array(
				'label' => __( 'End date', 'ms-core' ),
				'type'  => 'date',
				'help'  => __( 'Leave empty for an open-ended exhibition.', 'ms-core' ),
			),
			'ms_venue'         => array(
				'label'       => __( 'Venue', 'ms-core' ),
				'type'        => 'text',
				'placeholder' => 'Martina Simeti, Milan',
			),
			'ms_opening'       => array(
				'label'       => __( 'Opening', 'ms-core' ),
				'type'        => 'text',
				'placeholder' => 'Thursday 12 March, 6–9 pm',
			),
			'ms_press_release' => array(
				'label' => __( 'Press release (PDF URL)', 'ms-core' ),
				'type'  => 'url',
				'help'  => __( 'Upload the PDF to Media, then paste its URL here.', 'ms-core' ),
			),
		),
		'fair'       => array(
			'ms_start_date' => array(
				'label'  => __( 'Start date', 'ms-core' ),
				'type'   => 'date',
				'column' => true,
			),
			'ms_end_date'   => array(
				'label' => __( 'End date', 'ms-core' ),
				'type'  => 'date',
			),
			'ms_city'       => array(
				'label' => __( 'City', 'ms-core' ),
				'type'  => 'text',
			),
			'ms_booth'      => array(
				'label'       => __( 'Booth', 'ms-core' ),
				'type'        => 'text',
				'placeholder' => 'Hall 2, Booth B14',
			),
			'ms_website'    => array(
				'label' => __( 'Fair website', 'ms-core' ),
				'type'  => 'url',
			),
		),
		'work'       => array(
			'ms_year'         => array(
				'label'  => __( 'Year', 'ms-core' ),
				'type'   => 'text',
				'column' => true,
			),
			'ms_materials'    => array(
				'label'       => __( 'Materials', 'ms-core' ),
				'type'        => 'text',
				'placeholder' => 'Oil on linen',
			),
			'ms_dimensions'   => array(
				'label'       => __( 'Dimensions', 'ms-core' ),
				'type'        => 'text',
				'placeholder' => '120 × 90 cm',
			),
			'ms_edition'      => array(
				'label'       => __( 'Edition', 'ms-core' ),
				'type'        => 'text',
				'placeholder' => 'Edition of 5 + 2 AP',
			),
			'ms_in_shop'      => array(
				'label'  => __( 'Show in shop', 'ms-core' ),
				'type'   => 'bool',
				'column' => true,
			),
			'ms_availability' => array(
				'label'   => __( 'Availability', 'ms-core' ),
				'type'    => 'select',
				'options' => array(
					'available' => __( 'Available', 'ms-core' ),
					'reserved'  => __( 'Reserved', 'ms-core' ),
					'sold'      => __( 'Sold', 'ms-core' ),
				),
				'default' => 'available',
				'column'  => true,
			),
			'ms_price'        => array(
				'label'       => __( 'Price', 'ms-core' ),
				'type'        => 'text',
				'placeholder' => '€ 4,500',
			),
			'ms_show_price'   => array(
				'label' => __( 'Show price publicly', 'ms-core' ),
				'type'  => 'bool',
				'help'  => __( 'Off = "Price on request".', 'ms-core' ),
			),
		),
	);

	return $fields;
}

/** Field definition for a post type + key, or null. */
function ms_field( string $post_type, string $key ): ?array {
	$fields = ms_fields();
	return $fields[ $post_type ][ $key ] ?? null;
}

/** Sanitise a value according to its field definition. */
function ms_sanitize_field( $value, array $field ) {
	switch ( $field['type'] ) {
		case 'bool':
			return (bool) $value;
		case 'url':
			return esc_url_raw( trim( (string) $value ) );
		case 'date':
			return ms_clean_date( (string) $value );
		case 'textarea':
			return sanitize_textarea_field( (string) $value );
		case 'select':
			$value = (string) $value;
			return array_key_exists( $value, $field['options'] ) ? $value : ( $field['default'] ?? '' );
		default:
			return sanitize_text_field( (string) $value );
	}
}

/* -------------------------------------------------------------------------
 * 1. Register meta (REST + Block Bindings).
 * ---------------------------------------------------------------------- */

add_action(
	'init',
	static function (): void {
		foreach ( ms_fields() as $post_type => $fields ) {
			foreach ( $fields as $key => $field ) {
				register_post_meta(
					$post_type,
					$key,
					array(
						'type'              => 'bool' === $field['type'] ? 'boolean' : 'string',
						'single'            => true,
						'show_in_rest'      => true,
						'default'           => 'bool' === $field['type'] ? false : ( $field['default'] ?? '' ),
						'sanitize_callback' => static fn( $value ) => ms_sanitize_field( $value, $field ),
						'auth_callback'     => static fn( $allowed, $meta_key, $post_id ) => current_user_can( 'edit_post', $post_id ),
					)
				);
			}
		}
	},
	7
);

/* -------------------------------------------------------------------------
 * 2. Meta box.
 * ---------------------------------------------------------------------- */

add_action(
	'add_meta_boxes',
	static function ( string $post_type ): void {
		if ( empty( ms_fields()[ $post_type ] ) ) {
			return;
		}
		add_meta_box( 'ms-details', __( 'Details', 'ms-core' ), 'ms_render_fields_box', $post_type, 'normal', 'high' );
	}
);

function ms_render_fields_box( WP_Post $post ): void {
	$fields = ms_fields()[ $post->post_type ] ?? array();
	wp_nonce_field( 'ms_save_fields', 'ms_fields_nonce' );

	echo '<div class="ms-fields">';
	foreach ( $fields as $key => $field ) {
		$stored = get_post_meta( $post->ID, $key, true );
		$value  = metadata_exists( 'post', $post->ID, $key ) ? $stored : ( $field['default'] ?? '' );
		$id     = 'ms-field-' . $key;

		echo '<p class="ms-field ms-field--' . esc_attr( $field['type'] ) . '">';

		if ( 'bool' === $field['type'] ) {
			printf(
				'<label for="%1$s"><input type="checkbox" id="%1$s" name="ms_fields[%2$s]" value="1" %3$s> %4$s</label>',
				esc_attr( $id ),
				esc_attr( $key ),
				checked( (bool) $value, true, false ),
				esc_html( $field['label'] )
			);
		} else {
			printf( '<label for="%s"><strong>%s</strong></label><br>', esc_attr( $id ), esc_html( $field['label'] ) );

			if ( 'select' === $field['type'] ) {
				printf( '<select id="%s" name="ms_fields[%s]">', esc_attr( $id ), esc_attr( $key ) );
				foreach ( $field['options'] as $opt => $label ) {
					printf( '<option value="%s" %s>%s</option>', esc_attr( $opt ), selected( $value, $opt, false ), esc_html( $label ) );
				}
				echo '</select>';
			} elseif ( 'textarea' === $field['type'] ) {
				printf( '<textarea class="widefat" rows="4" id="%s" name="ms_fields[%s]">%s</textarea>', esc_attr( $id ), esc_attr( $key ), esc_textarea( $value ) );
			} else {
				$input_type = array(
					'url'  => 'url',
					'date' => 'date',
				)[ $field['type'] ] ?? 'text';
				printf(
					'<input class="widefat" type="%s" id="%s" name="ms_fields[%s]" value="%s" placeholder="%s">',
					esc_attr( $input_type ),
					esc_attr( $id ),
					esc_attr( $key ),
					esc_attr( $value ),
					esc_attr( $field['placeholder'] ?? '' )
				);
			}
		}

		if ( ! empty( $field['help'] ) ) {
			echo '<br><span class="description">' . esc_html( $field['help'] ) . '</span>';
		}
		echo '</p>';
	}
	echo '</div>';
}

/* -------------------------------------------------------------------------
 * 3. Save.
 * ---------------------------------------------------------------------- */

add_action(
	'save_post',
	static function ( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST['ms_fields_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['ms_fields_nonce'] ), 'ms_save_fields' ) ) {
			return;
		}
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$fields = ms_fields()[ $post->post_type ] ?? array();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per field below.
		$input = isset( $_POST['ms_fields'] ) && is_array( $_POST['ms_fields'] ) ? wp_unslash( $_POST['ms_fields'] ) : array();

		foreach ( $fields as $key => $field ) {
			$value = ms_sanitize_field( $input[ $key ] ?? '', $field );

			// Empty values are deleted, not stored, so "no end date" is a clean NOT EXISTS.
			if ( '' === $value || false === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
		}

		// Sanity: end date before start date → drop the end date.
		$start = get_post_meta( $post_id, 'ms_start_date', true );
		$end   = get_post_meta( $post_id, 'ms_end_date', true );
		if ( $start && $end && $end < $start ) {
			delete_post_meta( $post_id, 'ms_end_date' );
		}
	},
	10,
	2
);
