<?php
/**
 * Unit tests for patch 2: keep password-protected games out of public output.
 *
 * Probe run 47685541429 showed a password-protected published game's
 * title, BGG link and artwork in anonymous gc/v1/games and the shortcode.
 *
 * @package GC\GamesCollector
 */

namespace GC\GamesCollector\Tests\Unit;

use GC\GamesCollector\Api;
use GC\GamesCollector\Shortcode;
use GC_Unit;
use GC_Unit_Fixtures;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;

require_once GC_UNIT_ROOT . '/inc/api/namespace.php';
require_once GC_UNIT_ROOT . '/inc/shortcode/namespace.php';

/**
 * Visibility tests for the REST list, the shortcode and the block.
 */
class VisibilityTest extends TestCase {

	/**
	 * FX-C1 public, FX-C4 draft, FX-C5 private, FX-C6 protected.
	 *
	 * @var array<string, int>
	 */
	private $ids = [];

	/**
	 * Load the catalog fixtures.
	 */
	protected function setUp(): void {
		GC_Unit::reset();
		foreach ( [ 'FX-C1', 'FX-C4', 'FX-C5', 'FX-C6' ] as $fixture ) {
			$this->ids[ $fixture ] = GC_Unit_Fixtures::catalog( $fixture );
		}
	}

	/**
	 * Post IDs from a list of posts.
	 *
	 * @param array $posts Posts.
	 * @return int[]
	 */
	private function post_ids( array $posts ) {
		return array_map(
			function ( $post ) {
				return $post->ID;
			},
			$posts
		);
	}

	/**
	 * Anonymous gc/v1/games lists only FX-C1: no protected title, link or ID.
	 */
	public function test_rest_list_leaves_out_password_protected_games() {
		$response = Api\get_games(
			new WP_REST_Request(
				[
					'per_page' => 100,
					'page'     => 1,
					'orderby'  => 'title',
					'order'    => 'ASC',
				]
			)
		);

		$this->assertSame( [ $this->ids['FX-C1'] ], array_column( $response->get_data(), 'id' ) );
		$this->assertStringNotContainsString( 'Glasshouse Garden', wp_json_encode_for_test( $response->get_data() ) );
		$this->assertStringNotContainsString( '/9000010/', wp_json_encode_for_test( $response->get_data() ) );
		$this->assertSame( 1, $response->headers['X-WP-Total'] );
	}

	/**
	 * [games-collector] with no IDs lists only FX-C1.
	 */
	public function test_shortcode_list_leaves_out_password_protected_games() {
		$this->assertSame( [ $this->ids['FX-C1'] ], $this->post_ids( Shortcode\get_games( [] ) ) );
	}

	/**
	 * [games-collector-list gc_game="C1,C6"] drops the protected game even when named.
	 */
	public function test_shortcode_with_ids_leaves_out_password_protected_games() {
		$posts = Shortcode\get_games( [ $this->ids['FX-C1'], $this->ids['FX-C6'] ] );

		$this->assertSame( [ $this->ids['FX-C1'] ], $this->post_ids( $posts ) );
	}

	/**
	 * Every public query asks for password-free posts, so the block (which renders through the shortcode) does too.
	 */
	public function test_every_public_query_excludes_passwords() {
		GC_Unit::$queries = [];
		Api\get_games( new WP_REST_Request( [
			'per_page' => 10,
			'page' => 1,
			'orderby' => 'title',
			'order' => 'ASC',
		] ) );
		Shortcode\get_games( [] );
		Shortcode\get_games( [ $this->ids['FX-C1'] ] );

		$this->assertCount( 3, GC_Unit::$queries );
		foreach ( GC_Unit::$queries as $args ) {
			$this->assertArrayHasKey( 'has_password', $args );
			$this->assertFalse( $args['has_password'] );
		}
	}
}

/**
 * JSON-encode for a substring check.
 *
 * @param mixed $data Data.
 * @return string
 */
function wp_json_encode_for_test( $data ) {
	return (string) json_encode( $data, JSON_UNESCAPED_SLASHES );
}
