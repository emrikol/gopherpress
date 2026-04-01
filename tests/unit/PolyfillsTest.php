<?php
/**
 * Unit tests for inc/polyfills.php.
 *
 * Covers: wp_cache_get_salted() and wp_cache_set_salted() polyfills.
 *
 * Runs in a separate process so the function-existence guards fire cleanly
 * against the stubs defined below without interfering with other tests.
 *
 * @package GopherPress\Tests
 */

declare(strict_types=1);

namespace GopherPress\Tests;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the wp_cache_get_salted() and wp_cache_set_salted() polyfills.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
final class PolyfillsTest extends TestCase {

	// =========================================================================
	// Helpers — a tiny in-process object cache store shared by both stubs.
	// =========================================================================

	/**
	 * Loads polyfills.php with in-process wp_cache_* stubs if needed.
	 *
	 * Because each test runs in its own process (see annotation above), we
	 * can safely define stub functions and include polyfills.php here.
	 *
	 * @return void
	 */
	private function load_polyfills(): void {
		if ( ! defined( 'ABSPATH' ) ) {
			define( 'ABSPATH', sys_get_temp_dir() . '/' );
		}

		$GLOBALS['gp_object_cache'] = array();

		if ( ! function_exists( 'wp_cache_get' ) ) {
			// phpcs:ignore -- test helper.
			eval( '
			function wp_cache_get( string $key, string $group = "", bool $force = false, ?bool &$found = null ): mixed {
				$found = isset( $GLOBALS["gp_object_cache"][$group][$key] );
				return $found ? $GLOBALS["gp_object_cache"][$group][$key] : false;
			}
			' );
		}

		if ( ! function_exists( 'wp_cache_set' ) ) {
			// phpcs:ignore -- test helper.
			eval( '
			function wp_cache_set( string $key, mixed $data, string $group = "", int $expire = 0 ): bool {
				$GLOBALS["gp_object_cache"][$group][$key] = $data;
				return true;
			}
			' );
		}

		require_once dirname( __DIR__, 2 ) . '/inc/polyfills.php';
	}

	// =========================================================================
	// wp_cache_get_salted() tests
	// =========================================================================

	/**
	 * The polyfill is defined after loading polyfills.php.
	 *
	 * @return void
	 */
	public function test_wp_cache_get_salted_is_defined(): void {
		$this->load_polyfills();
		$this->assertTrue( function_exists( 'wp_cache_get_salted' ) );
	}

	/**
	 * wp_cache_set_salted() is defined after loading polyfills.php.
	 *
	 * @return void
	 */
	public function test_wp_cache_set_salted_is_defined(): void {
		$this->load_polyfills();
		$this->assertTrue( function_exists( 'wp_cache_set_salted' ) );
	}

	/**
	 * wp_cache_get_salted() returns false when the cache is empty.
	 *
	 * @return void
	 */
	public function test_get_salted_returns_false_on_cache_miss(): void {
		$this->load_polyfills();

		$result = wp_cache_get_salted( 'mykey', 'mygroup', 'salt' );
		$this->assertFalse( $result );
	}

	/**
	 * wp_cache_get_salted() returns the stored data when key and salt match.
	 *
	 * @return void
	 */
	public function test_get_salted_returns_data_on_hit(): void {
		$this->load_polyfills();

		// Store a salted entry manually in the format the polyfill expects.
		$GLOBALS['gp_object_cache']['grp']['k'] = array(
			'data' => 'hello',
			'salt' => 'abc',
		);

		$result = wp_cache_get_salted( 'k', 'grp', 'abc' );
		$this->assertSame( 'hello', $result );
	}

	/**
	 * wp_cache_get_salted() returns false when the salt does not match.
	 *
	 * @return void
	 */
	public function test_get_salted_returns_false_on_salt_mismatch(): void {
		$this->load_polyfills();

		$GLOBALS['gp_object_cache']['grp']['k'] = array(
			'data' => 'value',
			'salt' => 'correct-salt',
		);

		$result = wp_cache_get_salted( 'k', 'grp', 'wrong-salt' );
		$this->assertFalse( $result );
	}

	/**
	 * wp_cache_get_salted() returns false when the cached value is not the
	 * expected envelope (e.g. a plain scalar stored by something else).
	 *
	 * @return void
	 */
	public function test_get_salted_returns_false_for_non_envelope_cache(): void {
		$this->load_polyfills();

		$GLOBALS['gp_object_cache']['grp']['k'] = 'plain-string';

		$result = wp_cache_get_salted( 'k', 'grp', 'any-salt' );
		$this->assertFalse( $result );
	}

	/**
	 * wp_cache_get_salted() joins array salts with ':'.
	 *
	 * @return void
	 */
	public function test_get_salted_joins_array_salt(): void {
		$this->load_polyfills();

		// The polyfill joins array salts with ':'.
		$GLOBALS['gp_object_cache']['g']['k'] = array(
			'data' => 'array-salted',
			'salt' => 'a:b:c',
		);

		$result = wp_cache_get_salted( 'k', 'g', array( 'a', 'b', 'c' ) );
		$this->assertSame( 'array-salted', $result );
	}

	// =========================================================================
	// wp_cache_set_salted() tests
	// =========================================================================

	/**
	 * wp_cache_set_salted() returns true on success.
	 *
	 * @return void
	 */
	public function test_set_salted_returns_true(): void {
		$this->load_polyfills();

		$result = wp_cache_set_salted( 'k', 'v', 'g', 'salt' );
		$this->assertTrue( $result );
	}

	/**
	 * wp_cache_set_salted() stores an envelope with 'data' and 'salt' keys.
	 *
	 * @return void
	 */
	public function test_set_salted_stores_envelope(): void {
		$this->load_polyfills();

		wp_cache_set_salted( 'k', 'myval', 'grp', 'mysalt' );

		$stored = $GLOBALS['gp_object_cache']['grp']['k'] ?? null;
		$this->assertIsArray( $stored );
		$this->assertArrayHasKey( 'data', $stored );
		$this->assertArrayHasKey( 'salt', $stored );
		$this->assertSame( 'myval', $stored['data'] );
		$this->assertSame( 'mysalt', $stored['salt'] );
	}

	/**
	 * wp_cache_set_salted() then wp_cache_get_salted() round-trip works.
	 *
	 * @return void
	 */
	public function test_set_then_get_salted_round_trip(): void {
		$this->load_polyfills();

		wp_cache_set_salted( 'key', 'payload', 'group', 'secret' );
		$retrieved = wp_cache_get_salted( 'key', 'group', 'secret' );

		$this->assertSame( 'payload', $retrieved );
	}

	/**
	 * Round-trip fails (returns false) when the wrong salt is used to retrieve.
	 *
	 * @return void
	 */
	public function test_round_trip_fails_with_wrong_salt(): void {
		$this->load_polyfills();

		wp_cache_set_salted( 'key', 'payload', 'group', 'right-salt' );
		$retrieved = wp_cache_get_salted( 'key', 'group', 'wrong-salt' );

		$this->assertFalse( $retrieved );
	}

	/**
	 * wp_cache_set_salted() joins array salts with ':'.
	 *
	 * @return void
	 */
	public function test_set_salted_joins_array_salt(): void {
		$this->load_polyfills();

		wp_cache_set_salted( 'k', 'data', 'g', array( 'x', 'y' ) );

		$stored = $GLOBALS['gp_object_cache']['g']['k'] ?? null;
		$this->assertIsArray( $stored );
		$this->assertSame( 'x:y', $stored['salt'] );
	}

	/**
	 * wp_cache_set_salted() with an array salt round-trips with an array salt in get.
	 *
	 * @return void
	 */
	public function test_array_salt_round_trip(): void {
		$this->load_polyfills();

		wp_cache_set_salted( 'k', 'v', 'g', array( 'p', 'q' ) );
		$result = wp_cache_get_salted( 'k', 'g', array( 'p', 'q' ) );

		$this->assertSame( 'v', $result );
	}

	/**
	 * wp_cache_set_salted() can cache various data types, not just strings.
	 *
	 * @return void
	 */
	public function test_set_salted_caches_array_data(): void {
		$this->load_polyfills();

		$data = array( 'foo' => 'bar', 'baz' => 42 );
		wp_cache_set_salted( 'k', $data, 'g', 's' );
		$retrieved = wp_cache_get_salted( 'k', 'g', 's' );

		$this->assertSame( $data, $retrieved );
	}
}
