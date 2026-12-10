<?php
/**
 * Unit tests for patch 6: load Extended CPTs from the root vendor folder.
 *
 * Each case loads plugin.php in a child PHP process, from a temporary copy
 * of the plugin with no vendor folder, against a fake ABSPATH whose root
 * vendor folder holds stub copies of Extended CPTs and CMB2. Probe run
 * 47685541429 saw this layout fatal at plugin.php:87 and the front end
 * return 500.
 *
 * @package GC\GamesCollector
 */

namespace GC\GamesCollector\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Loader tests.
 */
class LoaderTest extends TestCase {

	/**
	 * Temporary site root.
	 *
	 * @var string
	 */
	private $root;

	/**
	 * Build a site root with the plugin copied in, without its vendor folder.
	 */
	protected function setUp(): void {
		$this->root = sys_get_temp_dir() . '/gc-loader-' . bin2hex( random_bytes( 6 ) );
		$plugin     = $this->root . '/wp-content/plugins/games-collector';

		$this->copy_tree( GC_UNIT_ROOT . '/inc', $plugin . '/inc' );
		copy( GC_UNIT_ROOT . '/plugin.php', $plugin . '/plugin.php' );

		$this->write( $this->root . '/vendor/cmb2/cmb2/init.php', "<?php define( 'CMB2_LOADED', true );\n" );
	}

	/**
	 * Remove the temporary site root.
	 */
	protected function tearDown(): void {
		$files = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $this->root, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $files as $file ) {
			$file->isDir() ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() );
		}
		rmdir( $this->root );
	}

	/**
	 * Write a file, creating its folder.
	 *
	 * @param string $path    Path.
	 * @param string $content Content.
	 */
	private function write( $path, $content ) {
		if ( ! is_dir( dirname( $path ) ) ) {
			mkdir( dirname( $path ), 0777, true );
		}
		file_put_contents( $path, $content );
	}

	/**
	 * Copy a folder.
	 *
	 * @param string $from Source.
	 * @param string $to   Destination.
	 */
	private function copy_tree( $from, $to ) {
		$files = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $from, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::SELF_FIRST
		);
		foreach ( $files as $file ) {
			$target = $to . '/' . substr( $file->getPathname(), strlen( $from ) + 1 );
			if ( $file->isDir() ) {
				if ( ! is_dir( $target ) ) {
					mkdir( $target, 0777, true );
				}
			} else {
				$this->write( $target, file_get_contents( $file->getPathname() ) );
			}
		}
	}

	/**
	 * A stub Extended CPTs that records which copy loaded.
	 *
	 * @param string $path  Where to put it.
	 * @param string $label Which copy it is.
	 */
	private function extended_cpts( $path, $label ) {
		$this->write( $path, "<?php function register_extended_post_type() {} define( 'GC_UNIT_EXTCPTS', '$label' );\n" );
	}

	/**
	 * Load plugin.php in a child process with stubbed WordPress functions.
	 *
	 * @return array{0: int, 1: string} Exit code and output.
	 */
	private function load_plugin() {
		$prelude = $this->root . '/prelude.php';
		$this->write(
			$prelude,
			'<?php
define( "ABSPATH", ' . var_export( $this->root . '/', true ) . ' );
define( "WP_PLUGIN_DIR", ABSPATH . "wp-content/plugins" );
define( "WPMU_PLUGIN_DIR", ABSPATH . "wp-content/mu-plugins" );
function plugin_basename( $file ) { return "games-collector/plugin.php"; }
function register_activation_hook( $file, $callback ) {}
function add_action( ...$args ) {}
function add_filter( ...$args ) {}
function deactivate_plugins( $plugins ) { echo "deactivated\n"; }
require WP_PLUGIN_DIR . "/games-collector/plugin.php";
echo "extended-cpts:" . ( defined( "GC_UNIT_EXTCPTS" ) ? GC_UNIT_EXTCPTS : "none" ) . "\n";
'
		);

		$output = [];
		exec( escapeshellarg( PHP_BINARY ) . ' -d display_errors=1 ' . escapeshellarg( $prelude ) . ' 2>&1', $output, $code );

		return [ $code, implode( "\n", $output ) ];
	}

	/**
	 * Only the root vendor copy exists: it loads and nothing fatals.
	 */
	public function test_loads_the_root_vendor_copy_when_the_plugin_copy_is_missing() {
		$this->extended_cpts( $this->root . '/vendor/johnbillion/extended-cpts/extended-cpts.php', 'root' );

		list( $code, $output ) = $this->load_plugin();

		$this->assertSame( 0, $code, $output );
		$this->assertStringContainsString( 'extended-cpts:root', $output );
	}

	/**
	 * Both copies exist: the plugin's own copy still wins, as before.
	 */
	public function test_prefers_the_plugin_copy_when_both_exist() {
		$this->extended_cpts( $this->root . '/vendor/johnbillion/extended-cpts/extended-cpts.php', 'root' );
		$this->extended_cpts( $this->root . '/wp-content/plugins/games-collector/vendor/johnbillion/extended-cpts/extended-cpts.php', 'plugin' );

		list( $code, $output ) = $this->load_plugin();

		$this->assertSame( 0, $code, $output );
		$this->assertStringContainsString( 'extended-cpts:plugin', $output );
	}
}
