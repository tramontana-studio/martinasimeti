<?php
/**
 * Shop requests: handles the "Request this work" form.
 *
 * Every request is stored as a private ms_request post (so nothing is lost if
 * email fails) and emailed to the gallery. Recipient: the ms_request_email
 * filter, defaulting to the site admin email.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_post_nopriv_ms_request', 'ms_handle_request' );
add_action( 'admin_post_ms_request', 'ms_handle_request' );

function ms_request_redirect( int $work_id, string $state ): void {
	$url = $work_id ? get_permalink( $work_id ) : home_url( '/' );
	wp_safe_redirect( add_query_arg( 'ms_request', $state, $url ) . '#ms-request' );
	exit;
}

function ms_handle_request(): void {
	$work_id = isset( $_POST['work_id'] ) ? absint( $_POST['work_id'] ) : 0;

	if ( ! $work_id || 'work' !== get_post_type( $work_id ) || 'publish' !== get_post_status( $work_id ) ) {
		wp_die( esc_html__( 'Invalid request.', 'ms-core' ), '', array( 'response' => 400 ) );
	}
	if ( ! isset( $_POST['ms_request_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['ms_request_nonce'] ), 'ms_request_' . $work_id ) ) {
		ms_request_redirect( $work_id, 'error' );
	}

	// Honeypot: bots fill the hidden field. Pretend success, store nothing.
	if ( ! empty( $_POST['website'] ) ) {
		ms_request_redirect( $work_id, 'sent' );
	}

	// Simple rate limit: 5 requests per hour per IP (hashed, never stored raw).
	$ip_hash = 'ms_req_' . md5( ( $_SERVER['REMOTE_ADDR'] ?? '' ) . wp_salt() );
	$count   = (int) get_transient( $ip_hash );
	if ( $count >= 5 ) {
		ms_request_redirect( $work_id, 'error' );
	}
	set_transient( $ip_hash, $count + 1, HOUR_IN_SECONDS );

	$name    = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
	$email   = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
	$message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';

	if ( '' === $name || ! is_email( $email ) ) {
		ms_request_redirect( $work_id, 'error' );
	}
	$name    = mb_substr( $name, 0, 120 );
	$message = mb_substr( $message, 0, 2000 );

	$work_title = get_the_title( $work_id );
	$artists    = implode( ', ', array_map( 'get_the_title', ms_post_artists( $work_id ) ) );

	$request_id = wp_insert_post(
		array(
			'post_type'    => 'ms_request',
			'post_status'  => 'publish',
			/* translators: 1: work title, 2: requester name */
			'post_title'   => sprintf( __( '%1$s — %2$s', 'ms-core' ), $work_title, $name ),
			'post_content' => $message,
			'meta_input'   => array(
				'ms_req_work'  => $work_id,
				'ms_req_name'  => $name,
				'ms_req_email' => $email,
			),
		)
	);

	$to      = apply_filters( 'ms_request_email', get_option( 'admin_email' ) );
	$subject = sprintf( /* translators: %s: work title */ __( 'Request: %s', 'ms-core' ), $work_title );
	$body    = sprintf(
		"Work: %s%s\nLink: %s\n\nName: %s\nEmail: %s\n\n%s\n",
		$work_title,
		$artists ? ' (' . $artists . ')' : '',
		get_permalink( $work_id ),
		$name,
		$email,
		$message
	);
	// sanitize_email strips newlines, so the Reply-To header can't be injected into.
	$headers = array( 'Reply-To: ' . $email );

	$sent = wp_mail( $to, $subject, $body, $headers );

	if ( is_wp_error( $request_id ) && ! $sent ) {
		ms_request_redirect( $work_id, 'error' );
	}
	ms_request_redirect( $work_id, 'sent' );
}
