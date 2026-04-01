<?php
/**
 * GopherPress unit test bootstrap.
 *
 * Defines lightweight WordPress stubs so the plugin classes can be loaded
 * and exercised without a live WordPress installation.  All WP functions
 * write to / read from in-memory globals that are reset before every test
 * via gp_reset_state().
 *
 * @package GopherPress\Tests
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

// ---------------------------------------------------------------------------
// WordPress / plugin constants.
// ---------------------------------------------------------------------------

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/tmp/' );
}

if ( ! defined( 'OBJECT' ) ) {
	define( 'OBJECT', 'OBJECT' );
}

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

if ( ! defined( 'GOPHERPRESS_VERSION' ) ) {
	define( 'GOPHERPRESS_VERSION', '1.0.0' );
}

if ( ! defined( 'GOPHERPRESS_DIR' ) ) {
	define( 'GOPHERPRESS_DIR', dirname( __DIR__ ) . '/' );
}

if ( ! defined( 'GOPHERPRESS_DEFAULT_PORT' ) ) {
	define( 'GOPHERPRESS_DEFAULT_PORT', 7070 );
}

if ( ! defined( 'GOPHERPRESS_UPLOAD_DIR' ) ) {
	define( 'GOPHERPRESS_UPLOAD_DIR', sys_get_temp_dir() . '/gopherpress-tests' );
}

if ( ! defined( 'GOPHERPRESS_PID_FILE' ) ) {
	define( 'GOPHERPRESS_PID_FILE', GOPHERPRESS_UPLOAD_DIR . '/gopherpress.pid' );
}

if ( ! defined( 'GOPHERPRESS_LOG_FILE' ) ) {
	define( 'GOPHERPRESS_LOG_FILE', GOPHERPRESS_UPLOAD_DIR . '/gopherpress.log' );
}

// ---------------------------------------------------------------------------
// In-memory WordPress state — reset before every test via gp_reset_state().
// ---------------------------------------------------------------------------

$GLOBALS['gp_options']               = array();
$GLOBALS['gp_posts']                 = array();
$GLOBALS['gp_categories']            = array();
$GLOBALS['gp_post_categories']       = array();
$GLOBALS['gp_post_tags']             = array();
$GLOBALS['gp_post_count']            = (object) array( 'publish' => 0 );
$GLOBALS['gp_bloginfo']              = array();
$GLOBALS['gp_previous_post']         = null;
$GLOBALS['gp_next_post']             = null;
$GLOBALS['gp_page_by_path']          = array();
$GLOBALS['gp_author_meta']           = array();
$GLOBALS['gp_post_date']             = array();
$GLOBALS['gp_upload_dir']            = array(
	'basedir' => sys_get_temp_dir() . '/gopherpress-tests',
	'baseurl' => 'https://example.com/wp-content/uploads',
);
$GLOBALS['gp_attachment_post_ids']   = array();
$GLOBALS['gp_attached_files']        = array();
$GLOBALS['gp_wpdb']                  = null;
$GLOBALS['gp_rest_response']         = null;
$GLOBALS['gp_tags']                  = array();
$GLOBALS['gp_users']                 = array();
$GLOBALS['gp_post_thumbnail']        = array();

/**
 * Resets in-memory WP state to a clean baseline.
 *
 * Call this in each test's setUp() to ensure test isolation.
 *
 * @return void
 */
function gp_reset_state(): void {
	$GLOBALS['gp_options']             = array(
		'siteurl'         => 'https://example.com',
		'blogname'        => 'Test Blog',
		'blogdescription' => 'Just a test blog',
		'gopherpress_port' => GOPHERPRESS_DEFAULT_PORT,
	);
	$GLOBALS['gp_posts']               = array();
	$GLOBALS['gp_categories']          = array();
	$GLOBALS['gp_post_categories']     = array();
	$GLOBALS['gp_post_tags']           = array();
	$GLOBALS['gp_post_count']          = (object) array( 'publish' => 0 );
	$GLOBALS['gp_bloginfo']            = array(
		'name'        => 'Test Blog',
		'description' => 'Just a test blog',
	);
	$GLOBALS['gp_previous_post']       = null;
	$GLOBALS['gp_next_post']           = null;
	$GLOBALS['gp_page_by_path']        = array();
	$GLOBALS['gp_author_meta']         = array();
	$GLOBALS['gp_post_date']           = array();
	$GLOBALS['gp_upload_dir']          = array(
		'basedir' => sys_get_temp_dir() . '/gopherpress-tests',
		'baseurl' => 'https://example.com/wp-content/uploads',
	);
	$GLOBALS['gp_attachment_post_ids'] = array();
	$GLOBALS['gp_attached_files']      = array();
	$GLOBALS['gp_wpdb']                = null;
	$GLOBALS['gp_rest_response']       = null;
	$GLOBALS['gp_tags']                = array();
	$GLOBALS['gp_users']               = array();
	$GLOBALS['gp_post_thumbnail']      = array();

	// Reset Content singleton so option changes take effect.
	if ( class_exists( GopherPress\Content::class ) ) {
		$ref = new ReflectionProperty( GopherPress\Content::class, 'instance' );
		$ref->setAccessible( true );
		$ref->setValue( null, null );
	}
}

gp_reset_state();

// ---------------------------------------------------------------------------
// WP_Post stub class.
// ---------------------------------------------------------------------------

if ( ! class_exists( 'WP_Post' ) ) {
	/**
	 * Minimal WP_Post stub.
	 */
	class WP_Post {
		/** @var int */
		public int $ID = 0;
		/** @var string */
		public string $post_title = '';
		/** @var string */
		public string $post_content = '';
		/** @var string */
		public string $post_status = 'publish';
		/** @var string */
		public string $post_type = 'post';
		/** @var string */
		public string $post_name = '';
		/** @var int */
		public int $post_author = 1;
		/** @var string */
		public string $post_date = '2024-01-01 00:00:00';
		/** @var int|string */
		public int|string $comment_count = 0;
		/** @var string */
		public string $post_excerpt = '';
		/** @var string */
		public string $post_password = '';
	}
}

// ---------------------------------------------------------------------------
// WP_Term stub class.
// ---------------------------------------------------------------------------

if ( ! class_exists( 'WP_Term' ) ) {
	/**
	 * Minimal WP_Term stub.
	 */
	class WP_Term {
		/** @var int */
		public int $term_id = 0;
		/** @var string */
		public string $name = '';
		/** @var string */
		public string $slug = '';
		/** @var int */
		public int $count = 0;
		/** @var string */
		public string $taxonomy = 'category';
	}
}

// ---------------------------------------------------------------------------
// WP_User stub class.
// ---------------------------------------------------------------------------

if ( ! class_exists( 'WP_User' ) ) {
	/**
	 * Minimal WP_User stub.
	 */
	class WP_User {
		/** @var int */
		public int $ID = 0;
		/** @var string */
		public string $display_name = '';
		/** @var string */
		public string $user_nicename = '';
		/** @var string */
		public string $user_login = '';
	}
}

// ---------------------------------------------------------------------------
// WP_Error stub class.
// ---------------------------------------------------------------------------

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Minimal WP_Error stub.
	 */
	class WP_Error {
		/** @var string */
		public string $code;
		/** @var string */
		public string $message;

		/**
		 * Constructor.
		 *
		 * @param string $code    Error code.
		 * @param string $message Error message.
		 */
		public function __construct( string $code = '', string $message = '' ) {
			$this->code    = $code;
			$this->message = $message;
		}
	}
}

// ---------------------------------------------------------------------------
// WordPress stub functions — options.
// ---------------------------------------------------------------------------

function get_option( string $option, mixed $default = false ): mixed { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
	return $GLOBALS['gp_options'][ $option ] ?? $default;
}

function update_option( string $option, mixed $value ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
	$GLOBALS['gp_options'][ $option ] = $value;
	return true;
}

function add_option( string $option, mixed $value ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
	if ( isset( $GLOBALS['gp_options'][ $option ] ) ) {
		return false;
	}
	$GLOBALS['gp_options'][ $option ] = $value;
	return true;
}

// ---------------------------------------------------------------------------
// WordPress stub functions — bloginfo.
// ---------------------------------------------------------------------------

function get_bloginfo( string $key = '' ): string {
	return (string) ( $GLOBALS['gp_bloginfo'][ $key ] ?? '' );
}

// ---------------------------------------------------------------------------
// WordPress stub functions — posts.
// ---------------------------------------------------------------------------

/**
 * @param array<string,mixed> $args
 * @return WP_Post[]
 */
function get_posts( array $args = array() ): array {
	$posts = array_values(
		array_filter(
			$GLOBALS['gp_posts'],
			static fn( $p ) => $p instanceof WP_Post && 'publish' === $p->post_status && '' === $p->post_password
		)
	);

	if ( isset( $args['category'] ) ) {
		$cat_id = (int) $args['category'];
		$posts  = array_values(
			array_filter(
				$posts,
				static function ( WP_Post $p ) use ( $cat_id ): bool {
					$cats = $GLOBALS['gp_post_categories'][ $p->ID ] ?? array();
					return in_array( $cat_id, $cats, true );
				}
			)
		);
	}

	if ( isset( $args['tag_id'] ) ) {
		$tag_id = (int) $args['tag_id'];
		$posts  = array_values(
			array_filter(
				$posts,
				static function ( WP_Post $p ) use ( $tag_id ): bool {
					$tags = $GLOBALS['gp_post_tags'][ $p->ID ] ?? array();
					return in_array( $tag_id, $tags, true );
				}
			)
		);
	}

	if ( isset( $args['author'] ) ) {
		$author_id = (int) $args['author'];
		$posts     = array_values(
			array_filter(
				$posts,
				static fn( WP_Post $p ) => $p->post_author === $author_id
			)
		);
	}

	if ( isset( $args['year'] ) || isset( $args['monthnum'] ) ) {
		$year  = isset( $args['year'] ) ? (int) $args['year'] : null;
		$month = isset( $args['monthnum'] ) ? (int) $args['monthnum'] : null;
		$posts = array_values(
			array_filter(
				$posts,
				static function ( WP_Post $p ) use ( $year, $month ): bool {
					$ts = strtotime( $p->post_date );
					if ( null !== $year && (int) gmdate( 'Y', (int) $ts ) !== $year ) {
						return false;
					}
					if ( null !== $month && (int) gmdate( 'n', (int) $ts ) !== $month ) {
						return false;
					}
					return true;
				}
			)
		);
	}

	if ( isset( $args['numberposts'] ) && (int) $args['numberposts'] > 0 ) {
		$posts = array_slice( $posts, 0, (int) $args['numberposts'] );
	}

	return $posts;
}

function get_post( int $id ): ?WP_Post {
	foreach ( $GLOBALS['gp_posts'] as $p ) {
		if ( $p instanceof WP_Post && $p->ID === $id ) {
			return $p;
		}
	}
	return null;
}

function wp_count_posts(): object {
	return $GLOBALS['gp_post_count'];
}

/**
 * @param int                  $post_id Post ID.
 * @param array<string,string> $args    Query arguments.
 * @return string[]|int[]
 */
function wp_get_post_categories( int $post_id, array $args = array() ): array {
	$cat_ids = $GLOBALS['gp_post_categories'][ $post_id ] ?? array();
	if ( isset( $args['fields'] ) && 'names' === $args['fields'] ) {
		$names = array();
		foreach ( $GLOBALS['gp_categories'] as $cat ) {
			if ( $cat instanceof WP_Term && in_array( $cat->term_id, $cat_ids, true ) ) {
				$names[] = $cat->name;
			}
		}
		return $names;
	}
	return $cat_ids;
}

function get_previous_post(): ?WP_Post {
	return $GLOBALS['gp_previous_post'];
}

function get_next_post(): ?WP_Post {
	return $GLOBALS['gp_next_post'];
}

function get_the_date( string $format, WP_Post $post ): string {
	return (string) ( $GLOBALS['gp_post_date'][ $post->ID ] ?? gmdate( $format, strtotime( $post->post_date ) ) );
}

function get_the_author_meta( string $key, int $user_id ): string {
	return (string) ( $GLOBALS['gp_author_meta'][ $user_id ][ $key ] ?? 'Author' );
}

/**
 * @param string|int $tag  Tag slug or ID.
 * @param WP_Post    $post Post object.
 * @return bool
 */
function has_tag( $tag, WP_Post $post ): bool {
	$tags = $GLOBALS['gp_post_tags'][ $post->ID ] ?? array();
	return in_array( $tag, $tags, true );
}

// ---------------------------------------------------------------------------
// WordPress stub functions — post thumbnails.
// ---------------------------------------------------------------------------

/**
 * Returns true when gp_post_thumbnail[$id] is set to a non-empty URL.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function has_post_thumbnail( int $post_id ): bool {
	return ! empty( $GLOBALS['gp_post_thumbnail'][ $post_id ] );
}

/**
 * Returns the thumbnail URL stored in gp_post_thumbnail[$id], or false.
 *
 * @param int    $post_id Post ID.
 * @param string $size    Ignored in stub.
 * @return string|false
 */
function get_the_post_thumbnail_url( int $post_id, string $size = 'post-thumbnail' ): string|false { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
	return $GLOBALS['gp_post_thumbnail'][ $post_id ] ?? false;
}

// ---------------------------------------------------------------------------
// WordPress stub functions — categories.
// ---------------------------------------------------------------------------

function get_category_by_slug( string $slug ): ?WP_Term {
	foreach ( $GLOBALS['gp_categories'] as $cat ) {
		if ( $cat instanceof WP_Term && $cat->slug === $slug ) {
			return $cat;
		}
	}
	return null;
}

/**
 * @param array<string,mixed> $args
 * @return WP_Term[]
 */
function get_categories( array $args = array() ): array {
	$cats = array_values(
		array_filter(
			$GLOBALS['gp_categories'],
			static fn( $c ) => $c instanceof WP_Term
		)
	);

	if ( ! empty( $args['hide_empty'] ) ) {
		$cats = array_values(
			array_filter( $cats, static fn( WP_Term $c ) => $c->count > 0 )
		);
	}

	return $cats;
}

// ---------------------------------------------------------------------------
// WordPress stub functions — tags and users.
// ---------------------------------------------------------------------------

/**
 * @param array<string,mixed> $args
 * @return WP_Term[]
 */
function get_tags( array $args = array() ): array {
	return $GLOBALS['gp_tags'] ?? array();
}

function get_term_by( string $field, mixed $value, string $taxonomy ): \WP_Term|false {
	$terms = 'post_tag' === $taxonomy ? ( $GLOBALS['gp_tags'] ?? array() ) : array();
	foreach ( $terms as $term ) {
		if ( $term instanceof \WP_Term && $term->$field === $value ) {
			return $term;
		}
	}
	return false;
}

/**
 * @param array<string,mixed> $args
 * @return WP_User[]
 */
function get_users( array $args = array() ): array {
	return $GLOBALS['gp_users'] ?? array();
}

function get_user_by( string $field, mixed $value ): \WP_User|false {
	// 'slug' maps to user_nicename in WordPress.
	$prop = 'slug' === $field ? 'user_nicename' : $field;
	foreach ( $GLOBALS['gp_users'] ?? array() as $user ) {
		if ( $user instanceof \WP_User && $user->$prop === $value ) {
			return $user;
		}
	}
	return false;
}

// ---------------------------------------------------------------------------
// WordPress stub functions — pages.
// ---------------------------------------------------------------------------

function get_page_by_path( string $path, string $output = OBJECT, string $post_type = 'page' ): ?WP_Post {
	return $GLOBALS['gp_page_by_path'][ $path ] ?? null;
}

// ---------------------------------------------------------------------------
// WordPress stub functions — URL helpers.
// ---------------------------------------------------------------------------

function wp_parse_url( string $url, int $component = -1 ): mixed { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
	return parse_url( $url, $component );
}

function trailingslashit( string $string ): string {
	return rtrim( $string, '/\\' ) . '/';
}

function rest_url( string $path = '' ): string {
	return 'https://example.com/wp-json/' . ltrim( $path, '/' );
}

// ---------------------------------------------------------------------------
// WordPress stub functions — uploads.
// ---------------------------------------------------------------------------

/**
 * @return array<string,string>
 */
function wp_upload_dir(): array {
	return $GLOBALS['gp_upload_dir'];
}

function attachment_url_to_postid( string $url ): int {
	return (int) ( $GLOBALS['gp_attachment_post_ids'][ $url ] ?? 0 );
}

function get_attached_file( int $attachment_id ): string|false {
	return $GLOBALS['gp_attached_files'][ $attachment_id ] ?? false;
}

// ---------------------------------------------------------------------------
// WordPress stub functions — content processing.
// ---------------------------------------------------------------------------

function strip_shortcodes( string $content ): string {
	return (string) preg_replace( '/\[[^\]]+\]/', '', $content );
}

function wp_strip_all_tags( string $string, bool $remove_breaks = false ): string {
	$string = strip_tags( $string );
	if ( $remove_breaks ) {
		$string = (string) preg_replace( '/[\r\n\t ]+/', ' ', $string );
	}
	return trim( $string );
}

function do_blocks( string $content ): string {
	return $content;
}

function wptexturize( string $text ): string {
	return $text;
}

function wpautop( string $pee, bool $br = true ): string {
	$pee = trim( $pee );
	if ( '' === $pee ) {
		return '';
	}
	return '<p>' . str_replace( "\n\n", '</p><p>', $pee ) . '</p>';
}

// ---------------------------------------------------------------------------
// WordPress stub functions — i18n.
// ---------------------------------------------------------------------------

function __( string $text, string $domain = 'default' ): string {
	return $text;
}

function esc_html( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

function esc_attr( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

function esc_url( string $url ): string {
	return $url;
}

// ---------------------------------------------------------------------------
// WordPress stub functions — hooks (no-ops for plugin bootstrap).
// ---------------------------------------------------------------------------

function add_action( string $hook, mixed $callback, int $priority = 10, int $accepted_args = 1 ): void {}

function add_filter( string $hook, mixed $callback, int $priority = 10, int $accepted_args = 1 ): void {}

function register_activation_hook( string $file, callable $callback ): void {}

function register_deactivation_hook( string $file, callable $callback ): void {}

// ---------------------------------------------------------------------------
// WordPress stub functions — admin (no-ops, not tested here).
// ---------------------------------------------------------------------------

function admin_url( string $path = '' ): string {
	return 'https://example.com/wp-admin/' . ltrim( $path, '/' );
}

function plugin_dir_url( string $file ): string {
	return 'https://example.com/wp-content/plugins/gopherpress/';
}

function plugin_dir_path( string $file ): string {
	return rtrim( dirname( $file ), '/\\' ) . '/';
}

function sanitize_text_field( string $str ): string {
	$str = strip_tags( $str );
	$str = (string) preg_replace( '/[\r\n\t]+/', ' ', $str );
	return trim( (string) preg_replace( '/  +/', ' ', $str ) );
}

// ---------------------------------------------------------------------------
// WP REST API stubs (for build_search_results tests).
// ---------------------------------------------------------------------------

if ( ! class_exists( 'WP_REST_Request' ) ) {
	/**
	 * Minimal WP_REST_Request stub.
	 */
	class WP_REST_Request {
		/** @var string */
		private string $method;
		/** @var string */
		private string $route;
		/** @var array<string,mixed> */
		private array $params = array();

		/**
		 * Constructor.
		 *
		 * @param string $method HTTP method.
		 * @param string $route  REST route.
		 */
		public function __construct( string $method, string $route ) {
			$this->method = $method;
			$this->route  = $route;
		}

		/**
		 * Sets a request parameter.
		 *
		 * @param string $key   Parameter name.
		 * @param mixed  $value Parameter value.
		 * @return void
		 */
		public function set_param( string $key, mixed $value ): void {
			$this->params[ $key ] = $value;
		}

		/**
		 * Returns all request parameters.
		 *
		 * @return array<string,mixed>
		 */
		public function get_params(): array {
			return $this->params;
		}
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	/**
	 * Minimal WP_REST_Response stub.
	 */
	class WP_REST_Response {
		/** @var mixed */
		private mixed $data;
		/** @var int */
		private int $status;
		/** @var array<string,string> */
		private array $headers = array();

		/**
		 * Constructor.
		 *
		 * @param mixed $data   Response data.
		 * @param int   $status HTTP status code.
		 */
		public function __construct( mixed $data = null, int $status = 200 ) {
			$this->data   = $data;
			$this->status = $status;
		}

		/**
		 * Returns response data.
		 *
		 * @return mixed
		 */
		public function get_data(): mixed {
			return $this->data;
		}

		/**
		 * Returns true if the response is an error (status >= 400).
		 *
		 * @return bool
		 */
		public function is_error(): bool {
			return $this->status >= 400;
		}

		/**
		 * Sets a response header.
		 *
		 * @param string $key   Header name.
		 * @param string $value Header value.
		 * @return void
		 */
		public function header( string $key, string $value ): void {
			$this->headers[ $key ] = $value;
		}

		/**
		 * Returns all response headers.
		 *
		 * @return array<string,string>
		 */
		public function get_headers(): array {
			return $this->headers ?? array();
		}
	}
}

/**
 * Stub for rest_do_request().
 *
 * Returns $GLOBALS['gp_rest_response'] if set, otherwise an empty 200 response.
 *
 * @param WP_REST_Request $request REST request (unused in stub).
 * @return WP_REST_Response
 */
function rest_do_request( WP_REST_Request $request ): WP_REST_Response {
	return $GLOBALS['gp_rest_response'] ?? new WP_REST_Response( array(), 200 );
}

// ---------------------------------------------------------------------------
// Minimal wpdb stub for build_archives_menu / build_archive_year_menu.
// ---------------------------------------------------------------------------

/**
 * Minimal wpdb stub.
 */
class wpdb {
	/** @var string */
	public string $posts = 'wp_posts';

	/** @var string|null */
	private ?string $last_prepare = null;

	/**
	 * Returns years from the in-memory post store.
	 *
	 * @param string $query SQL query (ignored).
	 * @return string[]
	 */
	public function get_col( string $query ): array {
		$years = array();
		foreach ( $GLOBALS['gp_posts'] as $p ) {
			if ( $p instanceof WP_Post && 'publish' === $p->post_status ) {
				$y = gmdate( 'Y', strtotime( $p->post_date ) );
				if ( ! in_array( $y, $years, true ) ) {
					$years[] = $y;
				}
			}
		}
		rsort( $years );
		return $years;
	}

	/**
	 * Returns month rows for a given year from the in-memory post store.
	 *
	 * @param string $query Prepared query (ignored; year extracted from last_prepare).
	 * @return object[]
	 */
	public function get_results( string $query ): array {
		// Extract year from the prepared query string stored by prepare().
		if ( null === $this->last_prepare ) {
			return array();
		}
		if ( ! preg_match( '/YEAR\(post_date\) = (\d{4})/', $this->last_prepare, $m ) ) {
			return array();
		}
		$year   = (int) $m[1];
		$months = array();
		foreach ( $GLOBALS['gp_posts'] as $p ) {
			if ( $p instanceof WP_Post && 'publish' === $p->post_status ) {
				if ( (int) gmdate( 'Y', strtotime( $p->post_date ) ) !== $year ) {
					continue;
				}
				$mo = (int) gmdate( 'n', strtotime( $p->post_date ) );
				if ( ! isset( $months[ $mo ] ) ) {
					$months[ $mo ] = 0;
				}
				++$months[ $mo ];
			}
		}
		krsort( $months );
		$rows = array();
		foreach ( $months as $mo => $cnt ) {
			$rows[] = (object) array( 'month' => $mo, 'count' => $cnt );
		}
		return $rows;
	}

	/**
	 * Stores the prepared query string and returns it.
	 *
	 * @param string $query  SQL query template.
	 * @param mixed  ...$args Replacement values.
	 * @return string
	 */
	public function prepare( string $query, mixed ...$args ): string {
		// Very basic substitution: replace first %d with the first arg.
		$sql = $query;
		foreach ( $args as $arg ) {
			$sql = preg_replace( '/%[sd]/', (string) $arg, $sql, 1 ) ?? $sql;
		}
		$this->last_prepare = $sql;
		return $sql;
	}
}

$GLOBALS['wpdb'] = new wpdb();

// ---------------------------------------------------------------------------
// Load the plugin files under test.
// ---------------------------------------------------------------------------

require_once GOPHERPRESS_DIR . 'inc/class-aalib.php';
require_once GOPHERPRESS_DIR . 'inc/class-figlet.php';
require_once GOPHERPRESS_DIR . 'inc/class-content.php';

// Now that classes are loaded, reset state once more so singletons are clean.
gp_reset_state();
