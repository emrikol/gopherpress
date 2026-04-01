<?php
/**
 * Gopher daemon process manager.
 *
 * Manages the lifecycle of the background PHP socket server process via
 * PID file, proc_open/exec, and POSIX signals.
 *
 * @package GopherPress
 */

declare(strict_types=1);

namespace GopherPress;

/**
 * Manages the GopherPress socket server daemon.
 */
class Daemon {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Returns the singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor — use instance().
	 */
	private function __construct() {}

	/**
	 * -------------------------------------------------------------------------
	 * Public API
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Starts the Gopher daemon.
	 *
	 * @return array{success: bool, message: string, pid: int|null}
	 */
	public function start(): array {
		if ( $this->is_running() ) {
			return array(
				'success' => true,
				'message' => sprintf( 'Already running (PID %d).', $this->read_pid() ),
				'pid'     => $this->read_pid(),
			);
		}

		$script = GOPHERPRESS_DIR . 'inc/gopher-server.php';
		if ( ! file_exists( $script ) ) {
			return array(
				'success' => false,
				'message' => 'Server script not found: ' . $script,
				'pid'     => null,
			);
		}

		$port = $this->get_port();
		if ( $port < 1024 || $port > 65535 ) {
			return array(
				'success' => false,
				'message' => sprintf( 'Invalid port %d. Must be 1024–65535.', $port ),
				'pid'     => null,
			);
		}

		$result = $this->launch_process( $script, $port );
		if ( ! $result ) {
			return array(
				'success' => false,
				'message' => 'Failed to launch server process. Check that exec() or proc_open() is available.',
				'pid'     => null,
			);
		}

		// Wait up to 2 seconds for the PID file to appear.
		$deadline = microtime( true ) + 2.0;
		while ( microtime( true ) < $deadline ) {
			if ( $this->is_running() ) {
				$pid = $this->read_pid();
				return array(
					'success' => true,
					'message' => sprintf( 'Server started on port %d (PID %d).', $port, $pid ),
					'pid'     => $pid,
				);
			}
			usleep( 200000 ); // 200ms.
		}

		return array(
			'success' => false,
			'message' => 'Server launched but did not become ready in time. Check the log for errors.',
			'pid'     => null,
		);
	}

	/**
	 * Stops the Gopher daemon.
	 *
	 * @return array{success: bool, message: string}
	 */
	public function stop(): array {
		$pid = $this->read_pid();

		if ( 0 === $pid ) {
			return array(
				'success' => true,
				'message' => 'Server is not running.',
			);
		}

		if ( ! $this->is_running() ) {
			// Stale PID file — clean up.
			$this->remove_pid_file();
			return array(
				'success' => true,
				'message' => 'Server was not running. Cleaned up stale PID file.',
			);
		}

		// Send SIGTERM.
		$sent = $this->send_signal( $pid, 15 ); // 15 = SIGTERM.
		if ( ! $sent ) {
			return array(
				'success' => false,
				'message' => sprintf( 'Failed to send SIGTERM to PID %d.', $pid ),
			);
		}

		// Wait up to 3 seconds for clean exit.
		$deadline = microtime( true ) + 3.0;
		while ( microtime( true ) < $deadline ) {
			if ( ! $this->is_running() ) {
				$this->remove_pid_file();
				return array(
					'success' => true,
					'message' => sprintf( 'Server stopped (PID %d).', $pid ),
				);
			}
			usleep( 200000 ); // 200ms.
		}

		// Escalate to SIGKILL.
		$this->send_signal( $pid, 9 ); // 9 = SIGKILL.
		usleep( 500000 );
		$this->remove_pid_file();

		return array(
			'success' => true,
			'message' => sprintf( 'Server force-killed (PID %d).', $pid ),
		);
	}

	/**
	 * Returns whether the daemon is currently running.
	 *
	 * @return bool
	 */
	public function is_running(): bool {
		$pid = $this->read_pid();
		if ( $pid <= 0 ) {
			return false;
		}
		return $this->process_exists( $pid );
	}

	/**
	 * Returns a full status array for the AJAX status endpoint.
	 *
	 * @return array{running: bool, pid: int, port: int, uptime: int, log_tail: string, url: string}
	 */
	public function get_status(): array {
		$running = $this->is_running();
		$pid     = $this->read_pid();
		$port    = $this->get_port();
		$uptime  = 0;

		if ( $running && file_exists( GOPHERPRESS_PID_FILE ) ) {
			$uptime = max( 0, time() - (int) filemtime( GOPHERPRESS_PID_FILE ) );
		}

		$host = (string) wp_parse_url( (string) get_option( 'siteurl' ), PHP_URL_HOST );
		$url  = sprintf( 'gopher://%s:%d/', $host, $port );

		return array(
			'running'  => $running,
			'pid'      => $pid,
			'port'     => $port,
			'uptime'   => $uptime,
			'log_tail' => $this->tail_log( 20 ),
			'url'      => $url,
		);
	}

	/**
	 * Saves a new port setting (validated to 1024–65535).
	 *
	 * @param int $port New port number.
	 * @return bool True on success, false if invalid.
	 */
	public function set_port( int $port ): bool {
		if ( $port < 1024 || $port > 65535 ) {
			return false;
		}
		update_option( 'gopherpress_port', $port, false );
		return true;
	}

	/**
	 * Returns the configured port.
	 *
	 * @return int
	 */
	public function get_port(): int {
		return (int) get_option( 'gopherpress_port', GOPHERPRESS_DEFAULT_PORT );
	}

	/**
	 * -------------------------------------------------------------------------
	 * Private helpers
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Launches the gopher-server.php subprocess in the background.
	 *
	 * Tries proc_open() first (bypass_shell), falls back to exec() + nohup.
	 *
	 * @param string $script Absolute path to gopher-server.php.
	 * @param int    $port   Port to pass as CLI argument.
	 * @return bool True if the launch command was dispatched successfully.
	 */
	private function launch_process( string $script, int $port ): bool {
		$php  = PHP_BINARY;
		$log  = GOPHERPRESS_LOG_FILE;
		$args = array( $php, $script, '--port=' . $port );

		if ( function_exists( 'proc_open' ) ) {
			$descriptors = array(
				0 => array( 'pipe', 'r' ),
				1 => array( 'file', $log, 'a' ),
				2 => array( 'file', $log, 'a' ),
			);
			$pipes       = array();
			$process     = proc_open( $args, $descriptors, $pipes, null, null, array( 'bypass_shell' => true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open
			if ( is_resource( $process ) ) {
				if ( is_resource( $pipes[0] ) ) {
					fclose( $pipes[0] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				}
				// proc_close() here detaches — the server script double-forks itself.
				proc_close( $process );
				return true;
			}
		}

		if ( function_exists( 'exec' ) ) {
			$cmd = sprintf(
				'nohup %s %s --port=%d >> %s 2>&1 &',
				escapeshellarg( $php ),
				escapeshellarg( $script ),
				$port,
				escapeshellarg( $log )
			);
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec
			exec( $cmd );
			return true;
		}

		return false;
	}

	/**
	 * Reads the PID from the PID file.
	 *
	 * @return int PID, or 0 if not available.
	 */
	private function read_pid(): int {
		if ( ! file_exists( GOPHERPRESS_PID_FILE ) ) {
			return 0;
		}
		$raw = file_get_contents( GOPHERPRESS_PID_FILE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $raw ) {
			return 0;
		}
		return max( 0, (int) trim( $raw ) );
	}

	/**
	 * Removes the PID file if it exists.
	 *
	 * @return void
	 */
	private function remove_pid_file(): void {
		if ( file_exists( GOPHERPRESS_PID_FILE ) ) {
			wp_delete_file( GOPHERPRESS_PID_FILE );
		}
	}

	/**
	 * Checks whether a process with the given PID is alive.
	 *
	 * @param int $pid Process ID.
	 * @return bool
	 */
	private function process_exists( int $pid ): bool {
		if ( $pid <= 0 ) {
			return false;
		}

		// POSIX signal 0: kernel checks existence without delivering anything.
		if ( function_exists( 'posix_kill' ) ) {
			return posix_kill( $pid, 0 );
		}

		// Linux /proc fallback.
		if ( file_exists( '/proc/' . $pid ) ) {
			return true;
		}

		// Last resort: kill -0 via exec.
		if ( function_exists( 'exec' ) ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec
			exec( 'kill -0 ' . (int) $pid . ' 2>/dev/null', $out, $code );
			return 0 === $code;
		}

		return false;
	}

	/**
	 * Sends a signal to a process.
	 *
	 * @param int $pid    Process ID.
	 * @param int $signal Signal number (e.g. 15 for SIGTERM, 9 for SIGKILL).
	 * @return bool
	 */
	private function send_signal( int $pid, int $signal ): bool {
		if ( $pid <= 0 ) {
			return false;
		}

		if ( function_exists( 'posix_kill' ) ) {
			return posix_kill( $pid, $signal );
		}

		if ( function_exists( 'exec' ) ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec
			exec( 'kill -' . (int) $signal . ' ' . (int) $pid . ' 2>/dev/null', $out, $code );
			return 0 === $code;
		}

		return false;
	}

	/**
	 * Returns the last $lines lines from the log file.
	 *
	 * @param int $lines Number of lines to return.
	 * @return string
	 */
	private function tail_log( int $lines ): string {
		if ( ! file_exists( GOPHERPRESS_LOG_FILE ) ) {
			return '';
		}

		$content = file_get_contents( GOPHERPRESS_LOG_FILE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $content || '' === $content ) {
			return '';
		}

		$all = explode( "\n", rtrim( $content ) );
		return implode( "\n", array_slice( $all, -$lines ) );
	}
}
