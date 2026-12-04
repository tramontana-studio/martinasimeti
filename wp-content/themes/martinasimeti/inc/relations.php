<?php
/**
 * Relationships.
 *
 * - Artist links: the hidden ms_artist taxonomy (see taxonomies.php).
 * - Every other link: repeated post meta rows with key _ms_linked_id, one row
 *   per link, stored on the "source" side only. The other side is found by a
 *   reverse meta query, so there is one source of truth and nothing can drift.
 *
 *   Source type -> allowed targets
 *     fair  -> exhibition
 *     work  -> exhibition
 *     post  -> exhibition, fair, work   (news)
 */

defined( 'ABSPATH' ) || exit;

const MS_LINK_KEY = '_ms_linked_id';

function ms_link_targets(): array {
	return array(
		'fair' => array( 'exhibition' ),
		'work' => array( 'exhibition' ),
		'post' => array( 'exhibition', 'fair', 'work' ),
	);
}

/** IDs this post links to (forward), optionally limited to one target type. */
function ms_forward_links( int $post_id, string $target_type = '' ): array {
	$ids = array_map( 'intval', get_post_meta( $post_id, MS_LINK_KEY ) );
	if ( $target_type ) {
		$ids = array_filter( $ids, static fn( $id ) => get_post_type( $id ) === $target_type );
	}
	return array_values( array_unique( array_filter( $ids ) ) );
}

/** Posts of $source_type that link TO this post (reverse). */
function ms_reverse_links( int $post_id, string $source_type ): array {
	return get_posts(
		array(
			'post_type'              => $source_type,
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'meta_query'             => array(
				array(
					'key'   => MS_LINK_KEY,
					'value' => (string) $post_id,
				),
			),
		)
	);
}

/**
 * Published posts of $target_type related to $post_id, whichever way the
 * link is stored. Artists go through the taxonomy; everything else through
 * forward + reverse links. Returns post IDs, sorted sensibly.
 */
function ms_related_ids( int $post_id, string $target_type ): array {
	$source_type = get_post_type( $post_id );
	$ids         = array();

	if ( 'artist' === $source_type ) {
		$term_id = ms_artist_term_id( $post_id );
		if ( $term_id ) {
			$ids = get_posts(
				array(
					'post_type'      => $target_type,
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'fields'         => 'ids',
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
		}
	} elseif ( 'artist' === $target_type ) {
		$ids = ms_post_artists( $post_id );
	} else {
		$ids = array_filter(
			ms_forward_links( $post_id, $target_type ),
			static fn( $id ) => 'publish' === get_post_status( $id )
		);
		$ids = array_merge( $ids, ms_reverse_links( $post_id, $target_type ) );
	}

	$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
	return ms_sort_ids( $ids, $target_type );
}

/** Sort: dated types by start date (newest first), works by menu order, artists by title. */
function ms_sort_ids( array $ids, string $type ): array {
	usort(
		$ids,
		static function ( $a, $b ) use ( $type ) {
			if ( in_array( $type, ms_dated_types(), true ) ) {
				return strcmp( (string) get_post_meta( $b, 'ms_start_date', true ), (string) get_post_meta( $a, 'ms_start_date', true ) );
			}
			if ( 'post' === $type ) {
				return strcmp( get_post_field( 'post_date', $b ), get_post_field( 'post_date', $a ) );
			}
			if ( 'work' === $type ) {
				$cmp = (int) get_post_field( 'menu_order', $a ) <=> (int) get_post_field( 'menu_order', $b );
				return $cmp ? $cmp : strcasecmp( get_the_title( $a ), get_the_title( $b ) );
			}
			return strcasecmp( get_the_title( $a ), get_the_title( $b ) );
		}
	);
	return $ids;
}

/* -------------------------------------------------------------------------
 * Admin: "Related" box on source types.
 * ---------------------------------------------------------------------- */

add_action(
	'add_meta_boxes',
	static function ( string $post_type ): void {
		if ( empty( ms_link_targets()[ $post_type ] ) ) {
			return;
		}
		add_meta_box( 'ms-related', __( 'Related', 'ms-core' ), 'ms_render_related_box', $post_type, 'side', 'default' );
	}
);

function ms_render_related_box( WP_Post $post ): void {
	wp_nonce_field( 'ms_save_links', 'ms_links_nonce' );
	$current = ms_forward_links( $post->ID );
	$labels  = array(
		'exhibition' => __( 'Exhibitions', 'ms-core' ),
		'fair'       => __( 'Fairs', 'ms-core' ),
		'work'       => __( 'Works', 'ms-core' ),
	);

	foreach ( ms_link_targets()[ $post->post_type ] as $target ) {
		$items = get_posts(
			array(
				'post_type'      => $target,
				'post_status'    => array( 'publish', 'draft', 'future', 'pending', 'private' ),
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		echo '<p><strong>' . esc_html( $labels[ $target ] ?? $target ) . '</strong></p>';
		if ( ! $items ) {
			echo '<p class="description">' . esc_html__( 'Nothing to link yet.', 'ms-core' ) . '</p>';
			continue;
		}
		echo '<div class="ms-link-list" style="max-height:180px;overflow:auto;border:1px solid #dcdcde;padding:6px 8px;">';
		foreach ( $items as $item ) {
			printf(
				'<label style="display:block;margin:2px 0;"><input type="checkbox" name="ms_links[]" value="%d" %s> %s%s</label>',
				(int) $item->ID,
				checked( in_array( $item->ID, $current, true ), true, false ),
				esc_html( get_the_title( $item ) ?: __( '(no title)', 'ms-core' ) ),
				'publish' === $item->post_status ? '' : ' <em>(' . esc_html( $item->post_status ) . ')</em>'
			);
		}
		echo '</div>';
	}
}

add_action(
	'save_post',
	static function ( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST['ms_links_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['ms_links_nonce'] ), 'ms_save_links' ) ) {
			return;
		}
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$allowed_targets = ms_link_targets()[ $post->post_type ] ?? array();
		if ( ! $allowed_targets ) {
			return;
		}

		$submitted = isset( $_POST['ms_links'] ) && is_array( $_POST['ms_links'] ) ? array_map( 'absint', wp_unslash( $_POST['ms_links'] ) ) : array();
		// Only accept existing posts of an allowed target type.
		$valid = array();
		foreach ( array_unique( $submitted ) as $id ) {
			if ( $id && in_array( get_post_type( $id ), $allowed_targets, true ) ) {
				$valid[] = $id;
			}
		}

		delete_post_meta( $post_id, MS_LINK_KEY );
		foreach ( $valid as $id ) {
			add_post_meta( $post_id, MS_LINK_KEY, $id );
		}
	},
	10,
	2
);

// When a post is deleted for good, drop every link that pointed at it.
add_action(
	'before_delete_post',
	static function ( int $post_id ): void {
		// delete_all = true removes every row with this value, and clears the meta cache.
		delete_metadata( 'post', 0, MS_LINK_KEY, $post_id, true );
	}
);
