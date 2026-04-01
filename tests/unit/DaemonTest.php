<?php
/**
 * Unit tests for GopherPress\Daemon.
 *
 * Covers: singleton, port validation, get_port, get_status shape,
 * and the log-tail helper via filesystem fixtures.
 *
 * No live WordPress stack is required — all WP functions are stubbed in
 * tests/bootstrap.php.
 *
 * @package GopherPress\Tests
 */

declare(strict_types=1);

// ---------------------------------------------------------------------------
// Global-namespace stubs required by Daemon (outside the test namespace so
// the function lives in \, matching what the plugin source expects).
// ---------------------------------------------------------------------------

namespace {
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

	// Load Daemon class (not loaded in bootstrap, which only loads Content/Figlet/Aalib).
	if ( ! class_exists( 'GopherPress\\Daemon' ) ) {
		require_once GOPHERPRESS_DIR . 'inc/class-daemon.php';
	}
}

// ---------------------------------------------------------------------------
// Test class lives in the GopherPress\Tests namespace.
// ---------------------------------------------------------------------------

namespace GopherPress\Tests {

	use GopherPress\Daemon;
	use PHPUnit\Framework\TestCase;
	use ReflectionProperty;

	/**
	 * Tests for GopherPress\Daemon.
	 */
	final class DaemonTest extends TestCase {

		/**
		 * Reset global state and singleton before each test.
		 *
		 * @return void
		 */
		protected function setUp(): void {
			gp_reset_state();

			// Reset Daemon singleton.
			$ref = new ReflectionProperty( Daemon::class, 'instance' );
			$ref->setAccessible( true );
			$ref->setValue( null, null );

			// Ensure the upload dir exists.
			if ( ! is_dir( GOPHERPRESS_UPLOAD_DIR ) ) {
				mkdir( GOPHERPRESS_UPLOAD_DIR, 0777, true );
			}

			// Clean up any stale PID or log files.
			if ( file_exists( GOPHERPRESS_PID_FILE ) ) {
				unlink( GOPHERPRESS_PID_FILE );
			}
			if ( file_exists( GOPHERPRESS_LOG_FILE ) ) {
				unlink( GOPHERPRESS_LOG_FILE );
			}
		}

		/**
		 * Clean up fixtures after each test.
		 *
		 * @return void
		 */
		protected function tearDown(): void {
			if ( file_exists( GOPHERPRESS_PID_FILE ) ) {
				unlink( GOPHERPRESS_PID_FILE );
			}
			if ( file_exists( GOPHERPRESS_LOG_FILE ) ) {
				unlink( GOPHERPRESS_LOG_FILE );
			}

			// Reset singleton so the next test starts clean.
			$ref = new ReflectionProperty( Daemon::class, 'instance' );
			$ref->setAccessible( true );
			$ref->setValue( null, null );
		}

		// =========================================================================
		// Singleton
		// =========================================================================

		/**
		 * instance() returns a Daemon object.
		 *
		 * @return void
		 */
		public function test_instance_returns_daemon(): void {
			$this->assertInstanceOf( Daemon::class, Daemon::instance() );
		}

		/**
		 * instance() returns the same object on repeated calls (singleton).
		 *
		 * @return void
		 */
		public function test_instance_is_singleton(): void {
			$a = Daemon::instance();
			$b = Daemon::instance();
			$this->assertSame( $a, $b );
		}

		// =========================================================================
		// Port management
		// =========================================================================

		/**
		 * get_port() returns the default port from options when none is set.
		 *
		 * @return void
		 */
		public function test_get_port_returns_default(): void {
			$this->assertSame( GOPHERPRESS_DEFAULT_PORT, Daemon::instance()->get_port() );
		}

		/**
		 * set_port() accepts a valid port in the 1024–65535 range and returns true.
		 *
		 * @return void
		 */
		public function test_set_port_accepts_valid_port(): void {
			$this->assertTrue( Daemon::instance()->set_port( 8080 ) );
		}

		/**
		 * set_port() persists the port so get_port() reflects it.
		 *
		 * @return void
		 */
		public function test_set_port_persisted_via_get_port(): void {
			Daemon::instance()->set_port( 9999 );
			$this->assertSame( 9999, Daemon::instance()->get_port() );
		}

		/**
		 * set_port() accepts the minimum boundary value 1024.
		 *
		 * @return void
		 */
		public function test_set_port_accepts_min_boundary(): void {
			$this->assertTrue( Daemon::instance()->set_port( 1024 ) );
		}

		/**
		 * set_port() accepts the maximum boundary value 65535.
		 *
		 * @return void
		 */
		public function test_set_port_accepts_max_boundary(): void {
			$this->assertTrue( Daemon::instance()->set_port( 65535 ) );
		}

		/**
		 * set_port() rejects port numbers below the minimum (1023).
		 *
		 * @return void
		 */
		public function test_set_port_rejects_below_min(): void {
			$this->assertFalse( Daemon::instance()->set_port( 1023 ) );
		}

		/**
		 * set_port() rejects port 0.
		 *
		 * @return void
		 */
		public function test_set_port_rejects_zero(): void {
			$this->assertFalse( Daemon::instance()->set_port( 0 ) );
		}

		/**
		 * set_port() rejects negative port numbers.
		 *
		 * @return void
		 */
		public function test_set_port_rejects_negative(): void {
			$this->assertFalse( Daemon::instance()->set_port( -1 ) );
		}

		/**
		 * set_port() rejects port numbers above the maximum (65536).
		 *
		 * @return void
		 */
		public function test_set_port_rejects_above_max(): void {
			$this->assertFalse( Daemon::instance()->set_port( 65536 ) );
		}

		/**
		 * set_port() does not change the stored port on rejection.
		 *
		 * @return void
		 */
		public function test_set_port_rejection_does_not_change_stored_port(): void {
			Daemon::instance()->set_port( 7070 );
			Daemon::instance()->set_port( 1 ); // Invalid — should be rejected.
			$this->assertSame( 7070, Daemon::instance()->get_port() );
		}

		// =========================================================================
		// get_status() shape
		// =========================================================================

		/**
		 * get_status() returns an array with all expected keys.
		 *
		 * @return void
		 */
		public function test_get_status_has_required_keys(): void {
			$status = Daemon::instance()->get_status();

			$this->assertArrayHasKey( 'running', $status );
			$this->assertArrayHasKey( 'pid', $status );
			$this->assertArrayHasKey( 'port', $status );
			$this->assertArrayHasKey( 'uptime', $status );
			$this->assertArrayHasKey( 'log_tail', $status );
			$this->assertArrayHasKey( 'url', $status );
		}

		/**
		 * When no PID file exists, get_status() reports not running.
		 *
		 * @return void
		 */
		public function test_get_status_not_running_when_no_pid_file(): void {
			$status = Daemon::instance()->get_status();
			$this->assertFalse( $status['running'] );
		}

		/**
		 * When not running, uptime is 0.
		 *
		 * @return void
		 */
		public function test_get_status_uptime_zero_when_not_running(): void {
			$status = Daemon::instance()->get_status();
			$this->assertSame( 0, $status['uptime'] );
		}

		/**
		 * get_status() includes the configured port in the returned array.
		 *
		 * @return void
		 */
		public function test_get_status_port_matches_configured_port(): void {
			Daemon::instance()->set_port( 8888 );
			$status = Daemon::instance()->get_status();
			$this->assertSame( 8888, $status['port'] );
		}

		/**
		 * get_status() includes a gopher:// URL built from the site host and port.
		 *
		 * @return void
		 */
		public function test_get_status_url_contains_gopher_scheme(): void {
			$status = Daemon::instance()->get_status();
			$this->assertStringStartsWith( 'gopher://', $status['url'] );
		}

		/**
		 * get_status() url contains the configured port number.
		 *
		 * @return void
		 */
		public function test_get_status_url_contains_port(): void {
			Daemon::instance()->set_port( 7171 );
			$status = Daemon::instance()->get_status();
			$this->assertStringContainsString( '7171', $status['url'] );
		}

		/**
		 * When no PID file exists, pid is 0.
		 *
		 * @return void
		 */
		public function test_get_status_pid_zero_when_not_running(): void {
			$status = Daemon::instance()->get_status();
			$this->assertSame( 0, $status['pid'] );
		}

		// =========================================================================
		// Log tail
		// =========================================================================

		/**
		 * get_status() returns an empty log_tail when no log file exists.
		 *
		 * @return void
		 */
		public function test_get_status_log_tail_empty_when_no_log_file(): void {
			$status = Daemon::instance()->get_status();
			$this->assertSame( '', $status['log_tail'] );
		}

		/**
		 * get_status() returns log content when the log file exists.
		 *
		 * @return void
		 */
		public function test_get_status_log_tail_returns_content(): void {
			file_put_contents( GOPHERPRESS_LOG_FILE, "line1\nline2\nline3\n" );
			$status = Daemon::instance()->get_status();
			$this->assertStringContainsString( 'line1', $status['log_tail'] );
		}

		/**
		 * get_status() returns only the last 20 lines when log is very long.
		 *
		 * @return void
		 */
		public function test_get_status_log_tail_truncates_to_20_lines(): void {
			$lines = array();
			for ( $i = 1; $i <= 30; $i++ ) {
				$lines[] = "log line $i";
			}
			file_put_contents( GOPHERPRESS_LOG_FILE, implode( "\n", $lines ) . "\n" );

			$status = Daemon::instance()->get_status();

			// Should contain line 30 (last line) but not line 1 (first, outside tail window).
			$this->assertStringContainsString( 'log line 30', $status['log_tail'] );
			$this->assertStringNotContainsString( 'log line 1' . "\n", "\n" . $status['log_tail'] . "\n" );
		}

		// =========================================================================
		// is_running() with no PID file
		// =========================================================================

		/**
		 * is_running() returns false when no PID file exists.
		 *
		 * @return void
		 */
		public function test_is_running_false_when_no_pid_file(): void {
			$this->assertFalse( Daemon::instance()->is_running() );
		}
	}
}
