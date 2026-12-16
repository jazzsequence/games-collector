<?php
/**
 * Bootstrap for the unit suite.
 *
 * Runs without WordPress. Every WordPress function and class the code under
 * test calls is stubbed here, backed by a small in-memory post store, so the
 * suite runs through plain PHPUnit with no database and no network.
 *
 * Run: vendor/bin/phpunit -c phpunit-unit.xml.dist
 *
 * @package GC\GamesCollector
 */

// phpcs:disable

define( 'GC_UNIT_ROOT', dirname( __DIR__, 2 ) );

if ( ! defined( 'GC_VERSION' ) ) {
	define( 'GC_VERSION', '2.0.0' );
}
if ( ! defined( 'YEAR_IN_SECONDS' ) ) {
	define( 'YEAR_IN_SECONDS', 31536000 );
}

/**
 * Thrown by the wp_die() stub so a test can assert that a request stopped.
 */
class GC_Unit_Die extends RuntimeException {}

/**
 * In-memory state behind the WordPress stubs.
 */
final class GC_Unit {
	/** @var array<int, array<string, mixed>> Posts by ID. */
	public static $posts = [];
	/** @var array<int, array<string, array>> Post meta: ID => key => values. */
	public static $meta = [];
	/** @var array<int, mixed> Term lists by post ID, as get_the_terms() returns them. */
	public static $terms = [];
	/** @var int Next post ID. Synthetic, well above the fixture IDs. */
	public static $next_id = 9100001;
	/** @var array<string, bool> Capabilities the current user holds. */
	public static $caps = [];
	/** @var array<int, array> Actions fired: [ name, args ]. */
	public static $actions = [];
	/** @var array<string, array<int, callable>> Filters added. */
	public static $filters = [];
	/** @var array<int, array> Every get_posts() and WP_Query argument list. */
	public static $queries = [];
	/** @var array<string, array> Routes registered: route => args. */
	public static $routes = [];
	/** @var array<int, array> wp_insert_post() calls. */
	public static $inserts = [];
	/** @var callable|null Handler for wp_remote_get(). Null fails the test: no network. */
	public static $remote = null;

	/**
	 * Clear all state.
	 */
	public static function reset() {
		self::$posts   = [];
		self::$meta    = [];
		self::$terms   = [];
		self::$next_id = 9100001;
		self::$caps    = [];
		self::$actions = [];
		self::$filters = [];
		self::$queries = [];
		self::$routes  = [];
		self::$inserts = [];
		self::$remote  = null;
		$_POST         = [];
	}

	/**
	 * Add a post to the store.
	 *
	 * @param array $fields Post fields.
	 * @param array $meta   Meta key => single value.
	 * @return int Post ID.
	 */
	public static function add_post( array $fields, array $meta = [] ) {
		$id = isset( $fields['ID'] ) ? (int) $fields['ID'] : self::$next_id++;

		self::$posts[ $id ] = array_merge(
			[
				'ID'            => $id,
				'post_type'     => 'post',
				'post_title'    => '',
				'post_status'   => 'publish',
				'post_password' => '',
				'post_name'     => '',
				'post_author'   => 0,
				'post_date_gmt' => '2026-12-06 00:00:00',
			],
			$fields,
			[ 'ID' => $id ]
		);

		foreach ( $meta as $key => $value ) {
			self::$meta[ $id ][ $key ] = [ $value ];
		}

		return $id;
	}

	/**
	 * Count fired actions by name.
	 *
	 * @param string $name Action name.
	 * @return array<int, array> Argument lists.
	 */
	public static function fired( $name ) {
		$out = [];
		foreach ( self::$actions as $action ) {
			if ( $action[0] === $name ) {
				$out[] = $action[1];
			}
		}
		return $out;
	}

	/**
	 * Run a query the way get_posts() and WP_Query would for the arguments these tests use.
	 *
	 * Honors post_type, post_status (default publish; 'any' skips trash and
	 * auto-draft), title, s, has_password, post__in, meta_key/meta_value,
	 * meta_query (= only), orderby title or ID, order, posts_per_page or
	 * numberposts, and fields => ids.
	 *
	 * @param array $args Query arguments.
	 * @return array Posts, or IDs.
	 */
	public static function query( array $args ) {
		self::$queries[] = $args;

		$types  = (array) ( $args['post_type'] ?? 'post' );
		$status = $args['post_status'] ?? 'publish';
		if ( 'any' === $status ) {
			$status = [ 'publish', 'pending', 'draft', 'future', 'private' ];
		}
		$status = (array) $status;

		$meta_clauses = [];
		if ( isset( $args['meta_key'] ) ) {
			$meta_clauses[] = [ 'key' => $args['meta_key'], 'value' => $args['meta_value'] ?? null ];
		}
		foreach ( (array) ( $args['meta_query'] ?? [] ) as $key => $clause ) {
			if ( 'relation' !== $key && is_array( $clause ) ) {
				$meta_clauses[] = $clause;
			}
		}

		$found = [];
		foreach ( self::$posts as $post ) {
			if ( ! in_array( $post['post_type'], $types, true ) && ! in_array( 'any', $types, true ) ) {
				continue;
			}
			if ( ! in_array( $post['post_status'], $status, true ) ) {
				continue;
			}
			if ( isset( $args['title'] ) && $post['post_title'] !== $args['title'] ) {
				continue;
			}
			if ( isset( $args['s'] ) && '' !== $args['s'] && false === stripos( $post['post_title'], $args['s'] ) ) {
				continue;
			}
			if ( array_key_exists( 'has_password', $args ) && null !== $args['has_password'] ) {
				if ( (bool) $args['has_password'] !== ( '' !== $post['post_password'] ) ) {
					continue;
				}
			}
			if ( ! empty( $args['post__in'] ) && ! in_array( $post['ID'], array_map( 'intval', $args['post__in'] ), true ) ) {
				continue;
			}
			foreach ( $meta_clauses as $clause ) {
				$values = self::$meta[ $post['ID'] ][ $clause['key'] ] ?? [];
				if ( isset( $clause['value'] ) ) {
					if ( ! in_array( (string) $clause['value'], array_map( 'strval', $values ), true ) ) {
						continue 2;
					}
				} elseif ( empty( $values ) ) {
					continue 2;
				}
			}
			$found[] = $post;
		}

		$orderby = $args['orderby'] ?? 'date';
		$order   = strtoupper( $args['order'] ?? 'DESC' );
		usort(
			$found,
			function ( $a, $b ) use ( $orderby ) {
				if ( 'title' === $orderby ) {
					return strcmp( $a['post_title'], $b['post_title'] );
				}
				return $a['ID'] <=> $b['ID'];
			}
		);
		if ( 'DESC' === $order ) {
			$found = array_reverse( $found );
		}

		$limit = $args['posts_per_page'] ?? ( $args['numberposts'] ?? 5 );
		$limit = (int) $limit;
		if ( $limit > 0 ) {
			$page  = max( 1, (int) ( $args['paged'] ?? 1 ) );
			$found = array_slice( $found, ( $page - 1 ) * $limit, $limit );
		}

		if ( isset( $args['fields'] ) && 'ids' === $args['fields'] ) {
			return array_map(
				function ( $post ) {
					return $post['ID'];
				},
				$found
			);
		}

		return array_map(
			function ( $post ) {
				return new WP_Post( $post );
			},
			$found
		);
	}

	/**
	 * Build a stubbed BGG xmlapi2 "thing" response body for a fixture.
	 *
	 * @param array $game Fixture fields: id, type, title, min, max, age, min_time, max_time.
	 * @return string XML.
	 */
	public static function thing_xml( array $game ) {
		return sprintf(
			'<?xml version="1.0" encoding="utf-8"?><items><item type="%1$s" id="%2$d"><image>https://example.test/%2$d.jpg</image><name type="primary" sortindex="1" value="%3$s"/><minplayers value="%4$d"/><maxplayers value="%5$d"/><minplaytime value="%6$d"/><maxplaytime value="%7$d"/><minage value="%8$d"/><link type="boardgamecategory" id="1" value="Nautical"/></item></items>',
			$game['type'],
			$game['id'],
			htmlspecialchars( $game['title'], ENT_QUOTES ),
			$game['min'],
			$game['max'],
			$game['min_time'],
			$game['max_time'],
			$game['age']
		);
	}

	/**
	 * Serve stubbed BGG responses for the given fixtures. Any other URL fails the test.
	 *
	 * @param array $games Fixture games keyed by ID.
	 */
	public static function serve_bgg( array $games ) {
		self::$remote = function ( $url ) use ( $games ) {
			if ( preg_match( '#/xmlapi2/thing\?id=(\d+)$#', $url, $m ) && isset( $games[ (int) $m[1] ] ) ) {
				return [
					'response' => [ 'code' => 200 ],
					'body'     => self::thing_xml( $games[ (int) $m[1] ] ),
				];
			}
			throw new RuntimeException( 'Unstubbed request: ' . $url );
		};
	}
}

/**
 * Synthetic fixtures from CONTRACT.md §9 (IDs from 9000001, never sent to a provider).
 */
final class GC_Unit_Fixtures {
	/**
	 * Works as a stubbed BGG response would describe them.
	 *
	 * @return array<int, array>
	 */
	public static function works() {
		return [
			9000001 => [ 'id' => 9000001, 'type' => 'boardgame', 'title' => 'Harbor Lights', 'min' => 2, 'max' => 4, 'age' => 10, 'min_time' => 45, 'max_time' => 60 ],
			9000002 => [ 'id' => 9000002, 'type' => 'boardgame', 'title' => 'Harbor Lights', 'min' => 1, 'max' => 5, 'age' => 12, 'min_time' => 90, 'max_time' => 90 ],
			9000003 => [ 'id' => 9000003, 'type' => 'boardgameexpansion', 'title' => 'Harbor Lights: Storm Season', 'min' => 2, 'max' => 4, 'age' => 10, 'min_time' => 45, 'max_time' => 60 ],
			9000005 => [ 'id' => 9000005, 'type' => 'rpgitem', 'title' => 'Lantern Wardens Core Rulebook', 'min' => 1, 'max' => 6, 'age' => 14, 'min_time' => 180, 'max_time' => 180 ],
			9000010 => [ 'id' => 9000010, 'type' => 'boardgame', 'title' => 'Glasshouse Garden', 'min' => 2, 'max' => 4, 'age' => 8, 'min_time' => 30, 'max_time' => 30 ],
		];
	}

	/**
	 * Add a catalog record (FX-C*) to the store.
	 *
	 * @param string $fixture FX-C1, FX-C3, FX-C4, FX-C5 or FX-C6.
	 * @return int Post ID.
	 */
	public static function catalog( $fixture ) {
		$records = [
			'FX-C1' => [ 9000001, 'publish', '' ],
			'FX-C3' => [ 9000002, 'publish', '' ],
			'FX-C4' => [ 9000003, 'draft', '' ],
			'FX-C5' => [ 9000005, 'private', '' ],
			'FX-C6' => [ 9000010, 'publish', 'fixture-pass' ],
		];
		list( $work_id, $status, $password ) = $records[ $fixture ];
		$work = self::works()[ $work_id ];

		return GC_Unit::add_post(
			[
				'post_type'     => 'gc_game',
				'post_title'    => $work['title'],
				'post_status'   => $status,
				'post_password' => $password,
			],
			[
				'_gc_min_players' => $work['min'],
				'_gc_max_players' => $work['max'],
				'_gc_age'         => $work['age'],
				'_gc_link'        => sprintf( 'https://www.boardgamegeek.com/boardgame/%d/', $work_id ),
				'_gc_bgg_id'      => $work_id,
				'_gc_time'        => $work['min_time'] === $work['max_time'] ? (string) $work['min_time'] : $work['min_time'] . '-' . $work['max_time'],
			]
		);
	}
}

// WordPress classes.

class WP_Error {
	public $code;
	public $message;
	public $data;

	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}

	public function get_error_data() {
		return $this->data;
	}
}

class WP_Post {
	public $ID;
	public $post_type;
	public $post_title;
	public $post_status;
	public $post_password;
	public $post_name;
	public $post_author;
	public $post_date_gmt;

	public function __construct( array $fields ) {
		foreach ( $fields as $key => $value ) {
			$this->$key = $value;
		}
	}
}

class WP_Query {
	public $posts         = [];
	public $found_posts   = 0;
	public $max_num_pages = 0;
	public $query_vars    = [];

	public function __construct( $args = [] ) {
		$this->query_vars    = $args;
		$this->posts         = GC_Unit::query( $args );
		$this->found_posts   = count( $this->posts );
		$this->max_num_pages = $this->found_posts ? 1 : 0;
	}
}

class WP_REST_Server {
	const READABLE = 'GET';
}

class WP_REST_Request implements ArrayAccess {
	private $params;

	public function __construct( array $params = [] ) {
		$this->params = $params;
	}

	public function get_param( $key ) {
		return $this->params[ $key ] ?? null;
	}

	public function set_param( $key, $value ) {
		$this->params[ $key ] = $value;
	}

	#[\ReturnTypeWillChange]
	public function offsetExists( $key ) {
		return isset( $this->params[ $key ] );
	}

	#[\ReturnTypeWillChange]
	public function offsetGet( $key ) {
		return $this->params[ $key ] ?? null;
	}

	#[\ReturnTypeWillChange]
	public function offsetSet( $key, $value ) {
		$this->params[ $key ] = $value;
	}

	#[\ReturnTypeWillChange]
	public function offsetUnset( $key ) {
		unset( $this->params[ $key ] );
	}
}

class WP_REST_Response {
	public $data;
	public $status;
	public $headers = [];

	public function __construct( $data = null, $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}

	public function header( $key, $value ) {
		$this->headers[ $key ] = $value;
	}

	public function get_data() {
		return $this->data;
	}

	public function get_status() {
		return $this->status;
	}
}

// WordPress functions.

function __( $text, $domain = 'default' ) {
	return $text;
}
function esc_html__( $text, $domain = 'default' ) {
	return $text;
}
function _n( $single, $plural, $number, $domain = 'default' ) {
	return 1 === (int) $number ? $single : $plural;
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}
function esc_url( $url ) {
	return (string) $url;
}
function esc_url_raw( $url ) {
	return (string) $url;
}
function absint( $value ) {
	return abs( (int) $value );
}
function sanitize_text_field( $text ) {
	return trim( strip_tags( (string) $text ) );
}
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
function wp_unslash( $value ) {
	return $value;
}
function wp_slash( $value ) {
	return $value;
}
function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}
function wp_kses_allowed_html( $context = '' ) {
	return [];
}
function wp_kses( $text, $allowed ) {
	return (string) $text;
}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	GC_Unit::$filters[ $hook ][] = $callback;
	return true;
}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	return add_filter( $hook, $callback, $priority, $args );
}
function apply_filters( $hook, $value, ...$args ) {
	foreach ( GC_Unit::$filters[ $hook ] ?? [] as $callback ) {
		$value = call_user_func( $callback, $value, ...$args );
	}
	return $value;
}
function do_action( $hook, ...$args ) {
	GC_Unit::$actions[] = [ $hook, $args ];
}
function __return_true() {
	return true;
}
function __return_false() {
	return false;
}
function __return_null() {
	return null;
}
function current_user_can( $cap, ...$args ) {
	return ! empty( GC_Unit::$caps[ $cap ] );
}
function get_current_user_id() {
	return empty( GC_Unit::$caps ) ? 0 : 1;
}
function get_post_type_object( $type ) {
	if ( 'gc_game' !== $type ) {
		return null;
	}
	return (object) [
		'name' => 'gc_game',
		'cap'  => (object) [
			'create_posts'  => 'edit_posts',
			'edit_posts'    => 'edit_posts',
			'publish_posts' => 'publish_posts',
		],
	];
}
function get_post_stati( $args = [], $output = 'names' ) {
	$names = [ 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit' ];
	return array_combine( $names, $names );
}
function get_posts( $args = [] ) {
	if ( isset( $args['numberposts'] ) && ! isset( $args['posts_per_page'] ) ) {
		$args['posts_per_page'] = $args['numberposts'];
	}
	return GC_Unit::query( $args );
}
function get_post( $post_id ) {
	$post_id = is_object( $post_id ) ? $post_id->ID : (int) $post_id;
	return isset( GC_Unit::$posts[ $post_id ] ) ? new WP_Post( GC_Unit::$posts[ $post_id ] ) : null;
}
function get_post_type( $post_id ) {
	$post = get_post( $post_id );
	return $post ? $post->post_type : false;
}
function get_post_status( $post_id ) {
	$post = get_post( $post_id );
	return $post ? $post->post_status : false;
}
function get_the_title( $post ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return '';
	}
	// Core prefixes a password-protected title.
	return '' !== $post->post_password ? 'Protected: ' . $post->post_title : $post->post_title;
}
function wp_insert_post( $args, $wp_error = false ) {
	GC_Unit::$inserts[] = $args;
	return GC_Unit::add_post(
		[
			'post_type'   => $args['post_type'] ?? 'post',
			'post_title'  => $args['post_title'] ?? '',
			'post_status' => $args['post_status'] ?? 'draft',
			'post_author' => $args['post_author'] ?? 0,
		]
	);
}
function wp_update_post( $args, $wp_error = false ) {
	$id = (int) $args['ID'];
	if ( ! isset( GC_Unit::$posts[ $id ] ) ) {
		return $wp_error ? new WP_Error( 'invalid_post', 'Invalid post ID.' ) : 0;
	}
	foreach ( [ 'post_title', 'post_status' ] as $field ) {
		if ( isset( $args[ $field ] ) ) {
			GC_Unit::$posts[ $id ][ $field ] = $args[ $field ];
		}
	}
	return $id;
}
function get_post_meta( $post_id, $key = '', $single = false ) {
	$values = GC_Unit::$meta[ (int) $post_id ][ $key ] ?? [];
	if ( $single ) {
		return $values ? $values[0] : '';
	}
	return $values;
}
function add_post_meta( $post_id, $key, $value, $unique = false ) {
	if ( $unique && ! empty( GC_Unit::$meta[ (int) $post_id ][ $key ] ) ) {
		return false;
	}
	GC_Unit::$meta[ (int) $post_id ][ $key ][] = $value;
	return true;
}
function update_post_meta( $post_id, $key, $value ) {
	GC_Unit::$meta[ (int) $post_id ][ $key ] = [ $value ];
	return true;
}
function get_post_thumbnail_id( $post_id ) {
	return 0;
}
function wp_get_attachment_image_src( $id, $size = 'thumbnail' ) {
	return false;
}
function wp_get_object_terms( $post_id, $taxonomy, $args = [] ) {
	return [];
}
function get_the_terms( $post_id, $taxonomy ) {
	return array_key_exists( (int) $post_id, GC_Unit::$terms ) ? GC_Unit::$terms[ (int) $post_id ] : false;
}
function get_terms( $args = [] ) {
	return [];
}
function wp_set_post_terms( $post_id, $terms, $taxonomy, $append = false ) {
	return [];
}
function media_sideload_image( $file, $post_id, $desc = null, $return = 'html' ) {
	return 0;
}
function set_post_thumbnail( $post_id, $thumbnail_id ) {
	return false;
}
function get_transient( $name ) {
	return false;
}
function set_transient( $name, $value, $expiration = 0 ) {
	return true;
}
function delete_transient( $name ) {
	return true;
}
function get_option( $name, $default = false ) {
	return $default;
}
function wp_verify_nonce( $nonce, $action = -1 ) {
	return 'fixture-nonce' === $nonce ? 1 : false;
}
function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . ltrim( $path, '/' );
}
function wp_die( $message = '', $title = '', $args = [] ) {
	throw new GC_Unit_Die( is_string( $message ) ? $message : 'wp_die' );
}
function wp_safe_redirect( $location, $status = 302 ) {
	return true;
}
function is_user_logged_in() {
	return false;
}
function wp_remote_get( $url, $args = [] ) {
	if ( ! GC_Unit::$remote ) {
		throw new RuntimeException( 'Unstubbed request: ' . $url );
	}
	return call_user_func( GC_Unit::$remote, $url, $args );
}
function wp_remote_retrieve_body( $response ) {
	return $response['body'] ?? '';
}
function register_rest_route( $namespace, $route, $args = [] ) {
	GC_Unit::$routes[ $namespace . $route ] = $args;
	return true;
}
function rest_ensure_response( $response ) {
	return $response instanceof WP_REST_Response ? $response : new WP_REST_Response( $response );
}
