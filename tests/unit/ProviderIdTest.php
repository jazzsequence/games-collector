<?php
/**
 * Unit tests for patch 5: store the BGG thing type and build links from it.
 *
 * @package GC\GamesCollector
 */

namespace GC\GamesCollector\Tests\Unit;

use GC\GamesCollector\Api;
use GC\GamesCollector\BGG;
use GC_Unit;
use GC_Unit_Die;
use GC_Unit_Fixtures;
use PHPUnit\Framework\TestCase;

require_once GC_UNIT_ROOT . '/inc/bgg/namespace.php';
require_once GC_UNIT_ROOT . '/inc/api/namespace.php';

/**
 * Typed provider ID tests.
 */
class ProviderIdTest extends TestCase {

	/**
	 * Serve the stubbed BGG responses and log in a user who can edit posts,
	 * as the importer's admin page requires.
	 */
	protected function setUp(): void {
		GC_Unit::reset();
		GC_Unit::$caps = [ 'edit_posts' => true ];
		GC_Unit::serve_bgg( GC_Unit_Fixtures::works() );
	}

	/**
	 * Import one BGG ID and return the new post's ID.
	 *
	 * @param int $bgg_id BGG ID.
	 * @return int
	 */
	private function import( $bgg_id ) {
		$_POST = [
			'nonce_CMB2phpbgg-search-2' => 'fixture-nonce',
			'bgg_search_results'        => (string) $bgg_id,
		];
		try {
			BGG\insert_game();
		} catch ( GC_Unit_Die $die ) {
			$this->fail( 'The importer stopped: ' . $die->getMessage() );
		}
		return max( array_keys( GC_Unit::$posts ) );
	}

	/**
	 * get_bgg_game() reports the thing type BGG returned (FX-W3 is an expansion).
	 */
	public function test_get_bgg_game_reports_the_thing_type() {
		$this->assertSame( 'boardgameexpansion', BGG\get_bgg_game( 9000003 )['type'] );
		$this->assertSame( 'boardgame', BGG\get_bgg_game( 9000001 )['type'] );
	}

	/**
	 * FX-W3: the importer stores the type and links to /boardgameexpansion/, not /boardgame/.
	 */
	public function test_importing_an_expansion_stores_its_type_and_link() {
		$post_id = $this->import( 9000003 );

		$this->assertSame( 'boardgameexpansion', get_post_meta( $post_id, '_gc_bgg_type', true ) );
		$this->assertSame( 'https://www.boardgamegeek.com/boardgameexpansion/9000003/', get_post_meta( $post_id, '_gc_link', true ) );
	}

	/**
	 * FX-W1: a board game keeps the link format 2.0.0 writes.
	 */
	public function test_importing_a_board_game_keeps_the_existing_link() {
		$post_id = $this->import( 9000001 );

		$this->assertSame( 'boardgame', get_post_meta( $post_id, '_gc_bgg_type', true ) );
		$this->assertSame( 'https://www.boardgamegeek.com/boardgame/9000001/', get_post_meta( $post_id, '_gc_link', true ) );
	}

	/**
	 * FX-W5: an RPG item links to RPGGeek, never to /boardgame/.
	 */
	public function test_links_follow_the_type() {
		$this->assertSame( 'https://rpggeek.com/rpgitem/9000005/', BGG\get_bgg_link( 9000005, 'rpgitem' ) );
		$this->assertSame( 'https://videogamegeek.com/videogame/9000008/', BGG\get_bgg_link( 9000008, 'videogame' ) );
		$this->assertSame( 'https://www.boardgamegeek.com/boardgameexpansion/9000003/', BGG\get_bgg_link( 9000003, 'boardgameexpansion' ) );
		$this->assertSame( 'https://www.boardgamegeek.com/boardgame/9000001/', BGG\get_bgg_link( 9000001, '' ) );
		$this->assertSame( 'https://www.boardgamegeek.com/boardgame/9000001/', BGG\get_bgg_link( 9000001, 'not-a-type' ) );
	}

	/**
	 * gc/v1/games reports the type. Records from 2.0.0 without one report boardgame.
	 */
	public function test_rest_reports_the_type() {
		$legacy    = GC_Unit_Fixtures::catalog( 'FX-C1' );
		$expansion = GC_Unit_Fixtures::catalog( 'FX-C4' );
		update_post_meta( $expansion, '_gc_bgg_type', 'boardgameexpansion' );
		$manual = GC_Unit::add_post( [ 'post_type' => 'gc_game', 'post_title' => 'Kitchen Table Dice' ] );

		$this->assertSame( 'boardgame', Api\format_game( get_post( $legacy ) )['bgg_type'] );
		$this->assertSame( 'boardgameexpansion', Api\format_game( get_post( $expansion ) )['bgg_type'] );
		$this->assertNull( Api\format_game( get_post( $manual ) )['bgg_type'] );
	}
}
