<?php
/**
 * Unit tests for patch 4: the game creation service.
 *
 * @package GC\GamesCollector
 */

namespace GC\GamesCollector\Tests\Unit;

use GC\GamesCollector\BGG;
use GC\GamesCollector\Game;
use GC_Unit;
use GC_Unit_Die;
use GC_Unit_Fixtures;
use PHPUnit\Framework\TestCase;
use WP_Error;

require_once GC_UNIT_ROOT . '/inc/game/namespace.php';
require_once GC_UNIT_ROOT . '/inc/bgg/namespace.php';

/**
 * Tests for Game\create(), Game\update() and the importer's use of them.
 */
class CreateTest extends TestCase {

	/**
	 * FX-W2's facts as create() takes them.
	 *
	 * @var array
	 */
	private $harbor_lights_2021 = [
		'title'       => 'Harbor Lights',
		'bgg_id'      => 9000002,
		'min_players' => 1,
		'max_players' => 5,
		'age'         => 12,
		'min_time'    => 90,
		'max_time'    => 90,
	];

	/**
	 * Reset the store and log in a user who can edit posts (a contributor).
	 */
	protected function setUp(): void {
		GC_Unit::reset();
		GC_Unit::$caps = [ 'edit_posts' => true ];
	}

	/**
	 * A single meta value.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 * @return mixed
	 */
	private function meta( $post_id, $key ) {
		return get_post_meta( $post_id, $key, true );
	}

	/**
	 * create() makes one draft with the importer's six keys and fires gc_game_created once.
	 */
	public function test_create_writes_a_draft_with_the_importer_keys() {
		$post_id = Game\create( $this->harbor_lights_2021 );

		$this->assertIsInt( $post_id );
		$this->assertSame( 'draft', get_post( $post_id )->post_status );
		$this->assertSame( 'gc_game', get_post( $post_id )->post_type );
		$this->assertSame( 'Harbor Lights', get_post( $post_id )->post_title );
		$this->assertSame(
			[
				'_gc_min_players' => 1,
				'_gc_max_players' => 5,
				'_gc_age'         => 12,
				'_gc_link'        => 'https://www.boardgamegeek.com/boardgame/9000002/',
				'_gc_bgg_id'      => 9000002,
				'_gc_time'        => '90',
			],
			array_map(
				function ( $values ) {
					return $values[0];
				},
				GC_Unit::$meta[ $post_id ]
			)
		);
		$this->assertSame( [ [ $post_id, $this->harbor_lights_2021 ] ], GC_Unit::fired( 'gc_game_created' ) );
		$this->assertSame( [], GC_Unit::fired( 'gc_game_updated' ) );
	}

	/**
	 * A time range is stored the way the importer stores it.
	 */
	public function test_create_stores_a_time_range() {
		$post_id = Game\create(
			[
				'title'    => 'Harbor Lights',
				'bgg_id'   => 9000001,
				'min_time' => 45,
				'max_time' => 60,
			]
		);

		$this->assertSame( '45-60', $this->meta( $post_id, '_gc_time' ) );
	}

	/**
	 * Without the type's create_posts capability nothing is written and no action fires.
	 */
	public function test_create_needs_the_create_capability() {
		GC_Unit::$caps = [];

		$result = Game\create( $this->harbor_lights_2021 );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'gc_game_forbidden', $result->get_error_code() );
		$this->assertSame( 403, $result->get_error_data()['status'] );
		$this->assertSame( [], GC_Unit::$inserts );
		$this->assertSame( [], GC_Unit::fired( 'gc_game_created' ) );
	}

	/**
	 * Publishing needs publish_posts as well.
	 */
	public function test_create_needs_the_publish_capability_to_publish() {
		$result = Game\create( array_merge( $this->harbor_lights_2021, [ 'status' => 'publish' ] ) );

		$this->assertSame( 'gc_game_forbidden', $result->get_error_code() );
		$this->assertSame( [], GC_Unit::$inserts );

		GC_Unit::$caps['publish_posts'] = true;
		$post_id = Game\create( array_merge( $this->harbor_lights_2021, [ 'status' => 'publish' ] ) );
		$this->assertSame( 'publish', get_post( $post_id )->post_status );
	}

	/**
	 * A title is required and the status must be one create() knows.
	 */
	public function test_create_validates_title_and_status() {
		$this->assertSame( 'gc_game_missing_title', Game\create( [ 'title' => '  ' ] )->get_error_code() );
		$this->assertSame( 'gc_game_invalid_status', Game\create( [ 'title' => 'Harbor Lights', 'status' => 'trash' ] )->get_error_code() );
		$this->assertSame( [], GC_Unit::$inserts );
	}

	/**
	 * FX-K2: FX-C3 already holds 9000002, so create() returns it as an error and writes nothing.
	 * FX-C4 shows drafts count too.
	 */
	public function test_create_reports_an_existing_record_with_the_same_bgg_id() {
		$c3 = GC_Unit_Fixtures::catalog( 'FX-C3' );
		$c4 = GC_Unit_Fixtures::catalog( 'FX-C4' );

		$result = Game\create( $this->harbor_lights_2021 );
		$this->assertSame( 'gc_game_exists', $result->get_error_code() );
		$this->assertSame( $c3, $result->get_error_data()['post_id'] );
		$this->assertSame( 409, $result->get_error_data()['status'] );

		$result = Game\create( [ 'title' => 'Harbor Lights: Storm Season', 'bgg_id' => 9000003 ] );
		$this->assertSame( $c4, $result->get_error_data()['post_id'] );
		$this->assertSame( [], GC_Unit::$inserts );
	}

	/**
	 * allow_duplicate makes a second copy: two posts, same work.
	 */
	public function test_create_makes_a_second_copy_when_asked() {
		$c3 = GC_Unit_Fixtures::catalog( 'FX-C3' );

		$post_id = Game\create( array_merge( $this->harbor_lights_2021, [ 'allow_duplicate' => true ] ) );

		$this->assertIsInt( $post_id );
		$this->assertNotSame( $c3, $post_id );
		$this->assertSame( 9000002, $this->meta( $post_id, '_gc_bgg_id' ) );
	}

	/**
	 * update() changes the given fields and fires gc_game_updated.
	 */
	public function test_update_changes_fields_and_fires_updated() {
		$c1 = GC_Unit_Fixtures::catalog( 'FX-C1' );
		GC_Unit::$caps['edit_post'] = true;

		$result = Game\update( $c1, [ 'max_players' => 6, 'title' => 'Harbor Lights (1998)' ] );

		$this->assertSame( $c1, $result );
		$this->assertSame( 6, $this->meta( $c1, '_gc_max_players' ) );
		$this->assertSame( 2, $this->meta( $c1, '_gc_min_players' ) );
		$this->assertSame( 'Harbor Lights (1998)', get_post( $c1 )->post_title );
		$this->assertSame( [ [ $c1, [ 'max_players' => 6, 'title' => 'Harbor Lights (1998)' ] ] ], GC_Unit::fired( 'gc_game_updated' ) );
	}

	/**
	 * update() refuses other post types, missing posts and users who can't edit the game.
	 */
	public function test_update_refuses_what_it_cannot_change() {
		$c1   = GC_Unit_Fixtures::catalog( 'FX-C1' );
		$post = GC_Unit::add_post( [ 'post_type' => 'post', 'post_title' => 'Harbor Lights' ] );
		GC_Unit::$caps['edit_post'] = true;

		$this->assertSame( 'gc_game_not_found', Game\update( $post, [ 'age' => 8 ] )->get_error_code() );
		$this->assertSame( 'gc_game_not_found', Game\update( 9000999, [ 'age' => 8 ] )->get_error_code() );

		GC_Unit::$caps['edit_post'] = false;
		$this->assertSame( 'gc_game_forbidden', Game\update( $c1, [ 'age' => 8 ] )->get_error_code() );
		$this->assertSame( 10, $this->meta( $c1, '_gc_age' ) );
		$this->assertSame( [], GC_Unit::fired( 'gc_game_updated' ) );
	}

	/**
	 * Run the importer for one BGG ID.
	 *
	 * @param int $bgg_id BGG ID.
	 * @return bool True when it stopped with wp_die().
	 */
	private function import( $bgg_id ) {
		GC_Unit::serve_bgg( GC_Unit_Fixtures::works() );
		$_POST = [
			'nonce_CMB2phpbgg-search-2' => 'fixture-nonce',
			'bgg_search_results'        => (string) $bgg_id,
		];
		try {
			BGG\insert_game();
		} catch ( GC_Unit_Die $die ) {
			return true;
		}
		return false;
	}

	/**
	 * The importer creates through the service: same six keys, one gc_game_created.
	 */
	public function test_importer_creates_through_the_service() {
		$this->assertFalse( $this->import( 9000002 ) );

		$this->assertCount( 1, GC_Unit::$inserts );
		$fired = GC_Unit::fired( 'gc_game_created' );
		$this->assertCount( 1, $fired );
		$post_id = $fired[0][0];
		$this->assertSame( 'https://www.boardgamegeek.com/boardgame/9000002/', $this->meta( $post_id, '_gc_link' ) );
		$this->assertSame( 9000002, $this->meta( $post_id, '_gc_bgg_id' ) );
		$this->assertSame( '90', $this->meta( $post_id, '_gc_time' ) );
	}

	/**
	 * A logged-in user without edit_posts can no longer import (the nonce alone allowed it).
	 */
	public function test_importer_needs_the_create_capability() {
		GC_Unit::$caps = [];

		$this->assertTrue( $this->import( 9000002 ) );
		$this->assertSame( [], GC_Unit::$inserts );
	}
}
