<?php
/**
 * GopherPress polyfills.
 *
 * Functions backported from newer WordPress versions or missing from the
 * current install. Each definition is guarded by function_exists() so it
 * is never redefined once the real implementation is present.
 *
 * @package GopherPress
 */

declare(strict_types=1);

if ( ! function_exists( 'wp_cache_get_salted' ) ) {
	/**
	 * Retrieves cached data if it exists and its salt matches.
	 *
	 * Backport of WordPress 6.9's wp_cache_get_salted().
	 *
	 * @since 6.9.0
	 *
	 * @param string       $cache_key The cache key used for storage and retrieval.
	 * @param string       $group     The cache group used for organizing data.
	 * @param string|array $salt      Salt string, or array of salts joined with ':'.
	 * @return mixed The cached data if valid, or false if missing or stale.
	 */
	function wp_cache_get_salted( string $cache_key, string $group, string|array $salt ): mixed { // phpcs:ignore Emrikol.PHP.DiscouragedMixedType.MixedReturnType -- cache getters inherently return mixed.
		$salt  = is_array( $salt ) ? implode( ':', $salt ) : $salt;
		$cache = wp_cache_get( $cache_key, $group );

		if ( ! is_array( $cache ) || ! isset( $cache['salt'], $cache['data'] ) || $salt !== $cache['salt'] ) {
			return false;
		}

		return $cache['data'];
	}
}

if ( ! function_exists( 'wp_cache_set_salted' ) ) {
	/**
	 * Stores data in the cache with a salt for later validity checking.
	 *
	 * Backport of WordPress 6.9's wp_cache_set_salted().
	 *
	 * @since 6.9.0
	 *
	 * @param string       $cache_key The cache key under which to store the data.
	 * @param mixed        $data      The data to be cached.
	 * @param string       $group     The cache group to which the data belongs.
	 * @param string|array $salt      Salt string, or array of salts joined with ':'.
	 * @param int          $expire    Optional. TTL in seconds. Default 0 (no expiry).
	 * @return bool True on success, false on failure.
	 */
	function wp_cache_set_salted( string $cache_key, mixed $data, string $group, string|array $salt, int $expire = 0 ): bool { // phpcs:ignore Emrikol.PHP.DiscouragedMixedType.MixedParameterType -- cache functions inherently accept mixed data.
		$salt = is_array( $salt ) ? implode( ':', $salt ) : $salt;
		return wp_cache_set(
			$cache_key,
			array(
				'data' => $data,
				'salt' => $salt,
			),
			$group,
			$expire
		);
	}
}
