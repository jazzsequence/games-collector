<?php
/**
 * Unit tests for patch 1: look up games by provider ID and title.
 *
 * @package GC\GamesCollector
 */

namespace GC\GamesCollector\Tests\Unit;

use GC\GamesCollector\Api;
use GC_Unit;
use GC_Unit_Fixtures;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;

require_once GC_UNIT_ROOT . '/inc/api/namespace.php';

/**
 * Lookup tests for gc/v1/games.
 */
class LookupTest extends TestCase {

	/**
	 * Reset the store.
	 */
	protected function setUp(): void {
		GC_Unit::reset();
	}

	/**
	 * A list request with the route's defaults plus extra parameters.
	 *
	 * @param array $params Extra parameters.
	 * @return WP_REST_Request
	 */
	private function list_request( array $params = [] ) {
		return new WP_REST_Request(
			array_merge(
				[
					'per_page' => 100,
					'page'     => 1,
					'orderby'  => 'title',
					'order'    => 'ASC',
				],
				$params
			)
		);
	}

	/**
	 * IDs in a list response.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @return int[]
	 */
	private function ids( $response ) {
		return array_map(
			function ( $game ) {
				return $game['id'];
			},
			$response->get_data()
		);
	}

	/**
	 * The list route accepts bgg_id and search, and a single-record route exists.
	 */
	public function test_routes_register_lookup_parameters_and_single_route() {
		Api\register_routes();

		$this->assertArrayHasKey( 'bgg_id', GC_Unit::$routes['gc/v1/games']['args'] );
		$this->assertArrayHasKey( 'search', GC_Unit::$routes['gc/v1/games']['args'] );
		$this->assertArrayHasKey( 'gc/v1/games/(?P<id>\d+)', GC_Unit::$routes );
		$this->assertSame( '__return_true', GC_Unit::$routes['gc/v1/games/(?P<id>\d+)']['permission_callback'] );
	}

	/**
	 * FX-W1 and FX-W2 share a title. bgg_id=9000002 returns only FX-C3.
	 */
	public function test_list_filters_by_bgg_id() {
		GC_Unit_Fixtures::catalog( 'FX-C1' );
		$c3 = GC_Unit_Fixtures::catalog( 'FX-C3' );

		$response = Api\get_games( $this->list_request( [ 'bgg_id' => 9000002 ] ) );

		$this->assertSame( [ $c3 ], $this->ids( $response ) );
		$this->assertSame( 9000002, $response->get_data()[0]['bgg_id'] );
	}

	/**
	 * An unknown BGG ID returns an empty list, not every game.
	 */
	public function test_list_with_unknown_bgg_id_is_empty() {
		GC_Unit_Fixtures::catalog( 'FX-C1' );

		$response = Api\get_games( $this->list_request( [ 'bgg_id' => 9000999 ] ) );

		$this->assertSame( [], $response->get_data() );
	}

	/**
	 * search matches titles. Same-title records stay separate (rule 1).
	 */
	public function test_list_filters_by_title_and_keeps_same_title_records_apart() {
		$c1 = GC_Unit_Fixtures::catalog( 'FX-C1' );
		$c3 = GC_Unit_Fixtures::catalog( 'FX-C3' );
		GC_Unit::add_post( [ 'post_type' => 'gc_game', 'post_title' => 'Kitchen Table Dice' ] );

		$response = Api\get_games( $this->list_request( [ 'search' => 'Harbor Lights' ] ) );

		$this->assertEqualsCanonicalizing( [ $c1, $c3 ], $this->ids( $response ) );
		$bgg_ids = array_column( $response->get_data(), 'bgg_id' );
		sort( $bgg_ids );
		$this->assertSame( [ 9000001, 9000002 ], $bgg_ids );
	}

	/**
	 * GET gc/v1/games/<id> returns one published record.
	 */
	public function test_single_route_returns_a_published_game() {
		$c1 = GC_Unit_Fixtures::catalog( 'FX-C1' );

		$response = Api\get_game( new WP_REST_Request( [ 'id' => $c1 ] ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $c1, $response->get_data()['id'] );
		$this->assertSame( 9000001, $response->get_data()['bgg_id'] );
	}

	/**
	 * The single route answers 404 for drafts, private and protected records and other post types.
	 */
	public function test_single_route_hides_non_public_records() {
		$hidden = [
			GC_Unit_Fixtures::catalog( 'FX-C4' ),
			GC_Unit_Fixtures::catalog( 'FX-C5' ),
			GC_Unit_Fixtures::catalog( 'FX-C6' ),
			GC_Unit::add_post( [ 'post_type' => 'post', 'post_title' => 'Harbor Lights' ] ),
			9000999,
		];

		foreach ( $hidden as $id ) {
			$response = Api\get_game( new WP_REST_Request( [ 'id' => $id ] ) );

			$this->assertInstanceOf( \WP_Error::class, $response, "Record $id" );
			$this->assertSame( 'gc_game_not_found', $response->get_error_code() );
			$this->assertSame( 404, $response->get_error_data()['status'] );
		}
	}
}
