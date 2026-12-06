<?php
/**
 * Unit tests for patch 3: the BGG importer's duplicate check uses IDs and sees drafts.
 *
 * @package GC\GamesCollector
 */

namespace GC\GamesCollector\Tests\Unit;

use GC\GamesCollector\BGG;
use GC_Unit;
use GC_Unit_Die;
use GC_Unit_Fixtures;
use PHPUnit\Framework\TestCase;

require_once GC_UNIT_ROOT . '/inc/bgg/namespace.php';

/**
 * Duplicate-check tests for BGG\insert_game().
 */
class DuplicateTest extends TestCase {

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
	 * Run the importer for one BGG ID.
	 *
	 * @param int $bgg_id BGG ID.
	 * @return bool True when the importer stopped with wp_die().
	 */
	private function import( $bgg_id ) {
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
	 * FX-C4 is a draft holding 9000003. Importing 9000003 again is refused.
	 */
	public function test_refuses_a_bgg_id_held_by_a_draft() {
		GC_Unit_Fixtures::catalog( 'FX-C4' );

		$this->assertTrue( $this->import( 9000003 ) );
		$this->assertSame( [], GC_Unit::$inserts );
	}

	/**
	 * FX-C5 is private. Its BGG ID still counts.
	 */
	public function test_refuses_a_bgg_id_held_by_a_private_game() {
		GC_Unit_Fixtures::catalog( 'FX-C5' );

		$this->assertTrue( $this->import( 9000005 ) );
		$this->assertSame( [], GC_Unit::$inserts );
	}

	/**
	 * FX-C1 is published with 9000001. Importing it again is refused, as before.
	 */
	public function test_refuses_a_bgg_id_held_by_a_published_game() {
		GC_Unit_Fixtures::catalog( 'FX-C1' );

		$this->assertTrue( $this->import( 9000001 ) );
		$this->assertSame( [], GC_Unit::$inserts );
	}

	/**
	 * FX-W2 has FX-W1's title and a different ID: a different game, imported as its own draft.
	 */
	public function test_imports_a_same_title_game_with_a_different_bgg_id() {
		GC_Unit_Fixtures::catalog( 'FX-C1' );

		$this->assertFalse( $this->import( 9000002 ) );
		$this->assertCount( 1, GC_Unit::$inserts );
		$this->assertSame( 'Harbor Lights', GC_Unit::$inserts[0]['post_title'] );
		$this->assertSame( 'draft', GC_Unit::$inserts[0]['post_status'] );

		$new_id = max( array_keys( GC_Unit::$posts ) );
		$this->assertSame( 9000002, get_post_meta( $new_id, '_gc_bgg_id', true ) );
	}

	/**
	 * A hand-added draft with the same title and no BGG ID can't be told apart, so it blocks.
	 */
	public function test_refuses_a_same_title_draft_without_a_bgg_id() {
		GC_Unit::add_post(
			[
				'post_type'   => 'gc_game',
				'post_title'  => 'Harbor Lights',
				'post_status' => 'draft',
			]
		);

		$this->assertTrue( $this->import( 9000001 ) );
		$this->assertSame( [], GC_Unit::$inserts );
	}
}
