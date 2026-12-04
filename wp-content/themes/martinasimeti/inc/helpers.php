<?php
/**
 * Small shared helpers: dates, status, artists.
 */

defined( 'ABSPATH' ) || exit;

/** Post types that have a start/end date range. */
function ms_dated_types(): array {
	return array( 'exhibition', 'fair' );
}

/** Post types that can be linked to artists (via the ms_artist taxonomy). */
function ms_artist_linked_types(): array {
	return array( 'exhibition', 'fair', 'work', 'post' );
}

/** Today's date in the site's timezone, Y-m-d. */
function ms_today(): string {
	return current_datetime()->format( 'Y-m-d' );
}

/** Validate a Y-m-d string. Returns the string or ''. */
function ms_clean_date( $value ): string {
	$value = is_string( $value ) ? trim( $value ) : '';
	$dt    = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
	return ( $dt && $dt->format( 'Y-m-d' ) === $value ) ? $value : '';
}

/** Format a Y-m-d date in the site's timezone. */
function ms_format_date( string $ymd, string $format ): string {
	$dt = date_create_immutable( $ymd, wp_timezone() );
	return $dt ? wp_date( $format, $dt->getTimestamp() ) : '';
}

/**
 * Human date range, e.g. "12–30 March 2026", "12 March – 30 April 2026",
 * "From 12 March 2026".
 */
function ms_date_range( string $start, string $end = '' ): string {
	$start = ms_clean_date( $start );
	$end   = ms_clean_date( $end );
	if ( ! $start ) {
		return '';
	}
	if ( ! $end ) {
		/* translators: %s: start date */
		return sprintf( __( 'From %s', 'ms-core' ), ms_format_date( $start, 'j F Y' ) );
	}
	if ( $start === $end ) {
		return ms_format_date( $start, 'j F Y' );
	}
	$sy = substr( $start, 0, 4 );
	$ey = substr( $end, 0, 4 );
	$sm = substr( $start, 0, 7 );
	$em = substr( $end, 0, 7 );

	if ( $sm === $em ) {
		return ms_format_date( $start, 'j' ) . '–' . ms_format_date( $end, 'j F Y' );
	}
	if ( $sy === $ey ) {
		return ms_format_date( $start, 'j F' ) . ' – ' . ms_format_date( $end, 'j F Y' );
	}
	return ms_format_date( $start, 'j F Y' ) . ' – ' . ms_format_date( $end, 'j F Y' );
}

/** Date range for a post (exhibition or fair). */
function ms_post_date_range( int $post_id ): string {
	return ms_date_range(
		(string) get_post_meta( $post_id, 'ms_start_date', true ),
		(string) get_post_meta( $post_id, 'ms_end_date', true )
	);
}

/**
 * Status of a dated post: 'current', 'upcoming', 'past' or '' (no dates).
 * No end date = open-ended, so it stays current once started.
 */
function ms_status( int $post_id ): string {
	$start = ms_clean_date( get_post_meta( $post_id, 'ms_start_date', true ) );
	$end   = ms_clean_date( get_post_meta( $post_id, 'ms_end_date', true ) );
	$today = ms_today();
	if ( ! $start ) {
		return '';
	}
	if ( $start > $today ) {
		return 'upcoming';
	}
	if ( $end && $end < $today ) {
		return 'past';
	}
	return 'current';
}

function ms_status_label( string $status ): string {
	$labels = array(
		'current'  => __( 'Current', 'ms-core' ),
		'upcoming' => __( 'Upcoming', 'ms-core' ),
		'past'     => __( 'Past', 'ms-core' ),
	);
	return $labels[ $status ] ?? '';
}

/** Artist term ID for an artist post (0 if none). */
function ms_artist_term_id( int $artist_post_id ): int {
	$term_id = (int) get_post_meta( $artist_post_id, '_ms_artist_term', true );
	return ( $term_id && term_exists( $term_id, 'ms_artist' ) ) ? $term_id : 0;
}

/** Artist post ID for an artist term (0 if none). */
function ms_artist_post_id( int $term_id ): int {
	return (int) get_term_meta( $term_id, 'ms_artist_post', true );
}

/**
 * Artist post IDs linked to a post, in the order the editor chose them.
 * Only published artists unless $any_status.
 */
function ms_post_artists( int $post_id, bool $any_status = false ): array {
	$terms = get_the_terms( $post_id, 'ms_artist' );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return array();
	}
	$ids = array();
	foreach ( $terms as $term ) {
		$artist_id = ms_artist_post_id( $term->term_id );
		if ( $artist_id && ( $any_status || 'publish' === get_post_status( $artist_id ) ) ) {
			$ids[] = $artist_id;
		}
	}
	return array_values( array_unique( $ids ) );
}
