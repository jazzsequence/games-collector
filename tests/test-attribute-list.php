<?php
/**
 * Integration test for the attribute list on a game with no attributes.
 *
 * Needs the WordPress test library (phpunit.xml.dist).
 *
 * @package GC\GamesCollector
 */

/**
 * Attribute list test.
 *
 * @group attributes
 */
class GC_Test_Attribute_List extends WP_UnitTestCase {

	/**
	 * The shortcode renders a published game that has no gc_attribute term.
	 */
	public function test_shortcode_renders_a_game_without_attributes() {
		self::factory()->post->create(
			[
				'post_type'   => 'gc_game',
				'post_title'  => 'Harbor Lights',
				'post_status' => 'publish',
			]
		);

		$output = do_shortcode( '[games-collector]' );

		$this->assertStringContainsString( 'Harbor Lights', $output );
	}

	/**
	 * The helper returns an empty list for that game.
	 */
	public function test_helper_returns_empty_list() {
		$post_id = self::factory()->post->create(
			[
				'post_type'   => 'gc_game',
				'post_status' => 'publish',
			]
		);

		$this->assertSame( '', GC\GamesCollector\Attributes\get_the_attribute_list( $post_id ) );
	}
}
