<?php
/**
 * Integration test for the Extended CPTs loader.
 *
 * Needs the WordPress test library (phpunit.xml.dist) and a site whose
 * Composer vendor folder (ABSPATH . 'vendor') holds Extended CPTs while the
 * plugin's own vendor folder doesn't. The test skips when the layout isn't
 * there, so run it in a job built for it.
 *
 * @package GC\GamesCollector
 */

/**
 * Loader test.
 *
 * @group loader
 */
class GC_Test_Loader extends WP_UnitTestCase {

	/**
	 * With only the root copy present, the plugin loads and registers gc_game.
	 */
	public function test_root_vendor_layout_registers_the_post_type() {
		$plugin_copy = dirname( __DIR__ ) . '/vendor/johnbillion/extended-cpts/extended-cpts.php';
		$root_copy   = ABSPATH . '/vendor/johnbillion/extended-cpts/extended-cpts.php';
		if ( file_exists( $plugin_copy ) || ! file_exists( $root_copy ) ) {
			$this->markTestSkipped( 'Needs Extended CPTs in the root vendor folder only.' );
		}

		$this->assertTrue( function_exists( 'register_extended_post_type' ) );
		$this->assertTrue( post_type_exists( 'gc_game' ) );
	}
}
