<?php
/**
 * Integration tests for looking up games by BGG ID and title.
 *
 * Needs the WordPress test library (phpunit.xml.dist).
 *
 * @package GC\GamesCollector
 */

/**
 * Lookup tests for gc/v1/games.
 *
 * @group rest-api
 */
class GC_Test_Lookup extends WP_UnitTestCase {

	/**
	 * The REST server.
	 *
	 * @var WP_REST_Server
	 */
	protected $server;

	/**
	 * Start the REST server.
	 */
	public function setUp(): void {
		parent::setUp();
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init' );
	}

	/**
	 * Create a game with a BGG ID.
	 *
	 * @param string $title  Title.
	 * @param int    $bgg_id BGG ID.
	 * @param array  $args   Extra post fields.
	 * @return int Post ID.
	 */
	private function game( $title, $bgg_id, array $args = [] ) {
		$post_id = self::factory()->post->create(
			array_merge(
				[
					'post_type'   => 'gc_game',
					'post_title'  => $title,
					'post_status' => 'publish',
				],
				$args
			)
		);
		update_post_meta( $post_id, '_gc_bgg_id', $bgg_id );

		return $post_id;
	}

	/**
	 * Filter by BGG ID: FX-W1 and FX-W2 share a title.
	 */
	public function test_filter_by_bgg_id() {
		$this->game( 'Harbor Lights', 9000001 );
		$second = $this->game( 'Harbor Lights', 9000002 );

		$request = new WP_REST_Request( 'GET', '/gc/v1/games' );
		$request->set_param( 'bgg_id', 9000002 );
		$data = $this->server->dispatch( $request )->get_data();

		$this->assertSame( [ $second ], wp_list_pluck( $data, 'id' ) );
	}

	/**
	 * Filter by title: both same-title games come back, separately.
	 */
	public function test_filter_by_title() {
		$first  = $this->game( 'Harbor Lights', 9000001 );
		$second = $this->game( 'Harbor Lights', 9000002 );
		$this->game( 'Kitchen Table Dice', 9000006 );

		$request = new WP_REST_Request( 'GET', '/gc/v1/games' );
		$request->set_param( 'search', 'Harbor Lights' );
		$data = $this->server->dispatch( $request )->get_data();

		$this->assertEqualsCanonicalizing( [ $first, $second ], wp_list_pluck( $data, 'id' ) );
	}

	/**
	 * The single-record route returns a published game and 404s for a draft.
	 */
	public function test_single_route() {
		$published = $this->game( 'Harbor Lights', 9000001 );
		$draft     = $this->game( 'Harbor Lights: Storm Season', 9000003, [ 'post_status' => 'draft' ] );

		$response = $this->server->dispatch( new WP_REST_Request( 'GET', '/gc/v1/games/' . $published ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 9000001, $response->get_data()['bgg_id'] );

		$response = $this->server->dispatch( new WP_REST_Request( 'GET', '/gc/v1/games/' . $draft ) );
		$this->assertSame( 404, $response->get_status() );
	}
}
