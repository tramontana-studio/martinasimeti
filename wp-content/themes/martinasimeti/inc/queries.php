<?php
/**
 * Front-end archive queries: ordering and filtering.
 *
 *  /exhibitions/?status=current|upcoming|past
 *  /fairs/?status=...
 *  /shop/                   (works marked "Show in shop"; also /works/?shop=1)
 *  /works/?artist=<slug>    (filter by artist, uses the ms_artist taxonomy)
 */

defined( 'ABSPATH' ) || exit;

/** meta_query clauses for a status filter on ms_start_date / ms_end_date. */
function ms_status_meta_query( string $status ): array {
	$today = ms_today();
	switch ( $status ) {
		case 'upcoming':
			return array(
				array(
					'key'     => 'ms_start_date',
					'value'   => $today,
					'compare' => '>',
					'type'    => 'CHAR',
				),
			);
		case 'past':
			return array(
				array(
					'key'     => 'ms_end_date',
					'value'   => $today,
					'compare' => '<',
					'type'    => 'CHAR',
				),
			);
		case 'current':
			return array(
				array(
					'key'     => 'ms_start_date',
					'value'   => $today,
					'compare' => '<=',
					'type'    => 'CHAR',
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => 'ms_end_date',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => 'ms_end_date',
						'value'   => $today,
						'compare' => '>=',
						'type'    => 'CHAR',
					),
				),
			);
	}
	return array();
}

add_action(
	'pre_get_posts',
	static function ( WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}

		// Dated archives: newest start date first, optional status filter.
		foreach ( ms_dated_types() as $type ) {
			if ( $query->is_post_type_archive( $type ) ) {
				$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
				$meta   = array(
					'relation' => 'AND',
					'ms_start' => array(
						'key'     => 'ms_start_date',
						'compare' => 'EXISTS',
						'type'    => 'CHAR',
					),
				);
				if ( in_array( $status, array( 'current', 'upcoming', 'past' ), true ) ) {
					$meta[] = array_merge( array( 'relation' => 'AND' ), ms_status_meta_query( $status ) );
				}
				$query->set( 'meta_query', $meta );
				$query->set( 'orderby', array( 'ms_start' => 'upcoming' === $status ? 'ASC' : 'DESC' ) );
				$query->set( 'posts_per_page', 24 );
			}
		}

		// Works archive.
		if ( $query->is_post_type_archive( 'work' ) ) {
			$query->set( 'orderby', array( 'menu_order' => 'ASC', 'title' => 'ASC' ) );
			$query->set( 'posts_per_page', 24 );
			if ( $query->get( 'ms_shop' ) || ! empty( $_GET['shop'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				$query->set(
					'meta_query',
					array(
						array(
							'key'   => 'ms_in_shop',
							'value' => '1',
						),
					)
				);
			}
			if ( ! empty( $_GET['artist'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				$query->set( 'ms_artist', sanitize_title( wp_unslash( $_GET['artist'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
			}
		}

		// Artists archive: alphabetical, represented artists optional filter.
		if ( $query->is_post_type_archive( 'artist' ) ) {
			$query->set( 'orderby', 'title' );
			$query->set( 'order', 'ASC' );
			$query->set( 'posts_per_page', -1 );
			if ( ! empty( $_GET['represented'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				$query->set(
					'meta_query',
					array(
						array(
							'key'   => 'ms_represented',
							'value' => '1',
						),
					)
				);
			}
		}
	}
);

// The shop shares the works archive: title it "Shop".
add_filter(
	'post_type_archive_title',
	static function ( string $title, string $post_type ): string {
		return ( 'work' === $post_type && get_query_var( 'ms_shop' ) ) ? __( 'Shop', 'ms-core' ) : $title;
	},
	10,
	2
);
