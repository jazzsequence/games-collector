<?php
/**
 * Integration tests for typed BGG IDs.
 *
 * Needs the WordPress test library (phpunit.xml.dist). BGG responses are
 * stubbed through pre_http_request.
 *
 * @package GC\GamesCollector
 */

use GC\GamesCollector\BGG;

/**
 * Typed provider ID tests.
 *
 * @group bgg
 */
class GC_Test_Provider_Ids extends WP_UnitTestCase {

	/**
	 * Stub BGG with FX-W3, an expansion.
	 */
	public function setUp(): void {
		parent::setUp();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				if ( false !== strpos( $url, 'xmlapi2/thing?id=9000003' ) ) {
					return [
						'headers'  => [],
						'body'     => '<items><item type="boardgameexpansion" id="9000003"><image></image><name type="primary" value="Harbor Lights: Storm Season"/><minplayers value="2"/><maxplayers value="4"/><minplaytime value="45"/><maxplaytime value="60"/><minage value="10"/></item></items>',
						'response' => [ 'code' => 200, 'message' => 'OK' ],
						'cookies'  => [],
						'filename' => null,
					];
				}
				return new WP_Error( 'gc_test_offline', 'Unstubbed request: ' . $url );
			},
			10,
			3
		);
	}

	/**
	 * The expansion's type comes back from get_bgg_game() and drives the link.
	 */
	public function test_expansion_type_and_link() {
		$game = BGG\get_bgg_game( 9000003 );

		$this->assertSame( 'boardgameexpansion', $game['type'] );
		$this->assertSame( 'https://www.boardgamegeek.com/boardgameexpansion/9000003/', BGG\get_bgg_link( 9000003, $game['type'] ) );
	}

	/**
	 * gc/v1/games includes bgg_type.
	 */
	public function test_rest_includes_bgg_type() {
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );
		$post_id = self::factory()->post->create( [ 'post_type' => 'gc_game', 'post_title' => 'Harbor Lights: Storm Season', 'post_status' => 'publish' ] );
		update_post_meta( $post_id, '_gc_bgg_id', 9000003 );
		update_post_meta( $post_id, '_gc_bgg_type', 'boardgameexpansion' );

		$data = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/gc/v1/games' ) )->get_data();

		$this->assertSame( 'boardgameexpansion', $data[0]['bgg_type'] );
	}
}
