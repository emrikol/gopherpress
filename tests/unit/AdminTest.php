<?php
/**
 * Unit tests for GopherPress\Admin.
 *
 * Covers: singleton, format_uptime() (via reflection), enqueue_assets()
 * hook-guard behaviour, and register_menu().
 *
 * No live WordPress stack is required — all WP functions are stubbed in
 * tests/bootstrap.php, with additional stubs defined in the global namespace
 * block below.
 *
 * @package GopherPress\Tests
 */

declare(strict_types=1);

// ---------------------------------------------------------------------------
// Global-namespace stubs — must be outside any named namespace so they land
// in \ and are visible to the plugin source code.
// ---------------------------------------------------------------------------

namespace {
	if ( ! function_exists( 'wp_enqueue_style' ) ) {
		/**
		 * Stub wp_enqueue_style — records calls for assertions.
		 *
		 * @param string   $handle Handle name.
		 * @param string   $src    Source URL.
		 * @param string[] $deps   Dependencies.
		 * @param string   $ver    Version string.
		 * @return void
		 */
		function wp_enqueue_style( string $handle, string $src = '', array $deps = array(), string $ver = '' ): void {
			$GLOBALS['gp_enqueued_styles'][] = compact( 'handle', 'src', 'deps', 'ver' );
		}
	}

	if ( ! function_exists( 'wp_enqueue_script' ) ) {
		/**
		 * Stub wp_enqueue_script — records calls for assertions.
		 *
		 * @param string   $handle    Handle name.
		 * @param string   $src       Source URL.
		 * @param string[] $deps      Dependencies.
		 * @param string   $ver       Version string.
		 * @param bool     $in_footer Whether to load in footer.
		 * @return void
		 */
		function wp_enqueue_script( string $handle, string $src = '', array $deps = array(), string $ver = '', bool $in_footer = false ): void {
			$GLOBALS['gp_enqueued_scripts'][] = compact( 'handle', 'src', 'deps', 'ver', 'in_footer' );
		}
	}

	if ( ! function_exists( 'wp_localize_script' ) ) {
		/**
		 * Stub wp_localize_script — records calls for assertions.
		 *
		 * @param string              $handle      Handle name.
		 * @param string              $object_name JS object name.
		 * @param array<string,mixed> $data        Localisation data.
		 * @return void
		 */
		function wp_localize_script( string $handle, string $object_name, array $data ): void {
			$GLOBALS['gp_localized_scripts'][] = compact( 'handle', 'object_name', 'data' );
		}
	}

	if ( ! function_exists( 'wp_create_nonce' ) ) {
		/**
		 * Stub wp_create_nonce — returns a deterministic test nonce.
		 *
		 * @param string $action Nonce action.
		 * @return string
		 */
		function wp_create_nonce( string $action ): string {
			return 'test_nonce_' . $action;
		}
	}

	if ( ! function_exists( 'add_menu_page' ) ) {
		/**
		 * Stub add_menu_page — records the call for assertions.
		 *
		 * @param string   $page_title Page title.
		 * @param string   $menu_title Menu title.
		 * @param string   $capability Required capability.
		 * @param string   $menu_slug  Menu slug.
		 * @param callable $callback   Page render callback.
		 * @param string   $icon_url   Icon URL.
		 * @param int      $position   Menu position.
		 * @return string Hook suffix.
		 */
		function add_menu_page( string $page_title, string $menu_title, string $capability, string $menu_slug, callable $callback, string $icon_url = '', int $position = 0 ): string {
			$GLOBALS['gp_menu_pages'][] = compact( 'page_title', 'menu_title', 'capability', 'menu_slug', 'icon_url', 'position' );
			return 'toplevel_page_' . $menu_slug;
		}
	}

	if ( ! function_exists( 'current_user_can' ) ) {
		/**
		 * Stub current_user_can — controlled via $GLOBALS['gp_current_user_can'].
		 *
		 * @param string $capability Capability to check.
		 * @return bool
		 */
		function current_user_can( string $capability ): bool {
			return (bool) ( $GLOBALS['gp_current_user_can'] ?? false );
		}
	}

	if ( ! function_exists( 'wp_delete_file' ) ) {
		/**
		 * Stub wp_delete_file — physically deletes a file.
		 *
		 * @param string $file File path.
		 * @return void
		 */
		function wp_delete_file( string $file ): void {
			if ( file_exists( $file ) ) {
				unlink( $file );
			}
		}
	}

	if ( ! function_exists( 'check_ajax_referer' ) ) {
		/**
		 * Stub check_ajax_referer — always succeeds in tests.
		 *
		 * @param string $action Nonce action.
		 * @param string $query_arg POST key holding the nonce.
		 * @return int|false Nonce tick (1 or 2) or false.
		 */
		function check_ajax_referer( string $action, string $query_arg = '' ): int|false {
			return 1;
		}
	}

	if ( ! function_exists( 'wp_send_json' ) ) {
		/**
		 * Stub wp_send_json — records data and throws to stop execution.
		 *
		 * @param mixed $response Response data.
		 * @param int   $status_code HTTP status (unused in tests).
		 * @return never
		 */
		function wp_send_json( mixed $response, int $status_code = 200 ): never {
			$GLOBALS['gp_json_response'] = $response;
			throw new \RuntimeException( 'wp_send_json called' );
		}
	}

	if ( ! function_exists( 'wp_send_json_error' ) ) {
		/**
		 * Stub wp_send_json_error — records data and throws to stop execution.
		 *
		 * @param mixed $data        Error data.
		 * @param int   $status_code HTTP status (unused in tests).
		 * @return never
		 */
		function wp_send_json_error( mixed $data = null, int $status_code = 0 ): never {
			$GLOBALS['gp_json_response'] = array( 'success' => false, 'data' => $data );
			throw new \RuntimeException( 'wp_send_json_error called: ' . $status_code );
		}
	}

	// Load Daemon then Admin (Admin depends on Daemon).
	if ( ! class_exists( 'GopherPress\\Daemon' ) ) {
		require_once GOPHERPRESS_DIR . 'inc/class-daemon.php';
	}

	if ( ! class_exists( 'GopherPress\\Admin' ) ) {
		require_once GOPHERPRESS_DIR . 'inc/class-admin.php';
	}
}

// ---------------------------------------------------------------------------
// Test class lives in the GopherPress\Tests namespace.
// ---------------------------------------------------------------------------

namespace GopherPress\Tests {

	use GopherPress\Admin;
	use PHPUnit\Framework\TestCase;
	use ReflectionMethod;
	use ReflectionProperty;

	/**
	 * Tests for GopherPress\Admin.
	 */
	final class AdminTest extends TestCase {

		/**
		 * Reset global state and singleton before each test.
		 *
		 * @return void
		 */
		protected function setUp(): void {
			gp_reset_state();

			// Reset Admin singleton.
			$ref = new ReflectionProperty( Admin::class, 'instance' );
			$ref->setAccessible( true );
			$ref->setValue( null, null );

			// Reset enqueue tracking globals.
			$GLOBALS['gp_enqueued_styles']   = array();
			$GLOBALS['gp_enqueued_scripts']  = array();
			$GLOBALS['gp_localized_scripts'] = array();
			$GLOBALS['gp_menu_pages']        = array();
			$GLOBALS['gp_current_user_can']  = false;
		}

		/**
		 * Reset singleton after each test too.
		 *
		 * @return void
		 */
		protected function tearDown(): void {
			$ref = new ReflectionProperty( Admin::class, 'instance' );
			$ref->setAccessible( true );
			$ref->setValue( null, null );
		}

		// =========================================================================
		// Singleton
		// =========================================================================

		/**
		 * instance() returns an Admin object.
		 *
		 * @return void
		 */
		public function test_instance_returns_admin(): void {
			$this->assertInstanceOf( Admin::class, Admin::instance() );
		}

		/**
		 * instance() returns the same object on repeated calls (singleton).
		 *
		 * @return void
		 */
		public function test_instance_is_singleton(): void {
			$a = Admin::instance();
			$b = Admin::instance();
			$this->assertSame( $a, $b );
		}

		// =========================================================================
		// format_uptime() — accessed via reflection because it is private
		// =========================================================================

		/**
		 * Helper that invokes the private format_uptime() method.
		 *
		 * @param int $seconds Input seconds.
		 * @return string
		 */
		private function call_format_uptime( int $seconds ): string {
			$method = new ReflectionMethod( Admin::class, 'format_uptime' );
			$method->setAccessible( true );
			return $method->invoke( Admin::instance(), $seconds );
		}

		/**
		 * 0 seconds formats as "0s".
		 *
		 * @return void
		 */
		public function test_format_uptime_zero_seconds(): void {
			$this->assertSame( '0s', $this->call_format_uptime( 0 ) );
		}

		/**
		 * 1 second formats as "1s".
		 *
		 * @return void
		 */
		public function test_format_uptime_one_second(): void {
			$this->assertSame( '1s', $this->call_format_uptime( 1 ) );
		}

		/**
		 * 59 seconds formats as "59s" (no minutes part shown).
		 *
		 * @return void
		 */
		public function test_format_uptime_59_seconds(): void {
			$this->assertSame( '59s', $this->call_format_uptime( 59 ) );
		}

		/**
		 * 60 seconds formats as "1m 0s".
		 *
		 * @return void
		 */
		public function test_format_uptime_60_seconds(): void {
			$this->assertSame( '1m 0s', $this->call_format_uptime( 60 ) );
		}

		/**
		 * 61 seconds formats as "1m 1s".
		 *
		 * @return void
		 */
		public function test_format_uptime_61_seconds(): void {
			$this->assertSame( '1m 1s', $this->call_format_uptime( 61 ) );
		}

		/**
		 * 119 seconds formats as "1m 59s".
		 *
		 * @return void
		 */
		public function test_format_uptime_119_seconds(): void {
			$this->assertSame( '1m 59s', $this->call_format_uptime( 119 ) );
		}

		/**
		 * 3600 seconds (exactly 1 hour) formats as "1h 0m 0s".
		 *
		 * @return void
		 */
		public function test_format_uptime_one_hour(): void {
			$this->assertSame( '1h 0m 0s', $this->call_format_uptime( 3600 ) );
		}

		/**
		 * 3661 seconds formats as "1h 1m 1s".
		 *
		 * @return void
		 */
		public function test_format_uptime_3661_seconds(): void {
			$this->assertSame( '1h 1m 1s', $this->call_format_uptime( 3661 ) );
		}

		/**
		 * 7322 seconds (2h 2m 2s) formats correctly.
		 *
		 * @return void
		 */
		public function test_format_uptime_7322_seconds(): void {
			$this->assertSame( '2h 2m 2s', $this->call_format_uptime( 7322 ) );
		}

		/**
		 * Large value: 90061 seconds = 25h 1m 1s.
		 *
		 * @return void
		 */
		public function test_format_uptime_large_value(): void {
			// 25 * 3600 + 1 * 60 + 1 = 90061.
			$this->assertSame( '25h 1m 1s', $this->call_format_uptime( 90061 ) );
		}

		// =========================================================================
		// enqueue_assets() hook guard
		// =========================================================================

		/**
		 * enqueue_assets() does nothing when given a hook other than the GopherPress page.
		 *
		 * @return void
		 */
		public function test_enqueue_assets_skips_wrong_hook(): void {
			Admin::instance()->enqueue_assets( 'edit.php' );

			$this->assertEmpty( $GLOBALS['gp_enqueued_styles'], 'No styles should be enqueued for wrong hook' );
			$this->assertEmpty( $GLOBALS['gp_enqueued_scripts'], 'No scripts should be enqueued for wrong hook' );
		}

		/**
		 * enqueue_assets() does nothing when hook is an empty string.
		 *
		 * @return void
		 */
		public function test_enqueue_assets_skips_empty_hook(): void {
			Admin::instance()->enqueue_assets( '' );

			$this->assertEmpty( $GLOBALS['gp_enqueued_styles'] );
			$this->assertEmpty( $GLOBALS['gp_enqueued_scripts'] );
		}

		/**
		 * enqueue_assets() does nothing when hook is dashboard.
		 *
		 * @return void
		 */
		public function test_enqueue_assets_skips_dashboard_hook(): void {
			Admin::instance()->enqueue_assets( 'index.php' );

			$this->assertEmpty( $GLOBALS['gp_enqueued_styles'] );
			$this->assertEmpty( $GLOBALS['gp_enqueued_scripts'] );
		}

		/**
		 * enqueue_assets() enqueues the admin stylesheet on the correct hook.
		 *
		 * @return void
		 */
		public function test_enqueue_assets_enqueues_style_on_correct_hook(): void {
			Admin::instance()->enqueue_assets( 'toplevel_page_gopherpress' );

			$this->assertNotEmpty( $GLOBALS['gp_enqueued_styles'], 'Expected admin CSS to be enqueued' );
			$handles = array_column( $GLOBALS['gp_enqueued_styles'], 'handle' );
			$this->assertContains( 'gopherpress-admin', $handles );
		}

		/**
		 * enqueue_assets() enqueues the admin script on the correct hook.
		 *
		 * @return void
		 */
		public function test_enqueue_assets_enqueues_script_on_correct_hook(): void {
			Admin::instance()->enqueue_assets( 'toplevel_page_gopherpress' );

			$this->assertNotEmpty( $GLOBALS['gp_enqueued_scripts'], 'Expected admin JS to be enqueued' );
			$handles = array_column( $GLOBALS['gp_enqueued_scripts'], 'handle' );
			$this->assertContains( 'gopherpress-admin', $handles );
		}

		/**
		 * enqueue_assets() localizes the script with required data keys on the correct hook.
		 *
		 * @return void
		 */
		public function test_enqueue_assets_localizes_script_with_required_keys(): void {
			Admin::instance()->enqueue_assets( 'toplevel_page_gopherpress' );

			$this->assertNotEmpty( $GLOBALS['gp_localized_scripts'], 'Expected localize_script to be called' );
			$localized = $GLOBALS['gp_localized_scripts'][0];
			$this->assertSame( 'gopherpress-admin', $localized['handle'] );
			$this->assertSame( 'gopherpress', $localized['object_name'] );
			$this->assertArrayHasKey( 'ajax_url', $localized['data'] );
			$this->assertArrayHasKey( 'nonce', $localized['data'] );
			$this->assertArrayHasKey( 'http_url', $localized['data'] );
			$this->assertArrayHasKey( 'strings', $localized['data'] );
		}

		/**
		 * enqueue_assets() does not localize the script when called with the wrong hook.
		 *
		 * @return void
		 */
		public function test_enqueue_assets_does_not_localize_on_wrong_hook(): void {
			Admin::instance()->enqueue_assets( 'plugins.php' );

			$this->assertEmpty( $GLOBALS['gp_localized_scripts'] );
		}

		// =========================================================================
		// register_menu()
		// =========================================================================

		/**
		 * register_menu() calls add_menu_page with the gopherpress slug.
		 *
		 * @return void
		 */
		public function test_register_menu_registers_gopherpress_page(): void {
			Admin::instance()->register_menu();

			$this->assertNotEmpty( $GLOBALS['gp_menu_pages'], 'Expected add_menu_page to be called' );
			$slugs = array_column( $GLOBALS['gp_menu_pages'], 'menu_slug' );
			$this->assertContains( 'gopherpress', $slugs );
		}

		/**
		 * register_menu() registers the page with manage_options capability.
		 *
		 * @return void
		 */
		public function test_register_menu_requires_manage_options_capability(): void {
			Admin::instance()->register_menu();

			$caps = array_column( $GLOBALS['gp_menu_pages'], 'capability' );
			$this->assertContains( 'manage_options', $caps );
		}

		// =========================================================================
		// AJAX handlers
		// =========================================================================

		/**
		 * Helper: invoke an AJAX method and capture the JSON response.
		 *
		 * Because wp_send_json() throws to stop execution, we catch the exception
		 * and return whatever was stored in $GLOBALS['gp_json_response'].
		 *
		 * @param string  $method  Public method name on Admin.
		 * @param mixed[] $post    Optional $_POST entries to set.
		 * @return mixed Captured JSON response data.
		 */
		private function call_ajax( string $method, array $post = array() ): mixed {
			$GLOBALS['gp_json_response'] = null;
			$GLOBALS['gp_current_user_can'] = true;
			$_POST = $post;

			try {
				Admin::instance()->$method();
			} catch ( \RuntimeException $e ) {
				// Expected — wp_send_json stub throws to halt execution.
			}

			return $GLOBALS['gp_json_response'];
		}

		/**
		 * ajax_status() returns a response array with a 'running' key.
		 *
		 * @return void
		 */
		public function test_ajax_status_returns_running_key(): void {
			$response = $this->call_ajax( 'ajax_status' );
			$this->assertIsArray( $response );
			$this->assertArrayHasKey( 'running', $response );
		}

		/**
		 * ajax_save_port() returns success for a valid port (1024–65535).
		 *
		 * @return void
		 */
		public function test_ajax_save_port_valid_port_returns_success(): void {
			$response = $this->call_ajax( 'ajax_save_port', array( 'port' => '8080' ) );
			$this->assertIsArray( $response );
			$this->assertTrue( $response['success'] );
			$this->assertSame( 8080, $response['port'] );
		}

		/**
		 * ajax_save_port() returns failure for port 0 (out of range).
		 *
		 * @return void
		 */
		public function test_ajax_save_port_invalid_port_returns_failure(): void {
			$response = $this->call_ajax( 'ajax_save_port', array( 'port' => '80' ) );
			$this->assertIsArray( $response );
			$this->assertFalse( $response['success'] );
			$this->assertStringContainsString( 'Invalid port', $response['message'] );
		}

		/**
		 * ajax_save_port() returns failure when port is missing from POST.
		 *
		 * @return void
		 */
		public function test_ajax_save_port_missing_port_returns_failure(): void {
			$response = $this->call_ajax( 'ajax_save_port', array() );
			$this->assertIsArray( $response );
			$this->assertFalse( $response['success'] );
		}

		/**
		 * ajax_save_wrap_width() returns success for a valid positive integer.
		 *
		 * @return void
		 */
		public function test_ajax_save_wrap_width_valid_returns_success(): void {
			$response = $this->call_ajax( 'ajax_save_wrap_width', array( 'width' => '76' ) );
			$this->assertIsArray( $response );
			$this->assertTrue( $response['success'] );
			$this->assertSame( 76, $response['width'] );
		}

		/**
		 * ajax_save_wrap_width() persists the value to the option.
		 *
		 * @return void
		 */
		public function test_ajax_save_wrap_width_persists_option(): void {
			$this->call_ajax( 'ajax_save_wrap_width', array( 'width' => '80' ) );
			$this->assertSame( 80, (int) ( $GLOBALS['gp_options']['gopherpress_wrap_width'] ?? null ) );
		}

		/**
		 * ajax_save_wrap_width() returns failure for zero.
		 *
		 * @return void
		 */
		public function test_ajax_save_wrap_width_zero_returns_failure(): void {
			$response = $this->call_ajax( 'ajax_save_wrap_width', array( 'width' => '0' ) );
			$this->assertIsArray( $response );
			$this->assertFalse( $response['success'] );
			$this->assertStringContainsString( 'Invalid', $response['message'] );
		}

		/**
		 * ajax_save_wrap_width() returns failure when width is absent from POST.
		 *
		 * @return void
		 */
		public function test_ajax_save_wrap_width_missing_returns_failure(): void {
			$response = $this->call_ajax( 'ajax_save_wrap_width', array() );
			$this->assertIsArray( $response );
			$this->assertFalse( $response['success'] );
		}

		/**
		 * verify_request() sends a 403 error when user lacks manage_options.
		 *
		 * @return void
		 */
		public function test_verify_request_rejects_unauthorized_user(): void {
			$GLOBALS['gp_json_response'] = null;
			$GLOBALS['gp_current_user_can'] = false;

			try {
				Admin::instance()->ajax_status();
			} catch ( \RuntimeException $e ) {
				// Expected from wp_send_json_error.
			}

			$response = $GLOBALS['gp_json_response'];
			$this->assertIsArray( $response );
			$this->assertFalse( $response['success'] );
		}

		// =========================================================================
		// get_banner() — accessible via reflection
		// =========================================================================

		/**
		 * get_banner() returns a non-empty string containing site name text.
		 *
		 * @return void
		 */
		public function test_get_banner_returns_non_empty_string(): void {
			$method = new ReflectionMethod( Admin::class, 'get_banner' );
			$method->setAccessible( true );
			$banner = $method->invoke( Admin::instance() );

			$this->assertIsString( $banner );
			$this->assertNotEmpty( $banner );
			// The banner wraps the site name rendered via Figlet.
			$this->assertStringContainsString( "\n", $banner );
		}
	}
}
