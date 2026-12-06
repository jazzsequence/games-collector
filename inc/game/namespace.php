<?php
/**
 * Games Collector Game CPT
 *
 * @package GC\GamesCollector\Game
 * @since   0.1
 */

namespace GC\GamesCollector\Game;

use GC\GamesCollector\Display;

/**
 * Register the Game CPT.
 *
 * @since 0.1
 */
function register_cpt() {
	register_extended_post_type( 
		'gc_game', 
		[
			'supports'            => [ 'title', 'thumbnail' ],
			'menu_icon'           => Display\get_svg( 'dice' ),
			'exclude_from_search' => true,
			'publicly_queryable'  => false,
			'show_in_nav_menus'   => false,
			'show_in_rest'        => true,
			'rest_base'           => 'games',
			// Custom columns.
			'admin_cols'          => [
				'players'    => [
					'title'    => __( '# of Players', 'games-collector' ),
					'function' => __NAMESPACE__ . '\\the_number_of_players',
				],
				'time'       => [
					'title'    => __( 'Playing Time', 'games-collector' ),
					'meta_key' => '_gc_time',
				],
				'age'        => [
					'title'    => __( 'Age', 'games-collector' ),
					'function' => __NAMESPACE__ . '\\the_age',
				],
				'difficulty' => [
					'title'    => __( 'Difficulty', 'games-collector' ),
					'function' => __NAMESPACE__ . '\\the_difficulty',
				],
				'attributes' => [
					'taxonomy' => 'gc_attribute',
				],
				'date'       => [
					'title'    => __( 'Date added', 'games-collector' ),
				],
			],
			// Dropdown filters.
			'admin_filters'       => [],
		], 
		[
			'singular'      => __( 'Game', 'games-collector' ),
			'plural'        => __( 'Games', 'games-collector' ),
			'slug'          => 'game',
		]
	);
}

/**
 * Add custom fields to the CPT
 *
 * @since  0.1
 */
function fields() {
	$prefix = '_gc_';

	$cmb = new_cmb2_box( [
		'id'            => $prefix . 'metabox',
		'title'         => __( 'Game Details', 'games-collector' ),
		'object_types'  => [ 'gc_game' ],
	]);

	$cmb->add_field([
		'name'       => __( 'Minimum Number of Players', 'games-collector' ),
		'id'         => $prefix . 'min_players',
		'type'       => 'text_small',
		'attributes' => [
			'type'        => 'number',
			'placeholder' => '1',
		],
	]);

	$cmb->add_field([
		'name'       => __( 'Maximum Number of Players', 'games-collector' ),
		'id'         => $prefix . 'max_players',
		'type'       => 'text_small',
		'attributes' => [
			'type'        => 'number',
			'placeholder' => '4',
		],
	]);

	$cmb->add_field([
		'name'       => __( 'Playing Time', 'games-collector' ),
		'id'         => $prefix . 'time',
		'type'       => 'text_small',
		'desc'       => __( 'Average time range, in minutes (e.g. 45-90).', 'games-collector' ),
		'attributes' => [
			'placeholder' => '20-30',
		],
	]);

	$cmb->add_field([
		'name'       => __( 'Ages', 'games-collector' ),
		'id'         => $prefix . 'age',
		'type'       => 'text_small',
		'desc'       => __( 'Recommended minimum age (e.g. 10 would mean the game is best for ages 10+).', 'games-collector' ),
		'attributes' => [
			'type'        => 'number',
			'placeholder' => '10',
		],
	]);

	$cmb->add_field([
		'name'       => __( 'Difficulty Level', 'games-collector' ),
		'id'         => $prefix . 'difficulty',
		'type'       => 'radio',
		'desc'       => __( 'How difficult or complex is this game?', 'games-collector' ),
		'options'    => get_difficulties(),
		'default'    => 'easy',
	]);

	$cmb->add_field( [
		'name'       => __( 'More Info Link', 'games-collector' ),
		'id'         => $prefix . 'link',
		'type'       => 'text_url',
		'desc'       => __( 'Link to more information for the game (e.g. Amazon, Wikipedia or Board Game Geek link).', 'games-collector' ),
		'attributes' => [
			'placeholder' => 'https://boardgamegeek.com/boardgame/random',
		],
	] );
}

/**
 * Returns the number of players (min to max) for a game.
 *
 * @since  0.2
 * @param  int $post_id The Post ID to retrieve the number of players for.
 * @return string       The number of players for the game.
 */
function get_number_of_players( $post_id = 0 ) {
	if ( 0 === $post_id ) {
		global $post;
		$post_id = $post->ID;
	}

	$players_min_max = get_players_min_max( $post_id );

	if ( isset( $players_min_max['min'] ) && isset( $players_min_max['max'] ) ) {
		return sprintf( '%1$s - %2$s', $players_min_max['min'], $players_min_max['max'] );
	}

	return;
}

/**
 * Get the min and max number of players for a game.
 *
 * @since  0.2
 * @param  integer $post_id The ID of the game to get the number of players from.
 * @return array            An array containing the minimum and maximum number of players for the game.
 */
function get_players_min_max( $post_id = 0 ) {
	if ( 0 === $post_id ) {
		global $post;
		$post_id = $post->ID;
	}

	$min = get_post_meta( $post_id, '_gc_min_players', true );
	$max = get_post_meta( $post_id, '_gc_max_players', true );

	return [
		'min' => ( 0 !== $min ) ? $min : '',
		'max' => ( 0 !== $max ) ? $max : '',
	];
}

/**
 * Echoes the number of players (min to max) for the current game.
 *
 * @since 0.2
 */
function the_number_of_players() {
	global $post;
	echo esc_html( get_number_of_players( $post->ID ) );
}

/**
 * Returns the age range (e.g. 11+) for a game.
 *
 * @since  0.2
 * @param  int $post_id The Post ID to retrieve the minimum age for.
 * @return string      The age range for the game.
 */
function get_age( $post_id = 0 ) {
	if ( 0 === $post_id ) {
		global $post;
		$post_id = $post->ID;
	}

	$age = get_post_meta( $post_id, '_gc_age', true );

	if ( $age ) {
		return sprintf( '%s+', $age );
	}

	return;
}

/**
 * Echoes the age range (e.g. 11+) for the current game.
 *
 * @since 0.2
 */
function the_age() {
	global $post;
	echo esc_html( get_age( $post->ID ) );
}

/**
 * Returns the difficulty for a game.
 *
 * @since  0.2
 * @param  integer $post_id The ID for the game to get the difficulty for.
 * @return string           The human-readable difficulty level (not the meta value saved).
 */
function get_difficulty( $post_id = 0 ) {
	if ( 0 === $post_id ) {
		global $post;
		$post_id = $post->ID;
	}

	$difficulty = get_post_meta( $post_id, '_gc_difficulty', true );
	return ( $difficulty ) ? get_difficulties( $difficulty ) : false;
}

/**
 * Echoes the difficulty for the current game.
 *
 * @since 0.2
 */
function the_difficulty() {
	global $post;
	echo esc_html( get_difficulty( $post->ID ) );
}

/**
 * Returns an array of difficulties or a single difficulty if a valid difficulty is passed.
 *
 * @since 0.2
 * @param  string $difficulty A valid difficulty to match. If none is passed, will return all the difficulties.
 * @return array The array of game difficulties.
 */
function get_difficulties( $difficulty = '' ) {
	$difficulties = [
		'easy'      => __( 'Easy', 'games-collector' ),
		'moderate'  => __( 'Moderate', 'games-collector' ),
		'difficult' => __( 'Difficult', 'games-collector' ),
		'hardcore'  => __( 'Hard Core (experienced gamers only!)', 'games-collector' ),
	];

	if ( '' === $difficulty ) {
		return apply_filters( 'gc_filter_all_game_difficulties', $difficulties );
	}

	if ( isset( $difficulties[ $difficulty ] ) ) {
		return apply_filters( "gc_filter_$difficulty", $difficulties[ $difficulty ] );
	}

	return __( 'Invalid difficulty given.', 'games-collector' );
}

/**
 * Returns the game classes based on meta.
 *
 * @since  0.2
 * @param  string  $classes Any classes you want to pass directly to the game classes.
 * @param  integer $post_id The post ID of the game.
 * @return string           The classes for this game.
 */
function get_game_classes( $classes = '', $post_id = 0 ) {
	if ( 0 === $post_id ) {
		global $post;
		$post_id = $post->ID;
	}

	$players    = get_players_min_max( $post_id );
	$age        = get_post_meta( $post_id, '_gc_age', true );
	$difficulty = get_post_meta( $post_id, '_gc_difficulty', true );
	$length     = get_game_length( $post_id );

	if ( isset( $players['min'] ) ) {
		$classes .= ' min-' . $players['min'] . '-players';
	}

	if ( isset( $players['max'] ) ) {
		if ( absint( $players['max'] ) >= 8 ) {
			$classes .= ' 8-or-more-players';
		} else {
			$classes .= ' max-' . $players['max'] . '-players';
		}
	}

	if ( isset( $players['min'] ) && ! isset( $players['max'] ) ) {
		$classes .= ' ' . $players['min'] . '-players';
	}

	if ( $age ) {
		if ( absint( $age ) >= 13 ) {
			$classes .= ' mature';
		} else {
			$classes .= " $age-and-up";
		}
	}

	if ( $difficulty ) {
		$classes .= " $difficulty";
	}

	$classes .= ( '' !== $length ) ? ' ' . $length : '';

	return apply_filters( 'gc_filter_game_classes', $classes );
}

/**
 * Returns a string based on max game length to determine whether a game is short (less than 15 minutes max) or long (more than an hour).
 *
 * @param  integer $post_id The post ID of the game.
 * @return string           The length of the game (if it's short or long).
 */
function get_game_length( $post_id = 0 ) {
	if ( 0 === $post_id ) {
		global $post;
		$post_id = $post->ID;
	}

	$classes = '';

	$game_time = str_replace( ' ', '', get_post_meta( $post_id, '_gc_time', true ) );
	$time      = explode( '-', $game_time );
	$time      = isset( $time[1] ) ? $time[1] : $time[0];

	if ( $game_time ) {
		switch ( $time ) {
			case ( absint( $time ) <= 20 ):
				$classes .= 'short';
				break;

			case ( absint( $time ) > 60 ):
				$classes .= 'long';
				break;

			default:
				break;
		}
	}

	return apply_filters( 'gc_filter_game_length', $classes );
}

/**
 * Statuses create() and update() accept.
 *
 * @since 2.1.0
 * @return string[]
 */
function get_writable_statuses() {
	return [ 'draft', 'pending', 'publish', 'private' ];
}

/**
 * Create a game.
 *
 * The one write path for games. The BGG importer uses it, and so can other
 * plugins, so every new game gets the same meta keys and fires the same action.
 *
 * Keys in $data, all optional except title:
 * - title (string): Game title. Required.
 * - status (string): draft (default), pending, publish or private.
 * - bgg_id (int): BoardGameGeek ID. A game that already holds this ID, in any
 *   status but auto-draft, is returned as a gc_game_exists error.
 * - allow_duplicate (bool): Skip that check and make a second copy.
 * - min_players, max_players, age (int).
 * - time (string), or min_time and max_time (int): stored as "45" or "45-60".
 * - link (string): Defaults to the BGG page when bgg_id is given.
 *
 * @since  2.1.0
 * @param  array $data Game data.
 * @return int|\WP_Error The new post ID, or an error.
 */
function create( array $data ) {
	$type = get_post_type_object( 'gc_game' );
	if ( ! $type ) {
		return new \WP_Error( 'gc_game_type_missing', esc_html__( 'The gc_game post type is not registered.', 'games-collector' ), [ 'status' => 500 ] );
	}

	if ( ! current_user_can( $type->cap->create_posts ) ) {
		return new \WP_Error( 'gc_game_forbidden', esc_html__( 'You are not allowed to create games.', 'games-collector' ), [ 'status' => 403 ] );
	}

	$title = isset( $data['title'] ) ? sanitize_text_field( $data['title'] ) : '';
	if ( '' === trim( $title ) ) {
		return new \WP_Error( 'gc_game_missing_title', esc_html__( 'A game needs a title.', 'games-collector' ), [ 'status' => 400 ] );
	}

	$status = isset( $data['status'] ) ? sanitize_key( $data['status'] ) : 'draft';
	if ( ! in_array( $status, get_writable_statuses(), true ) ) {
		return new \WP_Error( 'gc_game_invalid_status', esc_html__( 'That status is not allowed for a new game.', 'games-collector' ), [ 'status' => 400 ] );
	}

	if ( in_array( $status, [ 'publish', 'private' ], true ) && ! current_user_can( $type->cap->publish_posts ) ) {
		return new \WP_Error( 'gc_game_forbidden', esc_html__( 'You are not allowed to publish games.', 'games-collector' ), [ 'status' => 403 ] );
	}

	$bgg_id = isset( $data['bgg_id'] ) ? absint( $data['bgg_id'] ) : 0;
	if ( $bgg_id && empty( $data['allow_duplicate'] ) ) {
		$existing = get_posts(
			[
				'post_type'      => 'gc_game',
				'post_status'    => [ 'publish', 'future', 'draft', 'pending', 'private', 'trash' ],
				'meta_key'       => '_gc_bgg_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $bgg_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			]
		);

		if ( $existing ) {
			return new \WP_Error(
				'gc_game_exists',
				esc_html__( 'A game with that BoardGameGeek ID already exists.', 'games-collector' ),
				[
					'status'  => 409,
					'post_id' => (int) $existing[0],
				]
			);
		}
	}

	$post_id = wp_insert_post(
		wp_slash(
			[
				'post_type'   => 'gc_game',
				'post_title'  => $title,
				'post_status' => $status,
				'post_author' => get_current_user_id(),
			]
		),
		true
	);

	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}

	$meta_data = $data;
	if ( $bgg_id && ! array_key_exists( 'link', $meta_data ) ) {
		$meta_data['link'] = sprintf( 'https://www.boardgamegeek.com/boardgame/%d/', $bgg_id );
	}

	foreach ( get_meta_values( $meta_data ) as $key => $value ) {
		add_post_meta( $post_id, $key, $value, true );
	}

	/**
	 * Fires after create() makes a game.
	 *
	 * @since 2.1.0
	 * @param int   $post_id The new game's post ID.
	 * @param array $data    The data passed to create().
	 */
	do_action( 'gc_game_created', $post_id, $data );

	return $post_id;
}

/**
 * Update a game.
 *
 * Takes the same keys as create() and changes only the ones given.
 *
 * @since  2.1.0
 * @param  int   $post_id Game post ID.
 * @param  array $data    Game data.
 * @return int|\WP_Error The post ID, or an error.
 */
function update( $post_id, array $data ) {
	$post_id = absint( $post_id );
	if ( 'gc_game' !== get_post_type( $post_id ) ) {
		return new \WP_Error( 'gc_game_not_found', esc_html__( 'No game with that ID.', 'games-collector' ), [ 'status' => 404 ] );
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return new \WP_Error( 'gc_game_forbidden', esc_html__( 'You are not allowed to edit this game.', 'games-collector' ), [ 'status' => 403 ] );
	}

	$fields = [];
	if ( array_key_exists( 'title', $data ) ) {
		$fields['post_title'] = sanitize_text_field( $data['title'] );
	}
	if ( array_key_exists( 'status', $data ) ) {
		$status = sanitize_key( $data['status'] );
		if ( ! in_array( $status, get_writable_statuses(), true ) ) {
			return new \WP_Error( 'gc_game_invalid_status', esc_html__( 'That status is not allowed for a game.', 'games-collector' ), [ 'status' => 400 ] );
		}
		$fields['post_status'] = $status;
	}

	if ( $fields ) {
		$result = wp_update_post( wp_slash( array_merge( [ 'ID' => $post_id ], $fields ) ), true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
	}

	foreach ( get_meta_values( $data ) as $key => $value ) {
		update_post_meta( $post_id, $key, $value );
	}

	/**
	 * Fires after update() changes a game.
	 *
	 * @since 2.1.0
	 * @param int   $post_id The game's post ID.
	 * @param array $data    The data passed to update().
	 */
	do_action( 'gc_game_updated', $post_id, $data );

	return $post_id;
}

/**
 * Map create() and update() data to the meta keys the plugin stores.
 *
 * Only keys present in $data are returned, in the order the importer has
 * always written them.
 *
 * @since  2.1.0
 * @param  array $data Game data.
 * @return array Meta key => value.
 */
function get_meta_values( array $data ) {
	$meta = [];

	foreach ( [ 'min_players', 'max_players', 'age' ] as $key ) {
		if ( array_key_exists( $key, $data ) ) {
			$meta[ '_gc_' . $key ] = absint( $data[ $key ] );
		}
	}

	if ( array_key_exists( 'link', $data ) ) {
		$meta['_gc_link'] = esc_url_raw( $data['link'] );
	}

	if ( array_key_exists( 'bgg_id', $data ) ) {
		$meta['_gc_bgg_id'] = absint( $data['bgg_id'] );
	}

	if ( array_key_exists( 'time', $data ) ) {
		$meta['_gc_time'] = sanitize_text_field( $data['time'] );
	} elseif ( array_key_exists( 'min_time', $data ) || array_key_exists( 'max_time', $data ) ) {
		$min = absint( $data['min_time'] ?? $data['max_time'] );
		$max = absint( $data['max_time'] ?? $min );

		$meta['_gc_time'] = $min === $max ? (string) $min : $min . '-' . $max;
	}

	return $meta;
}
