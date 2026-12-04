<?php
/**
 * Custom post types: artist, exhibition, fair, work (+ private ms_request).
 * News uses the core "post" type.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'ms_register_post_types', 5 );

function ms_register_post_types(): void {
	$common = array(
		'public'       => true,
		'show_in_rest' => true,
		'supports'     => array( 'title', 'editor', 'thumbnail', 'excerpt', 'custom-fields', 'revisions' ),
	);

	$types = array(
		'artist'     => array(
			'singular' => __( 'Artist', 'ms-core' ),
			'plural'   => __( 'Artists', 'ms-core' ),
			'slug'     => 'artists',
			'icon'     => 'dashicons-admin-users',
			'position' => 20,
		),
		'exhibition' => array(
			'singular' => __( 'Exhibition', 'ms-core' ),
			'plural'   => __( 'Exhibitions', 'ms-core' ),
			'slug'     => 'exhibitions',
			'icon'     => 'dashicons-format-gallery',
			'position' => 21,
		),
		'fair'       => array(
			'singular' => __( 'Fair', 'ms-core' ),
			'plural'   => __( 'Fairs', 'ms-core' ),
			'slug'     => 'fairs',
			'icon'     => 'dashicons-tickets-alt',
			'position' => 22,
		),
		'work'       => array(
			'singular' => __( 'Work', 'ms-core' ),
			'plural'   => __( 'Works', 'ms-core' ),
			'slug'     => 'works',
			'icon'     => 'dashicons-art',
			'position' => 23,
		),
	);

	foreach ( $types as $type => $t ) {
		$args = array_merge(
			$common,
			array(
				'labels'        => ms_post_type_labels( $t['singular'], $t['plural'] ),
				'has_archive'   => $t['slug'],
				// with_front=false keeps /artists/ etc. even when posts use /news/%postname%/.
				'rewrite'       => array(
					'slug'       => $t['slug'],
					'with_front' => false,
				),
				'menu_icon'     => $t['icon'],
				'menu_position' => $t['position'],
			)
		);
		if ( 'work' === $type ) {
			$args['supports'][] = 'page-attributes'; // menu_order for manual sorting.
		}
		register_post_type( $type, $args );
	}

	// Private store for shop requests (so nothing is lost if email fails).
	register_post_type(
		'ms_request',
		array(
			'labels'          => ms_post_type_labels( __( 'Request', 'ms-core' ), __( 'Requests', 'ms-core' ) ),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => 'edit.php?post_type=work',
			'show_in_rest'    => false,
			'supports'        => array( 'title', 'editor' ),
			'capability_type' => 'post',
			'capabilities'    => array( 'create_posts' => 'do_not_allow' ),
			'map_meta_cap'    => true,
		)
	);
}

function ms_post_type_labels( string $singular, string $plural ): array {
	return array(
		'name'               => $plural,
		'singular_name'      => $singular,
		'menu_name'          => $plural,
		'all_items'          => $plural,
		/* translators: %s: singular post type name */
		'add_new_item'       => sprintf( __( 'Add %s', 'ms-core' ), $singular ),
		/* translators: %s: singular post type name */
		'edit_item'          => sprintf( __( 'Edit %s', 'ms-core' ), $singular ),
		/* translators: %s: singular post type name */
		'view_item'          => sprintf( __( 'View %s', 'ms-core' ), $singular ),
		/* translators: %s: plural post type name */
		'search_items'       => sprintf( __( 'Search %s', 'ms-core' ), $plural ),
		/* translators: %s: plural post type name */
		'not_found'          => sprintf( __( 'No %s found.', 'ms-core' ), strtolower( $plural ) ),
		/* translators: %s: plural post type name */
		'not_found_in_trash' => sprintf( __( 'No %s found in Trash.', 'ms-core' ), strtolower( $plural ) ),
		'archives'           => $plural,
	);
}

/* -------------------------------------------------------------------------
 * /shop/ is the works archive filtered to works marked "Show in shop".
 * ---------------------------------------------------------------------- */

add_action( 'init', 'ms_register_shop_rewrite', 7 );

function ms_register_shop_rewrite(): void {
	add_rewrite_tag( '%ms_shop%', '([01])' );
	add_rewrite_rule( '^shop/page/([0-9]+)/?$', 'index.php?post_type=work&ms_shop=1&paged=$matches[1]', 'top' );
	add_rewrite_rule( '^shop/?$', 'index.php?post_type=work&ms_shop=1', 'top' );
}
