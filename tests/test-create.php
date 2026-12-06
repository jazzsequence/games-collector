<?php
/**
 * Integration tests for the game creation service.
 *
 * Needs the WordPress test library (phpunit.xml.dist).
 *
 * @package GC\GamesCollector
 */

use GC\GamesCollector\Game;

/**
 * Creation service tests.
 *
 * @group game
 */
class GC_Test_Create extends WP_UnitTestCase {

	/**
	 * FX-W2's facts.
	 *
	 * @var array
	 */
	private $data = [
		'title'       => 'Harbor Lights',
		'bgg_id'      => 9000002,
		'min_players' => 1,
		'max_players' => 5,
		'age'         => 12,
		'min_time'    => 90,
		'max_time'    => 90,
	];

	/**
	 * A contributor creates a draft with the six keys; the action fires once.
	 */
	public function test_contributor_creates_a_draft() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'contributor' ] ) );
		$created = [];
		add_action(
			'gc_game_created',
			function ( $post_id ) use ( &$created ) {
				$created[] = $post_id;
			}
		);

		$post_id = Game\create( $this->data );

		$this->assertIsInt( $post_id );
		$this->assertSame( [ $post_id ], $created );
		$this->assertSame( 'draft', get_post_status( $post_id ) );
		$this->assertSame( '9000002', get_post_meta( $post_id, '_gc_bgg_id', true ) );
		$this->assertSame( 'https://www.boardgamegeek.com/boardgame/9000002/', get_post_meta( $post_id, '_gc_link', true ) );
	}

	/**
	 * A subscriber can't create a game.
	 */
	public function test_subscriber_is_refused() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

		$this->assertWPError( Game\create( $this->data ) );
		$this->assertSame( 0, (int) wp_count_posts( 'gc_game' )->draft );
	}

	/**
	 * A second create() for the same BGG ID returns gc_game_exists with the first post ID.
	 */
	public function test_same_bgg_id_is_reported() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$first = Game\create( $this->data );

		$second = Game\create( $this->data );

		$this->assertSame( 'gc_game_exists', $second->get_error_code() );
		$this->assertSame( $first, $second->get_error_data()['post_id'] );
	}

	/**
	 * update() fires gc_game_updated.
	 */
	public function test_update_fires_action() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$post_id = Game\create( $this->data );
		$updated = 0;
		add_action(
			'gc_game_updated',
			function () use ( &$updated ) {
				$updated++;
			}
		);

		Game\update( $post_id, [ 'max_players' => 6 ] );

		$this->assertSame( 1, $updated );
		$this->assertSame( '6', get_post_meta( $post_id, '_gc_max_players', true ) );
	}
}
