<?php
/**
 * Integration tests for keeping password-protected games out of public output.
 *
 * Needs the WordPress test library (phpunit.xml.dist). Mirrors probe run
 * 47685541429, which found a protected game in gc/v1/games and the shortcode.
 *
 * @package GC\GamesCollector
 */

use GC\GamesCollector\Shortcode;

/**
 * Visibility tests.
 *
 * @group rest-api
 */
class GC_Test_Visibility extends WP_UnitTestCase {

	/**
	 * Public game ID.
	 *
	 * @var int
	 */
	private $public_id;

	/**
	 * Password-protected game ID.
	 *
	 * @var int
	 */
	private $protected_id;

	/**
	 * Create FX-C1 (public) and FX-C6 (password-protected).
	 */
	public function setUp(): void {
		parent::setUp();
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );

		$this->public_id = self::factory()->post->create(
			[
				'post_type'   => 'gc_game',
				'post_title'  => 'Harbor Lights',
				'post_status' => 'publish',
			]
		);
		update_post_meta( $this->public_id, '_gc_link', 'https://www.boardgamegeek.com/boardgame/9000001/' );

		$this->protected_id = self::factory()->post->create(
			[
				'post_type'     => 'gc_game',
				'post_title'    => 'Glasshouse Garden',
				'post_status'   => 'publish',
				'post_password' => 'fixture-pass',
			]
		);
		update_post_meta( $this->protected_id, '_gc_link', 'https://www.boardgamegeek.com/boardgame/9000010/' );
	}

	/**
	 * Anonymous gc/v1/games doesn't list the protected game, its link or its title.
	 */
	public function test_rest_list() {
		wp_set_current_user( 0 );
		$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/gc/v1/games' ) );
		$json     = wp_json_encode( $response->get_data() );

		$this->assertSame( [ $this->public_id ], wp_list_pluck( $response->get_data(), 'id' ) );
		$this->assertStringNotContainsString( 'Glasshouse Garden', $json );
		$this->assertStringNotContainsString( '9000010', $json );
	}

	/**
	 * The shortcode doesn't print the protected game, listed or named.
	 */
	public function test_shortcode() {
		$all   = do_shortcode( '[games-collector]' );
		$named = do_shortcode( sprintf( '[games-collector-list gc_game="%d,%d"]', $this->public_id, $this->protected_id ) );

		foreach ( [ $all, $named ] as $html ) {
			$this->assertStringContainsString( 'Harbor Lights', $html );
			$this->assertStringNotContainsString( 'Glasshouse Garden', $html );
			$this->assertStringNotContainsString( '9000010', $html );
		}
	}

	/**
	 * The block renders through the shortcode and leaves it out too.
	 */
	public function test_block() {
		$html = GC\GamesCollector\Gutenberg\render_add_all_games();

		$this->assertStringNotContainsString( 'Glasshouse Garden', $html );
	}
}
