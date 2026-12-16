<?php
/**
 * Integration tests for the BGG importer's duplicate check.
 *
 * Needs the WordPress test library (phpunit.xml.dist). BGG responses are
 * stubbed through pre_http_request; nothing reaches boardgamegeek.com.
 *
 * @package GC\GamesCollector
 */

use GC\GamesCollector\BGG;

/**
 * Duplicate-check tests.
 *
 * @group bgg
 */
class GC_Test_Duplicates extends WP_UnitTestCase {

	/**
	 * Stub BGG, log in an editor.
	 */
	public function setUp(): void {
		parent::setUp();
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		add_filter( 'pre_http_request', [ $this, 'stub_bgg' ], 10, 3 );
	}

	/**
	 * Remove the stub.
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', [ $this, 'stub_bgg' ], 10 );
		parent::tearDown();
	}

	/**
	 * Answer xmlapi2/thing for the synthetic fixtures; refuse anything else.
	 *
	 * @param false|array $pre  Short-circuit value.
	 * @param array       $args Request args.
	 * @param string      $url  URL.
	 * @return array|WP_Error
	 */
	public function stub_bgg( $pre, $args, $url ) {
		$titles = [
			9000001 => [ 'boardgame', 'Harbor Lights' ],
			9000002 => [ 'boardgame', 'Harbor Lights' ],
			9000003 => [ 'boardgameexpansion', 'Harbor Lights: Storm Season' ],
		];
		if ( preg_match( '#/xmlapi2/thing\?id=(\d+)$#', $url, $m ) && isset( $titles[ (int) $m[1] ] ) ) {
			list( $type, $title ) = $titles[ (int) $m[1] ];
			$body = sprintf(
				'<items><item type="%1$s" id="%2$d"><image></image><name type="primary" value="%3$s"/><minplayers value="2"/><maxplayers value="4"/><minplaytime value="45"/><maxplaytime value="60"/><minage value="10"/></item></items>',
				$type,
				$m[1],
				esc_attr( $title )
			);
			return [
				'headers'  => [],
				'body'     => $body,
				'response' => [
					'code' => 200,
					'message' => 'OK',
				],
				'cookies'  => [],
				'filename' => null,
			];
		}
		return new WP_Error( 'gc_test_offline', 'Unstubbed request: ' . $url );
	}

	/**
	 * Run the importer and report whether it stopped with wp_die().
	 *
	 * A successful import ends in wp_safe_redirect() and exit, so the redirect
	 * is intercepted too; otherwise the import path would end the test run.
	 *
	 * @param int $bgg_id BGG ID.
	 * @return bool True if the import was refused with wp_die().
	 */
	private function import( $bgg_id ) {
		$_POST = [
			'nonce_CMB2phpbgg-search-2' => wp_create_nonce( 'nonce_CMB2phpbgg-search-2' ),
			'bgg_search_results'        => $bgg_id,
		];
		add_filter( 'wp_die_handler', [ $this, 'die_handler' ] );
		add_filter( 'wp_redirect', [ $this, 'throw_redirect' ] );
		try {
			BGG\insert_game();
		} catch ( WPDieException $e ) {
			return true;
		} catch ( RuntimeException $e ) {
			return false;
		} finally {
			remove_filter( 'wp_die_handler', [ $this, 'die_handler' ] );
			remove_filter( 'wp_redirect', [ $this, 'throw_redirect' ] );
		}
		return false;
	}

	/**
	 * Throw instead of redirecting, so the importer's exit is never reached.
	 *
	 * @throws RuntimeException Always.
	 */
	public function throw_redirect() { // phpcs:ignore WordPressVIPMinimum.Hooks.AlwaysReturnInFilter.MissingReturnStatement -- Never returns; the throw is the point.
		throw new RuntimeException( 'redirect' );
	}

	/**
	 * Throw instead of dying.
	 *
	 * @return callable
	 */
	public function die_handler() {
		return [ $this, 'throw_die' ];
	}

	/**
	 * Throw WPDieException.
	 *
	 * @param string $message Message.
	 * @throws WPDieException Always.
	 */
	public function throw_die( $message ) {
		throw new WPDieException( esc_html( is_string( $message ) ? $message : 'wp_die' ) );
	}

	/**
	 * Count gc_game posts with a BGG ID, in any status.
	 *
	 * @param int $bgg_id BGG ID.
	 * @return int
	 */
	private function count_with_id( $bgg_id ) {
		return count(
			get_posts(
				[
					'post_type'   => 'gc_game',
					'post_status' => 'any',
					'meta_key'    => '_gc_bgg_id',
					'meta_value'  => $bgg_id,
					'fields'      => 'ids',
				]
			)
		);
	}

	/**
	 * A draft with the same BGG ID blocks the import (FX-C4).
	 */
	public function test_draft_with_same_id_blocks() {
		$draft = self::factory()->post->create( [
			'post_type' => 'gc_game',
			'post_title' => 'Harbor Lights: Storm Season',
			'post_status' => 'draft',
		] );
		update_post_meta( $draft, '_gc_bgg_id', 9000003 );

		$this->assertTrue( $this->import( 9000003 ) );
		$this->assertSame( 1, $this->count_with_id( 9000003 ) );
	}

	/**
	 * A published game with the same title and a different BGG ID doesn't block (FX-W1, FX-W2).
	 */
	public function test_same_title_different_id_imports() {
		$first = self::factory()->post->create( [
			'post_type' => 'gc_game',
			'post_title' => 'Harbor Lights',
			'post_status' => 'publish',
		] );
		update_post_meta( $first, '_gc_bgg_id', 9000001 );

		$this->import( 9000002 );

		$this->assertSame( 1, $this->count_with_id( 9000002 ) );
	}
}
