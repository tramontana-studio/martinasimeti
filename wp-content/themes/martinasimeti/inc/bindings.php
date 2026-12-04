<?php
/**
 * Block Bindings source "ms-core/field".
 *
 * Lets core blocks (Paragraph, Heading, Button...) show a custom field with no
 * custom block: bind the "content" attribute to
 *   { "source": "ms-core/field", "args": { "key": "ms_venue" } }
 *
 * Computed keys: date_range, status, price, artists, work_details.
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	static function (): void {
		if ( ! function_exists( 'register_block_bindings_source' ) ) {
			return;
		}
		register_block_bindings_source(
			'ms-core/field',
			array(
				'label'              => __( 'MS field', 'ms-core' ),
				'uses_context'       => array( 'postId', 'postType' ),
				'get_value_callback' => 'ms_binding_value',
			)
		);
	}
);

function ms_binding_value( array $args, WP_Block $block ): ?string {
	$key     = isset( $args['key'] ) ? sanitize_key( $args['key'] ) : '';
	$post_id = (int) ( $block->context['postId'] ?? get_the_ID() );
	if ( ! $key || ! $post_id ) {
		return null;
	}
	$type = get_post_type( $post_id );

	switch ( $key ) {
		case 'date_range':
			return ms_post_date_range( $post_id ) ?: null;
		case 'status':
			return ms_status_label( ms_status( $post_id ) ) ?: null;
		case 'price':
			return ms_price_label( $post_id );
		case 'work_details':
			$bits = array_filter(
				array(
					get_post_meta( $post_id, 'ms_year', true ),
					get_post_meta( $post_id, 'ms_materials', true ),
					get_post_meta( $post_id, 'ms_dimensions', true ),
					get_post_meta( $post_id, 'ms_edition', true ),
				)
			);
			return $bits ? implode( ' · ', $bits ) : null;
		case 'artists':
			$names = array_map( 'get_the_title', ms_post_artists( $post_id ) );
			return $names ? implode( ', ', $names ) : null;
	}

	// Only expose fields that are in the schema for this post type.
	if ( ! $type || ! ms_field( $type, $key ) ) {
		return null;
	}
	$value = get_post_meta( $post_id, $key, true );
	return ( '' === $value || false === $value ) ? null : (string) $value;
}

/** Price text for a work: respects the "show price" switch and availability. */
function ms_price_label( int $work_id ): ?string {
	if ( ! get_post_meta( $work_id, 'ms_in_shop', true ) ) {
		return null; // Not a shop item: no price line at all.
	}
	if ( 'sold' === get_post_meta( $work_id, 'ms_availability', true ) ) {
		return __( 'Sold', 'ms-core' );
	}
	$price = (string) get_post_meta( $work_id, 'ms_price', true );
	if ( $price && get_post_meta( $work_id, 'ms_show_price', true ) ) {
		return $price;
	}
	return __( 'Price on request', 'ms-core' );
}
