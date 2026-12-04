<?php
/**
 * Admin conveniences: list columns, sorting, artist filter, reverse view on
 * artist screens, request details.
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * List columns from the field schema ('column' => true).
 * ---------------------------------------------------------------------- */

add_action(
	'admin_init',
	static function (): void {
		foreach ( ms_fields() as $type => $fields ) {
			$cols = array_filter( $fields, static fn( $f ) => ! empty( $f['column'] ) );
			if ( ! $cols ) {
				continue;
			}

			add_filter(
				"manage_{$type}_posts_columns",
				static function ( array $columns ) use ( $cols ): array {
					$date = $columns['date'] ?? null;
					unset( $columns['date'] );
					foreach ( $cols as $key => $field ) {
						$columns[ $key ] = $field['label'];
					}
					if ( $date ) {
						$columns['date'] = $date;
					}
					return $columns;
				}
			);

			add_action(
				"manage_{$type}_posts_custom_column",
				static function ( string $column, int $post_id ) use ( $cols ): void {
					if ( ! isset( $cols[ $column ] ) ) {
						return;
					}
					$field = $cols[ $column ];
					$value = get_post_meta( $post_id, $column, true );
					if ( 'bool' === $field['type'] ) {
						echo $value ? '✓' : '–';
					} elseif ( 'select' === $field['type'] ) {
						echo esc_html( $field['options'][ $value ] ?? '–' );
					} elseif ( 'date' === $field['type'] && $value ) {
						echo esc_html( ms_format_date( $value, 'j M Y' ) );
						$status = ms_status( $post_id );
						if ( $status ) {
							echo ' <span class="description">(' . esc_html( ms_status_label( $status ) ) . ')</span>';
						}
					} else {
						echo $value ? esc_html( $value ) : '–';
					}
				},
				10,
				2
			);

			if ( in_array( $type, ms_dated_types(), true ) ) {
				add_filter(
					"manage_edit-{$type}_sortable_columns",
					static function ( array $columns ): array {
						$columns['ms_start_date'] = 'ms_start_date';
						return $columns;
					}
				);
			}
		}
	}
);

add_action(
	'pre_get_posts',
	static function ( WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}
		$type = $query->get( 'post_type' );

		if ( 'ms_start_date' === $query->get( 'orderby' ) ) {
			$query->set( 'meta_key', 'ms_start_date' );
			$query->set( 'orderby', 'meta_value' );
		} elseif ( in_array( $type, ms_dated_types(), true ) && ! $query->get( 'orderby' ) ) {
			// Default admin order: newest start date first (undated stay visible).
			$query->set( 'meta_query', array( 'ms_start' => array( 'key' => 'ms_start_date', 'compare' => 'EXISTS' ) ) );
			$query->set( 'orderby', array( 'ms_start' => 'DESC' ) );
		}
	}
);

/* -------------------------------------------------------------------------
 * Artist filter dropdown on lists of exhibitions, fairs, works and news.
 * ---------------------------------------------------------------------- */

add_action(
	'restrict_manage_posts',
	static function ( string $post_type ): void {
		if ( ! in_array( $post_type, ms_artist_linked_types(), true ) ) {
			return;
		}
		wp_dropdown_categories(
			array(
				'taxonomy'        => 'ms_artist',
				'name'            => 'ms_artist',
				'show_option_all' => __( 'All artists', 'ms-core' ),
				'orderby'         => 'name',
				'hide_empty'      => false,
				'value_field'     => 'slug',
				'selected'        => isset( $_GET['ms_artist'] ) ? sanitize_title( wp_unslash( $_GET['ms_artist'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification
				'hierarchical'    => false,
			)
		);
	}
);

/* -------------------------------------------------------------------------
 * Artist edit screen: read-only reverse view so editors can see every
 * exhibition, fair, work and news item that points at this artist.
 * ---------------------------------------------------------------------- */

add_action(
	'add_meta_boxes_artist',
	static function (): void {
		add_meta_box( 'ms-artist-connections', __( 'Connected content', 'ms-core' ), 'ms_render_artist_connections', 'artist', 'side', 'default' );
	}
);

function ms_render_artist_connections( WP_Post $post ): void {
	$term_id = ms_artist_term_id( $post->ID );
	if ( ! $term_id ) {
		echo '<p class="description">' . esc_html__( 'Save the artist first. Then link them from exhibitions, fairs, works or news by ticking their name under "Artists".', 'ms-core' ) . '</p>';
		return;
	}
	$sections = array(
		'exhibition' => __( 'Exhibitions', 'ms-core' ),
		'fair'       => __( 'Fairs', 'ms-core' ),
		'work'       => __( 'Works', 'ms-core' ),
		'post'       => __( 'News', 'ms-core' ),
	);
	$any      = false;
	foreach ( $sections as $type => $label ) {
		$items = get_posts(
			array(
				'post_type'      => $type,
				'post_status'    => array( 'publish', 'draft', 'future', 'pending', 'private' ),
				'posts_per_page' => 50,
				'no_found_rows'  => true,
				'tax_query'      => array(
					array(
						'taxonomy' => 'ms_artist',
						'field'    => 'term_id',
						'terms'    => array( $term_id ),
					),
				),
			)
		);
		if ( ! $items ) {
			continue;
		}
		$any = true;
		echo '<p><strong>' . esc_html( $label ) . ' (' . count( $items ) . ')</strong></p><ul style="margin:0 0 8px 16px;list-style:disc;">';
		foreach ( $items as $item ) {
			printf(
				'<li><a href="%s">%s</a>%s</li>',
				esc_url( get_edit_post_link( $item ) ),
				esc_html( get_the_title( $item ) ?: __( '(no title)', 'ms-core' ) ),
				'publish' === $item->post_status ? '' : ' <em>(' . esc_html( $item->post_status ) . ')</em>'
			);
		}
		echo '</ul>';
	}
	if ( ! $any ) {
		echo '<p class="description">' . esc_html__( 'Nothing linked yet.', 'ms-core' ) . '</p>';
	}
}

/* -------------------------------------------------------------------------
 * Requests: show who asked about which work.
 * ---------------------------------------------------------------------- */

add_action(
	'add_meta_boxes_ms_request',
	static function (): void {
		add_meta_box(
			'ms-request-details',
			__( 'Request details', 'ms-core' ),
			static function ( WP_Post $post ): void {
				$work = (int) get_post_meta( $post->ID, 'ms_req_work', true );
				$mail = (string) get_post_meta( $post->ID, 'ms_req_email', true );
				echo '<p><strong>' . esc_html__( 'Work', 'ms-core' ) . ':</strong> ';
				echo $work ? '<a href="' . esc_url( get_edit_post_link( $work ) ) . '">' . esc_html( get_the_title( $work ) ) . '</a>' : '–';
				echo '</p><p><strong>' . esc_html__( 'Name', 'ms-core' ) . ':</strong> ' . esc_html( (string) get_post_meta( $post->ID, 'ms_req_name', true ) ) . '</p>';
				echo '<p><strong>' . esc_html__( 'Email', 'ms-core' ) . ':</strong> ' . ( $mail ? '<a href="mailto:' . esc_attr( $mail ) . '">' . esc_html( $mail ) . '</a>' : '–' ) . '</p>';
			},
			'ms_request',
			'side'
		);
	}
);

/* -------------------------------------------------------------------------
 * Taxonomy menu: every editable taxonomy gets its own top-level entry in the
 * left sidebar (text only, no icon), instead of hiding under a post type.
 * ms_artist is deliberately not listed: it is managed from the Artists screen.
 * ---------------------------------------------------------------------- */

function ms_menu_taxonomies(): array {
	return array(
		'ms_medium' => 'work', // taxonomy => post type the screen is opened for.
	);
}

add_action(
	'admin_menu',
	static function (): void {
		$position = 24;
		foreach ( ms_menu_taxonomies() as $taxonomy => $post_type ) {
			$tax = get_taxonomy( $taxonomy );
			if ( ! $tax || ! current_user_can( $tax->cap->manage_terms ) ) {
				continue;
			}
			add_menu_page(
				$tax->labels->name,
				$tax->labels->menu_name,
				$tax->cap->manage_terms,
				'edit-tags.php?taxonomy=' . $taxonomy . '&post_type=' . $post_type,
				'',
				'',
				$position++
			);
		}
	}
);

// Keep the top-level entry highlighted while editing its terms.
add_filter(
	'parent_file',
	static function ( string $parent_file ): string {
		$screen = get_current_screen();
		if ( $screen && $screen->taxonomy && isset( ms_menu_taxonomies()[ $screen->taxonomy ] ) ) {
			return 'edit-tags.php?taxonomy=' . $screen->taxonomy . '&post_type=' . ms_menu_taxonomies()[ $screen->taxonomy ];
		}
		return $parent_file;
	}
);

add_filter(
	'submenu_file',
	static function ( $submenu_file ) {
		$screen = get_current_screen();
		if ( $screen && $screen->taxonomy && isset( ms_menu_taxonomies()[ $screen->taxonomy ] ) ) {
			return null; // No submenu item to highlight: the top-level entry has none.
		}
		return $submenu_file;
	}
);

/* -------------------------------------------------------------------------
 * Sidebar: the studio admin standard (mu-plugins/admin-standard.php) owns the
 * layout: top group of text-only entries, everything else under "More", the
 * top bar and the logo. We only tell it which screens belong in the top group.
 * ---------------------------------------------------------------------- */

add_filter(
	'admin_standard_top_menu',
	static function ( array $slugs ): array {
		$ours = array(
			'edit.php?post_type=artist',
			'edit.php?post_type=exhibition',
			'edit.php?post_type=fair',
			'edit.php?post_type=work',
		);
		foreach ( ms_menu_taxonomies() as $taxonomy => $post_type ) {
			$ours[] = 'edit-tags.php?taxonomy=' . $taxonomy . '&post_type=' . $post_type;
		}
		return array_merge( $slugs, $ours ); // After Pages and Posts.
	}
);

// Project tweak: the standard sets the top bar logo to 16px high. Slightly larger here.
add_action(
	'admin_head',
	static function (): void {
		echo '<style id="ms-admin-logo-size">'
			. '#wpadminbar .admin-standard-logo{height:22px;margin-top:13px;}'
			. '@media screen and (max-width:782px){#wpadminbar .admin-standard-logo{height:24px;margin-top:22px;}}'
			. '</style>';
	},
	20
);
