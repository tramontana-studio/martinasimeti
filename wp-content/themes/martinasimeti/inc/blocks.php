<?php
/**
 * Two small server-rendered blocks, no JS build:
 *
 *  ms-core/related         lists content related to the current post
 *  ms-core/request-button  "Request this work" form for works
 *
 * They use apiVersion 3 with supports.autoRegister (WordPress 6.7+), so they
 * appear in the inserter and preview via ServerSideRender with no editor JS.
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	static function (): void {
		register_block_type(
			MS_CORE_DIR . 'blocks/related',
			array( 'render_callback' => 'ms_render_related_block' )
		);
		register_block_type(
			MS_CORE_DIR . 'blocks/request-button',
			array( 'render_callback' => 'ms_render_request_block' )
		);
	}
);

function ms_related_labels(): array {
	return array(
		'artist'     => __( 'Artists', 'ms-core' ),
		'exhibition' => __( 'Exhibitions', 'ms-core' ),
		'fair'       => __( 'Fairs', 'ms-core' ),
		'work'       => __( 'Works', 'ms-core' ),
		'post'       => __( 'News', 'ms-core' ),
	);
}

function ms_render_related_block( array $attributes, string $content, WP_Block $block ): string {
	$show    = $attributes['show'] ?? 'exhibition';
	$limit   = max( 1, min( 48, (int) ( $attributes['limit'] ?? 12 ) ) );
	$heading = $attributes['heading'] ?? '';
	$post_id = (int) ( $block->context['postId'] ?? get_the_ID() );
	$labels  = ms_related_labels();

	if ( ! $post_id || ! isset( $labels[ $show ] ) || get_post_type( $post_id ) === $show ) {
		return '';
	}

	$ids = array_slice( ms_related_ids( $post_id, $show ), 0, $limit );
	if ( ! $ids ) {
		return '';
	}

	$heading = '' !== $heading ? $heading : $labels[ $show ];
	$out     = '<section ' . get_block_wrapper_attributes( array( 'class' => 'ms-related ms-related--' . $show ) ) . '>';
	$out    .= '<h2 class="ms-related__heading">' . esc_html( $heading ) . '</h2><ul class="ms-related__list">';

	foreach ( $ids as $id ) {
		$out .= ms_related_item_html( $id );
	}

	return $out . '</ul></section>';
}

/** One list item (thumbnail, title, meta) for a related post. */
function ms_related_item_html( int $id ): string {
	$type  = get_post_type( $id );
	$meta  = '';
	$thumb = get_the_post_thumbnail( $id, 'medium_large', array( 'loading' => 'lazy' ) );

	if ( in_array( $type, ms_dated_types(), true ) ) {
		$meta = ms_post_date_range( $id );
	} elseif ( 'work' === $type ) {
		$bits = array_filter( array( implode( ', ', array_map( 'get_the_title', ms_post_artists( $id ) ) ), get_post_meta( $id, 'ms_year', true ) ) );
		$meta = implode( ', ', $bits );
	} elseif ( 'post' === $type ) {
		$meta = get_the_date( '', $id );
	}

	$out  = '<li class="ms-related__item">';
	$out .= '<a href="' . esc_url( get_permalink( $id ) ) . '">';
	$out .= $thumb ? '<span class="ms-related__image">' . $thumb . '</span>' : '';
	$out .= '<span class="ms-related__title">' . esc_html( get_the_title( $id ) ) . '</span>';
	$out .= $meta ? '<span class="ms-related__meta">' . esc_html( $meta ) . '</span>' : '';
	$out .= '</a></li>';

	return $out;
}

function ms_render_request_block( array $attributes, string $content, WP_Block $block ): string {
	$post_id = (int) ( $block->context['postId'] ?? get_the_ID() );
	if ( ! $post_id || 'work' !== get_post_type( $post_id ) ) {
		return '';
	}
	if ( ! get_post_meta( $post_id, 'ms_in_shop', true ) ) {
		return '';
	}
	if ( 'sold' === get_post_meta( $post_id, 'ms_availability', true ) ) {
		return '<p ' . get_block_wrapper_attributes( array( 'class' => 'ms-request ms-request--sold' ) ) . '>' . esc_html__( 'This work has been sold.', 'ms-core' ) . '</p>';
	}

	$label = $attributes['label'] ?? __( 'Request this work', 'ms-core' );
	$state = isset( $_GET['ms_request'] ) ? sanitize_key( wp_unslash( $_GET['ms_request'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

	ob_start();
	?>
	<div <?php echo get_block_wrapper_attributes( array( 'class' => 'ms-request', 'id' => 'ms-request' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
		<?php if ( 'sent' === $state ) : ?>
			<p class="ms-request__notice" role="status"><?php esc_html_e( 'Thank you. Your request has been sent and the gallery will be in touch.', 'ms-core' ); ?></p>
		<?php else : ?>
			<?php if ( 'error' === $state ) : ?>
				<p class="ms-request__notice ms-request__notice--error" role="alert"><?php esc_html_e( 'Sorry, we could not send your request. Please check your details and try again.', 'ms-core' ); ?></p>
			<?php endif; ?>
			<details class="ms-request__details" <?php echo 'error' === $state ? 'open' : ''; ?>>
				<summary class="wp-block-button__link wp-element-button"><?php echo esc_html( $label ); ?></summary>
				<form class="ms-request__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ms_request">
					<input type="hidden" name="work_id" value="<?php echo (int) $post_id; ?>">
					<?php wp_nonce_field( 'ms_request_' . $post_id, 'ms_request_nonce' ); ?>
					<p><label><?php esc_html_e( 'Name', 'ms-core' ); ?><br><input type="text" name="name" required maxlength="120"></label></p>
					<p><label><?php esc_html_e( 'Email', 'ms-core' ); ?><br><input type="email" name="email" required maxlength="200"></label></p>
					<p><label><?php esc_html_e( 'Message (optional)', 'ms-core' ); ?><br><textarea name="message" rows="4" maxlength="2000"></textarea></label></p>
					<p class="ms-request__hp" aria-hidden="true" style="position:absolute;left:-9999px;"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>
					<p><button type="submit" class="wp-block-button__link wp-element-button"><?php esc_html_e( 'Send request', 'ms-core' ); ?></button></p>
				</form>
			</details>
		<?php endif; ?>
	</div>
	<?php
	return (string) ob_get_clean();
}
