#!/usr/bin/env php
<?php
/**
 * GopherPress standalone socket server.
 *
 * Runs as a PHP CLI subprocess, completely outside the web server. Never
 * included via a web request — only executed by GopherPress\Daemon::start().
 *
 * Bootstrap sequence:
 *   1. Parse --port=N from CLI args
 *   2. Walk up directory tree to find wp-load.php
 *   3. Bootstrap WordPress
 *   4. Double-fork to daemonize (writes PID AFTER binding the socket)
 *   5. Enter stream_select() accept loop
 *
 * @package GopherPress
 */

declare(strict_types=1);

// This file must only run from the CLI.
if ( 'cli' !== PHP_SAPI ) {
	header( 'HTTP/1.0 403 Forbidden' );
	exit( 1 );
}

/*
 * ---------------------------------------------------------------------------
 * 1. Parse CLI arguments
 * ---------------------------------------------------------------------------
 */

$opts = getopt( '', array( 'port:' ) );
$port = isset( $opts['port'] ) ? (int) $opts['port'] : 7070;

if ( $port < 1024 || $port > 65535 ) {
	fwrite( STDERR, "GopherPress: invalid port {$port}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	exit( 1 );
}

/**
 * ---------------------------------------------------------------------------
 * 2. Locate wp-load.php
 * ---------------------------------------------------------------------------
 */

/**
 * Walks up from a starting directory until wp-load.php is found.
 *
 * @param string $start_dir Absolute path to start from.
 * @return string|false Absolute path to wp-load.php, or false if not found.
 */
function gopherpress_find_wp_load( string $start_dir ): string|false {
	$dir = (string) realpath( $start_dir );
	while ( true ) {
		$candidate = $dir . '/wp-load.php';
		if ( file_exists( $candidate ) ) {
			return $candidate;
		}
		$parent = dirname( $dir );
		if ( $parent === $dir ) {
			// Reached the filesystem root.
			break;
		}
		$dir = $parent;
	}
	return false;
}

$wp_load = gopherpress_find_wp_load( __DIR__ );
if ( false === $wp_load ) {
	fwrite( STDERR, "GopherPress: cannot locate wp-load.php\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	exit( 1 );
}

/*
 * ---------------------------------------------------------------------------
 * 3. Bootstrap WordPress
 * ---------------------------------------------------------------------------
 */

// Minimal $_SERVER setup so WordPress URL functions work in CLI context.
$_SERVER['HTTP_HOST']      = 'localhost';
$_SERVER['REQUEST_URI']    = '/';
$_SERVER['REQUEST_METHOD'] = 'GET';

define( 'SHORTINIT', false ); // Full WordPress load.

require $wp_load;

// Load plugin classes (wp-load.php does not load plugins in CLI).
$plugin_dir = dirname( __DIR__ );
require_once $plugin_dir . '/inc/polyfills.php';
require_once $plugin_dir . '/inc/class-aalib.php';
require_once $plugin_dir . '/inc/class-content.php';

// Resolve runtime constants that depend on wp_upload_dir().
if ( ! defined( 'GOPHERPRESS_UPLOAD_DIR' ) ) {
	$upload        = wp_upload_dir();
	$gp_upload_dir = trailingslashit( $upload['basedir'] ) . 'gopherpress';
	define( 'GOPHERPRESS_UPLOAD_DIR', $gp_upload_dir );
	define( 'GOPHERPRESS_PID_FILE', $gp_upload_dir . '/gopherpress.pid' );
	define( 'GOPHERPRESS_LOG_FILE', $gp_upload_dir . '/gopherpress.log' );
}

if ( ! defined( 'GOPHERPRESS_DEFAULT_PORT' ) ) {
	define( 'GOPHERPRESS_DEFAULT_PORT', 7070 );
}

wp_mkdir_p( GOPHERPRESS_UPLOAD_DIR );

gopherpress_log( "Bootstrapped WordPress. Binding to port {$port}..." );

/*
 * ---------------------------------------------------------------------------
 * 4. Bind socket BEFORE daemonizing (PID written after socket is listening)
 * ---------------------------------------------------------------------------
 */

$errno  = 0;
$errstr = '';
$server = @stream_socket_server( // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	"tcp://0.0.0.0:{$port}",
	$errno,
	$errstr,
	STREAM_SERVER_BIND | STREAM_SERVER_LISTEN
);

if ( ! is_resource( $server ) ) {
	gopherpress_log( "FATAL: Cannot bind to port {$port}: {$errstr} ({$errno})" );
	fwrite( STDERR, "GopherPress: cannot bind to port {$port}: {$errstr} ({$errno})\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	exit( 1 );
}

stream_set_blocking( $server, false );

gopherpress_log( 'Socket bound. Daemonizing...' );

/*
 * ---------------------------------------------------------------------------
 * 5. Daemonize — double-fork pattern
 * ---------------------------------------------------------------------------
 */

gopherpress_daemonize();

/*
 * Write PID now that we are daemonized AND the socket is already listening.
 * This prevents the race condition where the admin sees "running" before
 * the socket is actually accepting connections.
 */
file_put_contents( GOPHERPRESS_PID_FILE, (string) getmypid(), LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

gopherpress_log( 'GopherPress daemon started. PID: ' . getmypid() . ', port: ' . $port );

/*
 * ---------------------------------------------------------------------------
 * 6. Main accept loop
 * ---------------------------------------------------------------------------
 */

gopherpress_run( $server, $port );

/**
 * ---------------------------------------------------------------------------
 * Functions
 * ---------------------------------------------------------------------------
 */

/**
 * Double-forks the process to create a proper Unix daemon.
 *
 * After this call the process is a session leader with no controlling
 * terminal. Falls back gracefully when pcntl is unavailable.
 *
 * @return void
 */
function gopherpress_daemonize(): void {
	if ( ! function_exists( 'pcntl_fork' ) ) {
		// Cannot fork; run in foreground. Still works — just less clean.
		gopherpress_log( 'pcntl unavailable; running in foreground.' );
		return;
	}

	// First fork.
	$pid = pcntl_fork();
	if ( -1 === $pid ) {
		gopherpress_log( 'FATAL: First fork failed.' );
		exit( 1 );
	}
	if ( $pid > 0 ) {
		// Parent exits immediately.
		exit( 0 );
	}

	// Child: become session leader.
	if ( function_exists( 'posix_setsid' ) ) {
		posix_setsid();
	}

	// Second fork: ensures we can never reacquire a controlling terminal.
	$pid = pcntl_fork();
	if ( -1 === $pid ) {
		gopherpress_log( 'FATAL: Second fork failed.' );
		exit( 1 );
	}
	if ( $pid > 0 ) {
		// First child exits.
		exit( 0 );
	}

	/*
	 * Grandchild: this is the daemon process.
	 * Redirect standard streams to /dev/null.
	 */
	fclose( STDIN );  // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	fclose( STDOUT ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	fclose( STDERR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
}

/**
 * Main socket accept loop.
 *
 * Uses stream_select() for non-blocking operation. Handles SIGTERM for
 * graceful shutdown and auto-restarts after MAX_REQUESTS to prevent
 * WordPress static cache memory growth.
 *
 * @param resource $server Bound server socket.
 * @param int      $port   Listening port (for log messages only).
 * @return void
 */
function gopherpress_run( resource $server, int $port ): void {
	$request_count = 0;
	$max_requests  = \GopherPress\Content::MAX_REQUESTS;

	// Graceful shutdown on SIGTERM / SIGINT.
	if ( function_exists( 'pcntl_signal' ) ) {
		$shutdown = static function () use ( $server, $port ): void {
			gopherpress_log( "GopherPress stopped (signal received). Port: {$port}" );
			if ( is_resource( $server ) ) {
				fclose( $server ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			}
			if ( file_exists( GOPHERPRESS_PID_FILE ) ) {
				wp_delete_file( GOPHERPRESS_PID_FILE );
			}
			exit( 0 );
		};
		pcntl_signal( SIGTERM, $shutdown );
		pcntl_signal( SIGINT, $shutdown );
		// Ignore SIGPIPE so a dropped client doesn't kill the daemon.
		pcntl_signal( SIGPIPE, SIG_IGN );
		pcntl_async_signals( true );
	}

	gopherpress_log( "Accepting connections on port {$port}. Max requests: {$max_requests}" );

	while ( true ) {
		// stream_select with 1-second timeout so signals are dispatched promptly.
		$read   = array( $server );
		$write  = null;
		$except = null;

		$ready = @stream_select( $read, $write, $except, 1, 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		if ( false === $ready || 0 === $ready ) {
			// Timeout or interrupted — loop and check signals.
			continue;
		}

		$client = @stream_socket_accept( $server, 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_resource( $client ) ) {
			continue;
		}

		gopherpress_handle_client( $client );
		fclose( $client ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		++$request_count;

		// Auto-restart to reclaim WordPress static cache memory.
		if ( $request_count >= $max_requests ) {
			gopherpress_log( "Reached {$max_requests} requests. Restarting to reclaim memory." );
			if ( is_resource( $server ) ) {
				fclose( $server ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			}
			// The Daemon::start() watchdog will restart us on the next status poll.
			exit( 0 );
		}
	}
}

/**
 * Returns true if the given IP has exceeded the per-second request limit.
 *
 * Uses one salted cache key per IP. The salt is the current Unix second, so
 * a stale second is a cache miss and the counter resets automatically — no
 * separate window check needed. A 60-second TTL lets persistent object caches
 * evict keys for IPs that have stopped connecting.
 *
 * @param string $ip Client IP address.
 * @return bool
 */
function gopherpress_is_rate_limited( string $ip ): bool {
	$limit = 5; // Requests per second per IP.
	$key   = 'rate_' . md5( $ip );
	$salt  = (string) time();

	$count = wp_cache_get_salted( $key, 'gopherpress', $salt );

	if ( false === $count ) {
		// New IP or window rolled over — start a fresh counter.
		wp_cache_set_salted( $key, 1, 'gopherpress', $salt, 60 );
		return false;
	}

	$count = (int) $count + 1;
	wp_cache_set_salted( $key, $count, 'gopherpress', $salt, 60 );
	return $count > $limit;
}

/**
 * Reads a selector from a client socket and writes the Gopher response.
 *
 * @param resource $client Connected client socket.
 * @return void
 */
function gopherpress_handle_client( resource $client ): void {
	// Enforce per-IP rate limit before reading input.
	$peer = (string) stream_socket_get_name( $client, true );
	$ip   = (string) preg_replace( '/:\d+$/', '', $peer );
	if ( gopherpress_is_rate_limited( $ip ) ) {
		fwrite( $client, "3Too many requests\terror\terror.host\t0\r\n.\r\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		gopherpress_log( 'Rate limited: ' . $ip );
		return;
	}

	stream_set_timeout( $client, 5 );

	$line = fgets( $client, 1024 );
	if ( false === $line ) {
		return;
	}

	$selector = rtrim( $line, "\r\n" );
	gopherpress_log( 'Request: ' . var_export( $selector, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export

	$host     = (string) wp_parse_url( (string) get_option( 'siteurl' ), PHP_URL_HOST );
	$port_opt = (int) get_option( 'gopherpress_port', GOPHERPRESS_DEFAULT_PORT );
	$content  = \GopherPress\Content::instance();
	$response = $content->dispatch( $selector, $host, $port_opt );

	fwrite( $client, $response ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
}

/**
 * Appends a timestamped line to the GopherPress log file.
 *
 * @param string $message Log message.
 * @return void
 */
function gopherpress_log( string $message ): void {
	if ( ! defined( 'GOPHERPRESS_LOG_FILE' ) ) {
		return;
	}
	$line = '[' . gmdate( 'Y-m-d H:i:s' ) . '] ' . $message . "\n";
	file_put_contents( GOPHERPRESS_LOG_FILE, $line, FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
}
