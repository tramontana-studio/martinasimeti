<?php
/**
 * Artist page sections.
 *
 *  Our exhibitions     solo shows (exhibitions with Type "Solo show"). Links to
 *                      /exhibitions/?ms_artist=<slug>#our, the first section of the
 *                      artist-filtered exhibitions page.
 *  Other exhibitions   group shows and fairs. Links to
 *                      /exhibitions/?ms_artist=<slug>#other, the second section.
 *  Selected works      works ticked on the artist, shown as a gallery directly
 *                      on the artist page.
 *  CV                  not built yet (to be decided).
 *
 * All three render through one block, ms-core/artist-section, with a "section"
 * attribute: links | selected | filtered.
 *
 * The filter parameter is ms_artist (the taxonomy's own query var). Do not use
 * ?artist=: that is the query var of the Artist post type and turns the page
 * into the artist's own page.
 */

defined( 'ABSPATH' ) || exit;

const MS_SELECTED_KEY = 'ms_selected_work';

add_action(
	'init',
	static function (): void {
		register_block_type(
			MS_CORE_DIR . 'blocks/artist-section',
			array( 'render_callback' => 'ms_render_artist_section_block' )
		);
	}
);

/* -------------------------------------------------------------------------
 * Data helpers.
 * ---------------------------------------------------------------------- */

/** Slug of the ms_artist term of an artist post ('' if none). */
function ms_artist_term_slug( int $artist_id ): string {
	$term_id = ms_artist_term_id( $artist_id );
	$term    = $term_id ? get_term( $term_id, 'ms_artist' ) : null;
	return ( $term instanceof WP_Term ) ? $term->slug : '';
}

/**
 * Published exhibitions/fairs of an artist term.
 * 'our'   = solo shows (Type "Solo show", or no type set).
 * 'other' = group shows and fairs.
 */
function ms_artist_show_ids( int $term_id, string $section ): array {
	$base = array(
		'post_status'   => 'publish',
		'posts_per_page' => -1,
		'fields'        => 'ids',
		'no_found_rows' => true,
		'tax_query'     => array(
			array(
				'taxonomy' => 'ms_artist',
				'field'    => 'term_id',
				'terms'    => array( $term_id ),
			),
		),
	);

	if ( 'our' === $section ) {
		$ids = get_posts(
			array_merge(
				$base,
				array(
					'post_type'  => 'exhibition',
					'meta_query' => array(
						'relation' => 'OR',
						array(
							'key'     => 'ms_show_type',
							'value'   => 'group',
							'compare' => '!=',
						),
						array(
							'key'     => 'ms_show_type',
							'compare' => 'NOT EXISTS',
						),
					),
				)
			)
		);
		return ms_sort_ids( array_map( 'intval', $ids ), 'exhibition' );
	}

	$groups = get_posts(
		array_merge(
			$base,
			array(
				'post_type'  => 'exhibition',
				'meta_query' => array(
					array(
						'key'   => 'ms_show_type',
						'value' => 'group',
					),
				),
			)
		)
	);
	$fairs  = get_posts( array_merge( $base, array( 'post_type' => 'fair' ) ) );
	return ms_sort_ids( array_map( 'intval', array_merge( $groups, $fairs ) ), 'exhibition' );
}

/** Published selected works of an artist, in the order of the Works list. */
function ms_selected_work_ids( int $artist_id ): array {
	$ids = array_map( 'intval', get_post_meta( $artist_id, MS_SELECTED_KEY ) );
	$ids = array_filter(
		array_unique( $ids ),
		static fn( $id ) => 'work' === get_post_type( $id ) && 'publish' === get_post_status( $id )
	);
	return ms_sort_ids( array_values( $ids ), 'work' );
}

/* -------------------------------------------------------------------------
 * Admin: "Selected works" box on the artist screen.
 * ---------------------------------------------------------------------- */

add_action(
	'add_meta_boxes',
	static function ( string $post_type ): void {
		if ( 'artist' === $post_type ) {
			add_meta_box( 'ms-selected-works', __( 'Selected works', 'ms-core' ), 'ms_render_selected_works_box', 'artist', 'normal', 'default' );
		}
	}
);

function ms_render_selected_works_box( WP_Post $post ): void {
	wp_nonce_field( 'ms_save_selected', 'ms_selected_nonce' );

	$term_id = ms_artist_term_id( $post->ID );
	$works   = $term_id ? get_posts(
		array(
			'post_type'      => 'work',
			'post_status'    => array( 'publish', 'draft', 'future', 'pending', 'private' ),
			'posts_per_page' => -1,
			'no_found_rows'  => true,
			'orderby'        => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
			'tax_query'      => array(
				array(
					'taxonomy' => 'ms_artist',
					'field'    => 'term_id',
					'terms'    => array( $term_id ),
				),
			),
		)
	) : array();

	if ( ! $works ) {
		echo '<p class="description">' . esc_html__( 'No works yet. Tick this artist on a work first (under "Artists"), then choose the selected works here.', 'ms-core' ) . '</p>';
		return;
	}

	$current = array_map( 'intval', get_post_meta( $post->ID, MS_SELECTED_KEY ) );
	echo '<p class="description">' . esc_html__( 'Shown as a gallery on this artist\'s page, in the order of the Works list.', 'ms-core' ) . '</p>';
	echo '<div style="max-height:240px;overflow:auto;border:1px solid #dcdcde;padding:6px 8px;">';
	foreach ( $works as $work ) {
		printf(
			'<label style="display:block;margin:2px 0;"><input type="checkbox" name="ms_selected_works[]" value="%d" %s> %s%s</label>',
			(int) $work->ID,
			checked( in_array( $work->ID, $current, true ), true, false ),
			esc_html( get_the_title( $work ) ?: __( '(no title)', 'ms-core' ) ),
			'publish' === $work->post_status ? '' : ' <em>(' . esc_html( $work->post_status ) . ')</em>'
		);
	}
	echo '</div>';
}

add_action(
	'save_post_artist',
	static function ( int $post_id ): void {
		if ( ! isset( $_POST['ms_selected_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['ms_selected_nonce'] ), 'ms_save_selected' ) ) {
			return;
		}
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$submitted = isset( $_POST['ms_selected_works'] ) && is_array( $_POST['ms_selected_works'] ) ? array_map( 'absint', wp_unslash( $_POST['ms_selected_works'] ) ) : array();
		$term_id   = ms_artist_term_id( $post_id );

		delete_post_meta( $post_id, MS_SELECTED_KEY );
		foreach ( array_unique( $submitted ) as $id ) {
			// Only works that are actually linked to this artist.
			if ( $id && $term_id && 'work' === get_post_type( $id ) && has_term( $term_id, 'ms_artist', $id ) ) {
				add_post_meta( $post_id, MS_SELECTED_KEY, $id );
			}
		}
	},
	20
);

// Deleting a work for good drops it from every artist's selection.
add_action(
	'before_delete_post',
	static function ( int $post_id ): void {
		delete_metadata( 'post', 0, MS_SELECTED_KEY, $post_id, true );
	}
);

/* -------------------------------------------------------------------------
 * Front end.
 * ---------------------------------------------------------------------- */

function ms_render_artist_section_block( array $attributes, string $content, WP_Block $block ): string {
	$section = $attributes['section'] ?? 'links';

	if ( 'filtered' === $section ) {
		return ms_render_filtered_shows( $attributes );
	}

	$post_id = (int) ( $block->context['postId'] ?? get_the_ID() );
	if ( ! $post_id || 'artist' !== get_post_type( $post_id ) ) {
		return '';
	}

	if ( 'selected' === $section ) {
		$ids = ms_selected_work_ids( $post_id );
		if ( ! $ids ) {
			return '';
		}
		$heading = '' !== ( $attributes['heading'] ?? '' ) ? $attributes['heading'] : __( 'Selected works', 'ms-core' );
		$out     = '<section ' . get_block_wrapper_attributes( array( 'class' => 'ms-gallery-section' ) ) . '>';
		$out    .= '<h2 class="ms-related__heading">' . esc_html( $heading ) . '</h2><ul class="ms-gallery">';
		foreach ( $ids as $id ) {
			$year  = (string) get_post_meta( $id, 'ms_year', true );
			$image = get_the_post_thumbnail( $id, 'large', array( 'loading' => 'lazy' ) );
			$out  .= '<li class="ms-gallery__item"><a href="' . esc_url( get_permalink( $id ) ) . '">';
			$out  .= $image ? '<span class="ms-gallery__image">' . $image . '</span>' : '';
			$out  .= '<span class="ms-related__title">' . esc_html( get_the_title( $id ) ) . '</span>';
			$out  .= $year ? '<span class="ms-related__meta">' . esc_html( $year ) . '</span>' : '';
			$out  .= '</a></li>';
		}
		return $out . '</ul></section>';
	}

	// links: Our exhibitions / Other exhibitions, each to the artist-filtered exhibitions page.
	$term_id = ms_artist_term_id( $post_id );
	$slug    = ms_artist_term_slug( $post_id );
	if ( ! $term_id || '' === $slug ) {
		return '';
	}
	$archive = get_post_type_archive_link( 'exhibition' );
	$items   = array(
		'our'   => __( 'Our exhibitions', 'ms-core' ),
		'other' => __( 'Other exhibitions', 'ms-core' ),
	);
	$li      = '';
	foreach ( $items as $key => $label ) {
		if ( ms_artist_show_ids( $term_id, $key ) ) {
			$li .= '<li><a href="' . esc_url( add_query_arg( 'ms_artist', $slug, $archive ) . '#' . $key ) . '">' . esc_html( $label ) . '</a></li>';
		}
	}
	if ( ! $li ) {
		return '';
	}
	return '<nav ' . get_block_wrapper_attributes( array( 'class' => 'ms-artist-links' ) ) . '><ul class="ms-artist-links__list">' . $li . '</ul></nav>';
}

/** The exhibitions page filtered by artist: first section "our", second "other". */
function ms_render_filtered_shows( array $attributes ): string {
	$slug = isset( $_GET['ms_artist'] ) ? sanitize_title( wp_unslash( $_GET['ms_artist'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( '' === $slug ) {
		return '';
	}
	$term      = get_term_by( 'slug', $slug, 'ms_artist' );
	$artist_id = $term ? ms_artist_post_id( (int) $term->term_id ) : 0;
	if ( ! $term || ! $artist_id || 'publish' !== get_post_status( $artist_id ) ) {
		return '';
	}

	$out  = '<div ' . get_block_wrapper_attributes( array( 'class' => 'ms-artist-shows' ) ) . '>';
	$out .= '<p class="ms-artist-shows__artist"><a href="' . esc_url( get_permalink( $artist_id ) ) . '">' . esc_html( get_the_title( $artist_id ) ) . '</a></p>';

	$sections = array(
		'our'   => __( 'Our exhibitions', 'ms-core' ),
		'other' => __( 'Other exhibitions', 'ms-core' ),
	);
	$any      = false;
	foreach ( $sections as $key => $label ) {
		$ids = ms_artist_show_ids( (int) $term->term_id, $key );
		if ( ! $ids ) {
			continue;
		}
		$any  = true;
		$out .= '<section id="' . esc_attr( $key ) . '" class="ms-related ms-related--exhibition"><h2 class="ms-related__heading">' . esc_html( $label ) . '</h2><ul class="ms-related__list">';
		foreach ( $ids as $id ) {
			$out .= ms_related_item_html( $id );
		}
		$out .= '</ul></section>';
	}
	if ( ! $any ) {
		$out .= '<p>' . esc_html__( 'Nothing here yet.', 'ms-core' ) . '</p>';
	}
	return $out . '</div>';
}

// On the artist-filtered exhibitions page the two sections replace the normal list and its status links.
add_filter(
	'render_block',
	static function ( string $html, array $block ): string {
		if ( ! is_post_type_archive( 'exhibition' ) || empty( $_GET['ms_artist'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return $html;
		}
		$name = $block['blockName'] ?? '';
		if ( 'core/query' === $name ) {
			return '';
		}
		if ( 'core/paragraph' === $name && false !== strpos( (string) ( $block['attrs']['className'] ?? '' ), 'ms-filter' ) ) {
			return '';
		}
		return $html;
	},
	10,
	2
);
