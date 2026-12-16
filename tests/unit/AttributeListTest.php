<?php
/**
 * Unit tests for patch 7: the attribute list survives a game with no attributes.
 *
 * Probe run 47685541429: a published game with no gc_attribute term made the
 * shortcode page return 500 on PHP 8.5, from count() on false at
 * inc/attributes/namespace.php:232.
 *
 * @package GC\GamesCollector
 */

namespace GC\GamesCollector\Tests\Unit;

use GC\GamesCollector\Attributes;
use GC_Unit;
use GC_Unit_Fixtures;
use PHPUnit\Framework\TestCase;

require_once GC_UNIT_ROOT . '/inc/attributes/namespace.php';

/**
 * Attribute list tests.
 */
class AttributeListTest extends TestCase {

	/**
	 * Reset the store and the global post.
	 */
	protected function setUp(): void {
		GC_Unit::reset();
		unset( $GLOBALS['post'] );
	}

	/**
	 * A game with no attribute terms gets an empty list, not a TypeError.
	 */
	public function test_game_without_attributes_returns_an_empty_list() {
		$c1 = GC_Unit_Fixtures::catalog( 'FX-C1' );

		$this->assertSame( '<p></p>', Attributes\get_the_attribute_list( $c1, '<p>', ', ', '</p>' ) );
	}

	/**
	 * Attribute terms still render as spans with the separator between them.
	 */
	public function test_game_with_attributes_lists_them() {
		$c1                    = GC_Unit_Fixtures::catalog( 'FX-C1' );
		GC_Unit::$terms[ $c1 ] = [
			(object) [
				'slug' => 'co-op',
				'name' => 'Co-op',
			],
			(object) [
				'slug' => 'solo',
				'name' => 'Solo',
			],
		];

		$this->assertSame(
			'<span class="gc-attribute attribute-co-op">Co-op</span>, <span class="gc-attribute attribute-solo">Solo</span>',
			Attributes\get_the_attribute_list( $c1 )
		);
	}

	/**
	 * With no post ID and no global post, the function returns a WP_Error.
	 */
	public function test_missing_post_returns_a_wp_error() {
		$this->assertInstanceOf( \WP_Error::class, Attributes\get_the_attribute_list() );
	}
}
