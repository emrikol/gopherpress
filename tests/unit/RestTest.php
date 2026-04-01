<?php
/**
 * Unit tests for GopherPress\Rest.
 *
 * Covers: singleton, register_routes(), serve(), and serve_raw().
 *
 * No live WordPress stack is required — all WP functions are stubbed in
 * tests/bootstrap.php, with additional stubs defined in the global namespace
 * block below.
 *
 * @package GopherPress\Tests
 */

declare(strict_types=1);

// ---------------------------------------------------------------------------
// Global-namespace stubs for REST-specific WP APIs.
// ---------------------------------------------------------------------------

namespace {
	if ( ! function_exists( 'register_rest_route' ) ) {
		/**
		 * Stub register_rest_route — records call into global for assertions.
		 *
		 * @param string              $namespace Route namespace.
		 * @param string              $route     Route pattern.
		 * @param array<string,mixed> $args      Route arguments.
		 * @return void
		 */
		function register_rest_route( string $namespace, string $route, array $args = array() ): void {
			$GLOBALS['gp_registered_routes'][] = compact( 'namespace', 'route', 'args' );
		}
	}

	// WP_REST_Server constants stub.
	if ( ! class_exists( 'WP_REST_Server' ) ) {
		/**
		 * Minimal WP_REST_Server stub.
		 */
		class WP_REST_Server {
			/** @var string HTTP GET method. */
			const READABLE = 'GET';
		}
	}

	// WP_HTTP_Response stub — used by serve_raw()'s type hint.
	if ( ! class_exists( 'WP_HTTP_Response' ) ) {
		/**
		 * Minimal WP_HTTP_Response stub for serve_raw() tests.
		 */
		class WP_HTTP_Response {
			/** @var mixed */
			private mixed $data;

			/** @var array<string,string> */
			private array $headers = array();

			/**
			 * Constructor.
			 *
			 * @param mixed $data   Response data.
			 * @param int   $status HTTP status (unused in stub).
			 */
			public function __construct( mixed $data = null, int $status = 200 ) {
				$this->data = $data;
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
			 * Returns response headers.
			 *
			 * @return array<string,string>
			 */
			public function get_headers(): array {
				return $this->headers;
			}

			/**
			 * Sets a response header.
			 *
			 * @param string $name  Header name.
			 * @param string $value Header value.
			 * @return void
			 */
			public function header( string $name, string $value ): void {
				$this->headers[ $name ] = $value;
			}
		}
	}

	// Load Rest class (not loaded in bootstrap, which only loads Content/Figlet/Aalib).
	if ( ! class_exists( 'GopherPress\\Rest' ) ) {
		require_once GOPHERPRESS_DIR . 'inc/class-rest.php';
	}
}

// ---------------------------------------------------------------------------
// Test helpers in global namespace — extended WP_REST_Request with get_route().
// ---------------------------------------------------------------------------

namespace {
	/**
	 * Extended WP_REST_Request stub with get_route() and get_param() support.
	 * Must be in global namespace so the type-hint in serve_raw() is satisfied.
	 */
	if ( ! class_exists( 'TestRestRequest' ) ) {
		class TestRestRequest extends WP_REST_Request {
			/** @var string */
			private string $gp_route;

			/**
			 * Constructor.
			 *
			 * @param string $method HTTP method.
			 * @param string $route  REST route.
			 */
			public function __construct( string $method, string $route ) {
				parent::__construct( $method, $route );
				$this->gp_route = $route;
			}

			/**
			 * Returns the route.
			 *
			 * @return string
			 */
			public function get_route(): string {
				return $this->gp_route;
			}

			/**
			 * Returns a single request parameter.
			 *
			 * @param string $key Parameter key.
			 * @return mixed
			 */
			public function get_param( string $key ): mixed {
				return $this->get_params()[ $key ] ?? null;
			}
		}
	}
}

// ---------------------------------------------------------------------------
// Test class lives in the GopherPress\Tests namespace.
// ---------------------------------------------------------------------------

namespace GopherPress\Tests {

	use GopherPress\Rest;
	use PHPUnit\Framework\TestCase;
	use ReflectionProperty;
	use TestRestRequest;
	use WP_HTTP_Response;
	use WP_REST_Response;

	/**
	 * Tests for GopherPress\Rest.
	 */
	final class RestTest extends TestCase {

		/**
		 * Reset global state and singleton before each test.
		 *
		 * @return void
		 */
		protected function setUp(): void {
			gp_reset_state();

			// Reset Rest singleton.
			$ref = new ReflectionProperty( Rest::class, 'instance' );
			$ref->setAccessible( true );
			$ref->setValue( null, null );

			// Reset route registration tracking.
			$GLOBALS['gp_registered_routes'] = array();
		}

		/**
		 * Reset Rest singleton after each test.
		 *
		 * @return void
		 */
		protected function tearDown(): void {
			$ref = new ReflectionProperty( Rest::class, 'instance' );
			$ref->setAccessible( true );
			$ref->setValue( null, null );
		}

		// =========================================================================
		// Singleton
		// =========================================================================

		/**
		 * instance() returns a Rest object.
		 *
		 * @return void
		 */
		public function test_instance_returns_rest(): void {
			$this->assertInstanceOf( Rest::class, Rest::instance() );
		}

		/**
		 * instance() returns the same object on repeated calls (singleton).
		 *
		 * @return void
		 */
		public function test_instance_is_singleton(): void {
			$a = Rest::instance();
			$b = Rest::instance();
			$this->assertSame( $a, $b );
		}

		// =========================================================================
		// register_routes()
		// =========================================================================

		/**
		 * register_routes() calls register_rest_route at least once.
		 *
		 * @return void
		 */
		public function test_register_routes_calls_register_rest_route(): void {
			Rest::instance()->register_routes();

			$this->assertNotEmpty( $GLOBALS['gp_registered_routes'], 'register_rest_route should have been called' );
		}

		/**
		 * register_routes() uses the "gopherpress/v1" namespace.
		 *
		 * @return void
		 */
		public function test_register_routes_uses_correct_namespace(): void {
			Rest::instance()->register_routes();

			$namespaces = array_column( $GLOBALS['gp_registered_routes'], 'namespace' );
			$this->assertContains( 'gopherpress/v1', $namespaces );
		}

		/**
		 * register_routes() registers the /serve route.
		 *
		 * @return void
		 */
		public function test_register_routes_registers_serve_route(): void {
			Rest::instance()->register_routes();

			$routes = array_column( $GLOBALS['gp_registered_routes'], 'route' );
			$this->assertContains( '/serve', $routes );
		}

		/**
		 * register_routes() includes a callback in the route args.
		 *
		 * @return void
		 */
		public function test_register_routes_includes_callback(): void {
			Rest::instance()->register_routes();

			$this->assertNotEmpty( $GLOBALS['gp_registered_routes'] );
			$args = $GLOBALS['gp_registered_routes'][0]['args'];
			$this->assertArrayHasKey( 'callback', $args );
			$this->assertIsCallable( $args['callback'] );
		}

		/**
		 * register_routes() includes a permission_callback in the route args.
		 *
		 * @return void
		 */
		public function test_register_routes_includes_permission_callback(): void {
			Rest::instance()->register_routes();

			$this->assertNotEmpty( $GLOBALS['gp_registered_routes'] );
			$args = $GLOBALS['gp_registered_routes'][0]['args'];
			$this->assertArrayHasKey( 'permission_callback', $args );
		}

		/**
		 * register_routes() defines a 'selector' arg in the route args.
		 *
		 * @return void
		 */
		public function test_register_routes_defines_selector_arg(): void {
			Rest::instance()->register_routes();

			$this->assertNotEmpty( $GLOBALS['gp_registered_routes'] );
			$args = $GLOBALS['gp_registered_routes'][0]['args'];
			$this->assertArrayHasKey( 'args', $args );
			$this->assertArrayHasKey( 'selector', $args['args'] );
		}

		/**
		 * The selector arg has a default of empty string.
		 *
		 * @return void
		 */
		public function test_register_routes_selector_default_is_empty_string(): void {
			Rest::instance()->register_routes();

			$route_args = $GLOBALS['gp_registered_routes'][0]['args'];
			$selector   = $route_args['args']['selector'];
			$this->assertSame( '', $selector['default'] );
		}

		// =========================================================================
		// serve()
		// =========================================================================

		/**
		 * serve() returns a WP_REST_Response.
		 *
		 * @return void
		 */
		public function test_serve_returns_rest_response(): void {
			$request = new TestRestRequest( 'GET', '/gopherpress/v1/serve' );
			$request->set_param( 'selector', '' );

			$response = Rest::instance()->serve( $request );

			$this->assertInstanceOf( WP_REST_Response::class, $response );
		}

		/**
		 * serve() response is not an error.
		 *
		 * @return void
		 */
		public function test_serve_response_is_not_error(): void {
			$request = new TestRestRequest( 'GET', '/gopherpress/v1/serve' );
			$request->set_param( 'selector', '' );

			$response = Rest::instance()->serve( $request );

			$this->assertFalse( $response->is_error() );
		}

		/**
		 * serve() response data is a string (Gopher wire-format body).
		 *
		 * @return void
		 */
		public function test_serve_response_data_is_string(): void {
			$request = new TestRestRequest( 'GET', '/gopherpress/v1/serve' );
			$request->set_param( 'selector', '' );

			$response = Rest::instance()->serve( $request );

			$this->assertIsString( $response->get_data() );
		}

		/**
		 * serve() response data contains something (root menu is non-empty).
		 *
		 * @return void
		 */
		public function test_serve_response_data_is_not_empty(): void {
			$request = new TestRestRequest( 'GET', '/gopherpress/v1/serve' );
			$request->set_param( 'selector', '' );

			$response = Rest::instance()->serve( $request );

			$this->assertNotEmpty( $response->get_data() );
		}

		// =========================================================================
		// serve_raw()
		// =========================================================================

		/**
		 * serve_raw() returns true (served) when the route matches /gopherpress/v1/serve.
		 *
		 * @return void
		 */
		public function test_serve_raw_returns_true_for_our_route(): void {
			$request = new TestRestRequest( 'GET', '/gopherpress/v1/serve' );
			$result  = new WP_HTTP_Response( 'some gopher content' );

			ob_start();
			$served = Rest::instance()->serve_raw( false, $result, $request );
			ob_end_clean();

			$this->assertTrue( $served );
		}

		/**
		 * serve_raw() passes through $served for an unrelated route.
		 *
		 * @return void
		 */
		public function test_serve_raw_passes_through_for_other_route(): void {
			$request = new TestRestRequest( 'GET', '/wp/v2/posts' );
			$result  = new WP_HTTP_Response( 'some data' );

			$served = Rest::instance()->serve_raw( false, $result, $request );
			$this->assertFalse( $served );
		}

		/**
		 * serve_raw() preserves the $served value when passing through for other routes.
		 *
		 * @return void
		 */
		public function test_serve_raw_preserves_served_value_for_other_route(): void {
			$request = new TestRestRequest( 'GET', '/some/other/route' );
			$result  = new WP_HTTP_Response( 'data' );

			// When $served is already true, it should still pass through as true.
			$served = Rest::instance()->serve_raw( true, $result, $request );
			$this->assertTrue( $served );
		}

		/**
		 * serve_raw() echoes string data to output for our route.
		 *
		 * @return void
		 */
		public function test_serve_raw_echoes_string_data(): void {
			$request = new TestRestRequest( 'GET', '/gopherpress/v1/serve' );
			$result  = new WP_HTTP_Response( "1Menu item\t/\texample.com\t7070\r\n" );

			ob_start();
			Rest::instance()->serve_raw( false, $result, $request );
			$output = ob_get_clean();

			$this->assertStringContainsString( 'Menu item', $output );
		}

		/**
		 * serve_raw() does not echo non-string data.
		 *
		 * @return void
		 */
		public function test_serve_raw_does_not_echo_non_string_data(): void {
			$request = new TestRestRequest( 'GET', '/gopherpress/v1/serve' );
			$result  = new WP_HTTP_Response( array( 'key' => 'val' ) );

			ob_start();
			Rest::instance()->serve_raw( false, $result, $request );
			$output = ob_get_clean();

			$this->assertSame( '', $output );
		}
	}
}
