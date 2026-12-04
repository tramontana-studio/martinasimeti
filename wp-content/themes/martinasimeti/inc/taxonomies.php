<?php
/**
 * Taxonomies.
 *
 * ms_artist: one term per artist post, created and kept in sync automatically.
 *   Editors tick artists in the sidebar of exhibitions, fairs, works and news
 *   but cannot create or rename terms by hand: the artist post is the source.
 *   Artists are listed alphabetically wherever they are shown.
 *
 * ms_medium: ordinary taxonomy for works and artists. Has a top-level admin
 *   menu entry (admin.php) instead of sitting under Works / Artists.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'ms_register_taxonomies', 6 );

function ms_register_taxonomies(): void {
	register_taxonomy(
		'ms_artist',
		ms_artist_linked_types(),
		array(
			'labels'             => array(
				'name'          => __( 'Artists', 'ms-core' ),
				'singular_name' => __( 'Artist', 'ms-core' ),
				'search_items'  => __( 'Search artists', 'ms-core' ),
				'all_items'     => __( 'All artists', 'ms-core' ),
				'not_found'     => __( 'No artists yet. Add one under Artists.', 'ms-core' ),
				'back_to_items' => __( 'Back to artists', 'ms-core' ),
			),
			'hierarchical'       => true, // Checkbox list in the editor instead of free-text tags.
			'public'             => false,
			'publicly_queryable' => true, // Allows ?ms_artist=slug filtering and the Post Terms block.
			'show_ui'            => true,
			'show_in_menu'       => false,
			'show_in_nav_menus'  => false,
			'show_tagcloud'      => false,
			'show_admin_column'  => true,
			'show_in_rest'       => true,
			'rewrite'            => false,
			'query_var'          => 'ms_artist',
			'capabilities'       => array(
				'manage_terms' => 'do_not_allow',
				'edit_terms'   => 'do_not_allow',
				'delete_terms' => 'do_not_allow',
				'assign_terms' => 'edit_posts',
			),
		)
	);

	register_taxonomy(
		'ms_medium',
		array( 'work', 'artist' ),
		array(
			'labels'            => array(
				'name'          => __( 'Mediums', 'ms-core' ),
				'singular_name' => __( 'Medium', 'ms-core' ),
				'menu_name'     => __( 'Mediums', 'ms-core' ),
				'all_items'     => __( 'All mediums', 'ms-core' ),
				'add_new_item'  => __( 'Add medium', 'ms-core' ),
				'edit_item'     => __( 'Edit medium', 'ms-core' ),
				'search_items'  => __( 'Search mediums', 'ms-core' ),
			),
			'hierarchical'      => true,
			'public'            => true,
			'show_in_menu'      => false, // Gets its own top-level entry, see admin.php.
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'rewrite'           => array(
				'slug'       => 'medium',
				'with_front' => false,
			),
		)
	);
}

/* -------------------------------------------------------------------------
 * Keep ms_artist terms in sync with artist posts.
 * ---------------------------------------------------------------------- */

add_action( 'save_post_artist', 'ms_sync_artist_term', 10, 2 );

function ms_sync_artist_term( int $post_id, WP_Post $post ): void {
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	if ( in_array( $post->post_status, array( 'auto-draft', 'trash' ), true ) ) {
		return;
	}

	$name = trim( $post->post_title ) !== '' ? $post->post_title : __( '(untitled artist)', 'ms-core' );
	$slug = $post->post_name ? $post->post_name : sanitize_title( $name );

	$term_id = ms_artist_term_id( $post_id );

	if ( $term_id ) {
		$result = wp_update_term(
			$term_id,
			'ms_artist',
			array(
				'name' => $name,
				'slug' => $slug,
			)
		);
		if ( is_wp_error( $result ) ) {
			// Slug clash: keep the old slug, still update the name.
			wp_update_term( $term_id, 'ms_artist', array( 'name' => $name ) );
		}
		return;
	}

	$result = wp_insert_term( $name, 'ms_artist', array( 'slug' => $slug ) );
	if ( is_wp_error( $result ) ) {
		$existing = $result->get_error_data( 'term_exists' );
		if ( ! $existing ) {
			return;
		}
		$term_id = (int) $existing;
		// Never steal a term that already belongs to another artist post.
		$owner = ms_artist_post_id( $term_id );
		if ( $owner && $owner !== $post_id && get_post( $owner ) ) {
			$result = wp_insert_term( $name, 'ms_artist', array( 'slug' => $slug . '-' . $post_id ) );
			if ( is_wp_error( $result ) ) {
				return;
			}
			$term_id = (int) $result['term_id'];
		}
	} else {
		$term_id = (int) $result['term_id'];
	}

	update_post_meta( $post_id, '_ms_artist_term', $term_id );
	update_term_meta( $term_id, 'ms_artist_post', $post_id );
}

// Deleting an artist permanently removes its term (and all its links).
add_action(
	'before_delete_post',
	static function ( int $post_id ): void {
		if ( 'artist' !== get_post_type( $post_id ) ) {
			return;
		}
		$term_id = ms_artist_term_id( $post_id );
		if ( $term_id ) {
			wp_delete_term( $term_id, 'ms_artist' );
		}
	}
);

// Artist term links point to the artist page, not a term archive.
add_filter(
	'term_link',
	static function ( $link, $term, $taxonomy ) {
		if ( 'ms_artist' !== $taxonomy ) {
			return $link;
		}
		$artist_id = ms_artist_post_id( (int) $term->term_id );
		return $artist_id ? get_permalink( $artist_id ) : $link;
	},
	10,
	3
);

// On the front end, hide artists whose page isn't published (draft, trashed).
add_filter(
	'get_the_terms',
	static function ( $terms, $post_id, $taxonomy ) {
		if ( 'ms_artist' !== $taxonomy || is_admin() || wp_is_serving_rest_request() || ! is_array( $terms ) ) {
			return $terms;
		}
		return array_values(
			array_filter(
				$terms,
				static function ( $term ) {
					$artist_id = ms_artist_post_id( (int) $term->term_id );
					return $artist_id && 'publish' === get_post_status( $artist_id );
				}
			)
		);
	},
	10,
	3
);
