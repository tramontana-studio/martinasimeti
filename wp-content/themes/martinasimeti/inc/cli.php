<?php
/**
 * WP-CLI helpers (development only).
 *
 *   studio wp ms seed     Create demo artists, exhibitions, fairs, works, news.
 *   studio wp ms unseed   Remove everything seed created.
 */

defined( 'ABSPATH' ) || exit;

class MS_CLI {

	private const FLAG = '_ms_seed';

	/** Create demo content with relationships. */
	public function seed(): void {
		$today = current_datetime();
		$d     = static fn( string $mod ): string => $today->modify( $mod )->format( 'Y-m-d' );

		$artists = array();
		foreach ( array( 'Anna Verdi', 'Luca Bianchi', 'Sofia Neri' ) as $i => $name ) {
			$artists[ $name ] = $this->make(
				'artist',
				$name,
				array(
					'ms_born'        => 'b. 198' . $i . ', Milan',
					'ms_represented' => $i < 2,
				)
			);
		}
		list( $anna, $luca, $sofia ) = array_values( $artists );

		$ex_current  = $this->make( 'exhibition', 'Current Show', array( 'ms_start_date' => $d( '-10 days' ), 'ms_end_date' => $d( '+20 days' ), 'ms_venue' => 'Milan' ) );
		$ex_upcoming = $this->make( 'exhibition', 'Upcoming Show', array( 'ms_start_date' => $d( '+30 days' ), 'ms_end_date' => $d( '+60 days' ) ) );
		$ex_past     = $this->make( 'exhibition', 'Past Show', array( 'ms_start_date' => $d( '-90 days' ), 'ms_end_date' => $d( '-60 days' ) ) );
		$ex_open     = $this->make( 'exhibition', 'Open-ended Show', array( 'ms_start_date' => $d( '-5 days' ) ) );

		$fair = $this->make( 'fair', 'Art Fair', array( 'ms_start_date' => $d( '+10 days' ), 'ms_end_date' => $d( '+14 days' ), 'ms_city' => 'Basel', 'ms_booth' => 'B14' ) );

		$w1 = $this->make( 'work', 'Untitled (Blue)', array( 'ms_year' => '2024', 'ms_in_shop' => true, 'ms_availability' => 'available', 'ms_price' => '€ 4,500', 'ms_show_price' => true ) );
		$w2 = $this->make( 'work', 'Untitled (Red)', array( 'ms_year' => '2023', 'ms_in_shop' => true, 'ms_availability' => 'sold', 'ms_price' => '€ 3,000' ) );
		$w3 = $this->make( 'work', 'Study', array( 'ms_year' => '2022', 'ms_in_shop' => false ) );

		$news = $this->make( 'post', 'News about the current show', array() );

		// Artist links (taxonomy).
		$this->artists( $ex_current, array( $anna, $luca ) );
		$this->artists( $ex_upcoming, array( $sofia ) );
		$this->artists( $ex_past, array( $anna ) );
		$this->artists( $ex_open, array( $luca ) );
		$this->artists( $fair, array( $anna, $sofia ) );
		$this->artists( $w1, array( $anna ) );
		$this->artists( $w2, array( $anna ) );
		$this->artists( $w3, array( $luca ) );
		$this->artists( $news, array( $anna ) );

		// Other links (meta rows).
		add_post_meta( $fair, MS_LINK_KEY, $ex_upcoming );
		add_post_meta( $w1, MS_LINK_KEY, $ex_current );
		add_post_meta( $w3, MS_LINK_KEY, $ex_current );
		add_post_meta( $news, MS_LINK_KEY, $ex_current );

		WP_CLI::success( 'Seeded demo content.' );
	}

	/** Delete seeded content. */
	public function unseed(): void {
		$ids = get_posts(
			array(
				'post_type'      => array( 'artist', 'exhibition', 'fair', 'work', 'post', 'ms_request' ),
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => self::FLAG, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
		WP_CLI::success( 'Removed ' . count( $ids ) . ' seeded posts.' );
	}

	private function make( string $type, string $title, array $meta ): int {
		$id = wp_insert_post(
			array(
				'post_type'   => $type,
				'post_title'  => $title,
				'post_status' => 'publish',
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			WP_CLI::error( $id->get_error_message() );
		}
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, is_bool( $value ) ? (int) $value : $value );
		}
		update_post_meta( $id, self::FLAG, '1' );
		return (int) $id;
	}

	private function artists( int $post_id, array $artist_ids ): void {
		$terms = array_filter( array_map( 'ms_artist_term_id', $artist_ids ) );
		wp_set_object_terms( $post_id, array_values( $terms ), 'ms_artist' );
	}
}

WP_CLI::add_command( 'ms', 'MS_CLI' );
