<?php
/**
 * GopherPress admin page and AJAX handlers.
 *
 * Renders the retro terminal-aesthetic admin UI, manages Start/Stop/Restart
 * controls, displays the log tail, and exposes proxy/HTTP endpoint info.
 *
 * @package GopherPress
 */

declare(strict_types=1);

namespace GopherPress;

/**
 * Handles the GopherPress WordPress admin page.
 */
class Admin {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Fun facts about the Gopher protocol shown randomly on each page load.
	 *
	 * @var string[]
	 */
	private array $fun_facts = array(
		'The Gopher protocol was created at the University of Minnesota in 1991.',
		'Gopher was named after the University of Minnesota\'s mascot, the Golden Gopher.',
		'At its peak in 1993, over 10,000 Gopher servers were running worldwide.',
		'The Gopher protocol is defined in RFC 1436, published March 1993.',
		'A "gopher hole" is the colloquial term for a Gopher server\'s root menu.',
		'Veronica was a search engine for Gopher — the first internet search engine.',
		'Jughead was another Gopher search engine focused on single-server indexing.',
		'In 1993, the University of Minnesota tried to charge licensing fees for Gopher, accidentally accelerating adoption of the World Wide Web.',
		'CERN released the World Wide Web royalty-free in April 1993 — one month after RFC 1436.',
		'As of 2024, hundreds of Gopher servers still operate, maintained by enthusiasts.',
	);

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
	 * WordPress hooks
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Registers the GopherPress top-level admin menu page.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		add_menu_page(
			__( 'GopherPress', 'gopherpress' ),
			__( 'GopherPress', 'gopherpress' ),
			'manage_options',
			'gopherpress',
			array( $this, 'render_admin_page' ),
			'dashicons-share-alt2',
			80
		);
	}

	/**
	 * Enqueues admin CSS and JS, scoped to the GopherPress admin page.
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( string $hook ): void {
		if ( 'toplevel_page_gopherpress' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'gopherpress-admin',
			plugin_dir_url( GOPHERPRESS_DIR . 'gopherpress.php' ) . 'assets/admin.css',
			array(),
			GOPHERPRESS_VERSION
		);

		wp_enqueue_script(
			'gopherpress-admin',
			plugin_dir_url( GOPHERPRESS_DIR . 'gopherpress.php' ) . 'assets/admin.js',
			array( 'jquery' ),
			GOPHERPRESS_VERSION,
			true
		);

		wp_localize_script(
			'gopherpress-admin',
			'gopherpress',
			array(
				'ajax_url'  => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'gopherpress_nonce' ),
				'http_url'  => rest_url( 'gopherpress/v1/serve' ),
				'proxy_url' => plugin_dir_url( GOPHERPRESS_DIR . 'gopherpress.php' ) . 'proxy/gopher-proxy.js',
				'site_url'  => get_option( 'siteurl' ),
				'strings'   => array(
					'starting'     => __( 'STARTING...', 'gopherpress' ),
					'stopping'     => __( 'STOPPING...', 'gopherpress' ),
					'restarting'   => __( 'RESTARTING...', 'gopherpress' ),
					'online'       => __( 'ONLINE', 'gopherpress' ),
					'offline'      => __( 'OFFLINE', 'gopherpress' ),
					'saving'       => __( 'SAVING...', 'gopherpress' ),
					'saved'        => __( 'SAVED', 'gopherpress' ),
					'auto_restart' => __( 'Auto-restarting after max requests...', 'gopherpress' ),
				),
			)
		);
	}

	/**
	 * -------------------------------------------------------------------------
	 * Admin page render
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Renders the full GopherPress admin page.
	 *
	 * @return void
	 */
	public function render_admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$daemon     = Daemon::instance();
		$status     = $daemon->get_status();
		$can_exec   = (bool) get_option( 'gopherpress_can_exec', false );
		$port       = $daemon->get_port();
		$host       = (string) wp_parse_url( (string) get_option( 'siteurl' ), PHP_URL_HOST );
		$gopher_url = sprintf( 'gopher://%s:%d/', $host, $port );
		$http_url   = rest_url( 'gopherpress/v1/serve' );
		$proxy_dl   = plugin_dir_url( GOPHERPRESS_DIR . 'gopherpress.php' ) . 'proxy/gopher-proxy.js';
		$fun_fact   = $this->fun_facts[ array_rand( $this->fun_facts ) ];
		?>
		<div class="wrap gp-wrap">

			<?php // ── Banner ── ?>
			<div class="gp-terminal">
				<pre class="gp-banner"><?php echo esc_html( $this->get_banner() ); ?></pre>

				<div class="gp-fun-fact">
					&#x1F4A1; <?php echo esc_html( $fun_fact ); ?>
				</div>

				<?php // ── Status panel ── ?>
				<div class="gp-section">
					<div class="gp-section-head">// STATUS</div>
					<div class="gp-status-row">
						<span class="gp-status-dot <?php echo $status['running'] ? 'running' : 'stopped'; ?>" id="gp-status-dot"></span>
						<span class="gp-status-text" id="gp-status-text"><?php echo $status['running'] ? 'ONLINE' : 'OFFLINE'; ?></span>
						<span class="gp-pid" id="gp-pid"><?php echo $status['running'] ? esc_html( 'PID: ' . $status['pid'] ) : ''; ?></span>
						<span class="gp-uptime" id="gp-uptime"><?php echo $status['running'] ? esc_html( 'Uptime: ' . $this->format_uptime( $status['uptime'] ) ) : ''; ?></span>
					</div>
					<?php if ( $status['running'] ) : ?>
					<div class="gp-url-row">
						<span class="gp-label">Gopher URL:</span>
						<a class="gp-url" id="gp-url" href="<?php echo esc_url( $gopher_url ); ?>"><?php echo esc_html( $gopher_url ); ?></a>
					</div>
					<?php endif; ?>
				</div>

				<?php // ── Controls ── ?>
				<div class="gp-section">
					<div class="gp-section-head">// CONTROLS</div>
					<div class="gp-controls-row">
						<?php if ( $can_exec ) : ?>
						<button
							id="gp-btn-start"
							class="gp-btn start"
							<?php echo $status['running'] ? 'disabled' : ''; ?>
							data-was-running="<?php echo $status['running'] ? '1' : '0'; ?>"
						>START</button>
						<button
							id="gp-btn-stop"
							class="gp-btn stop"
							<?php echo ! $status['running'] ? 'disabled' : ''; ?>
						>STOP</button>
						<button
							id="gp-btn-restart"
							class="gp-btn restart"
							<?php echo ! $status['running'] ? 'disabled' : ''; ?>
						>RESTART</button>
						<?php else : ?>
						<span class="gp-notice-inline"><?php esc_html_e( 'exec() / proc_open() are disabled on this host — daemon unavailable.', 'gopherpress' ); ?></span>
						<?php endif; ?>
					</div>
					<div class="gp-port-row">
						<label class="gp-label" for="gp-port-input"><?php esc_html_e( 'Port:', 'gopherpress' ); ?></label>
						<input
							id="gp-port-input"
							class="gp-port-input"
							type="number"
							min="1024"
							max="65535"
							value="<?php echo esc_attr( (string) $port ); ?>"
						/>
						<button id="gp-btn-save-port" class="gp-btn"><?php esc_html_e( 'SAVE', 'gopherpress' ); ?></button>
					</div>
					<div class="gp-port-row">
						<label class="gp-label" for="gp-wrap-input"><?php esc_html_e( 'Wrap width:', 'gopherpress' ); ?></label>
						<input
							id="gp-wrap-input"
							class="gp-port-input"
							type="number"
							min="1"
							value="<?php echo esc_attr( (string) max( 1, (int) get_option( 'gopherpress_wrap_width', 70 ) ) ); ?>"
						/>
						<button id="gp-btn-save-wrap" class="gp-btn"><?php esc_html_e( 'SAVE', 'gopherpress' ); ?></button>
					</div>
				</div>

				<?php // ── Gopher hole animation (hidden until Start) ── ?>
				<div class="gp-gopher-hole" id="gp-gopher-hole">
					<pre id="gp-gopher-frames"></pre>
				</div>

				<?php // ── Log viewer ── ?>
				<div class="gp-section">
					<div class="gp-section-head">// LOG <span class="gp-log-live">&#x25CF; LIVE</span></div>
					<pre class="gp-log" id="gp-log"><?php echo esc_html( $status['log_tail'] ); ?></pre>
				</div>

				<?php // ── HTTP endpoint ── ?>
				<div class="gp-section">
					<div class="gp-section-head">// HTTP ENDPOINT</div>
					<p class="gp-help-text"><?php esc_html_e( 'Gopher content is also available over HTTP — useful for browsers, curl, and the local proxy below.', 'gopherpress' ); ?></p>
					<div class="gp-endpoint-row">
						<code class="gp-code" id="gp-http-url"><?php echo esc_html( $http_url ); ?>?selector=</code>
						<button class="gp-btn gp-btn-copy" data-copy="gp-http-url"><?php esc_html_e( 'COPY', 'gopherpress' ); ?></button>
					</div>
				</div>

				<?php // ── Local proxy ── ?>
				<div class="gp-section">
					<div class="gp-section-head">// LOCAL PROXY <button class="gp-btn gp-btn-toggle" data-target="gp-proxy-body">SHOW</button></div>
					<div class="gp-proxy-body" id="gp-proxy-body" hidden>
						<p class="gp-help-text"><?php esc_html_e( 'Run this Node.js script locally to browse your site with any legacy Gopher client.', 'gopherpress' ); ?></p>
						<pre class="gp-code-block">node gopher-proxy.js --url=<?php echo esc_html( get_option( 'siteurl' ) ); // phpcs:ignore WordPressVIPMinimum.Security.ProperEscapingFunction.hrefSrcEscUrl -- URL is displayed as visible text, not in an href/src attribute. ?></pre>
						<p>
							<a class="gp-btn" href="<?php echo esc_url( $proxy_dl ); ?>" download="gopher-proxy.js">
								&#x2193; <?php esc_html_e( 'DOWNLOAD gopher-proxy.js', 'gopherpress' ); ?>
							</a>
						</p>
						<p class="gp-help-text">
							<?php
							printf(
								// translators: 1: gopher:// URL.

								esc_html__( 'Then point your Gopher client at: %s', 'gopherpress' ),
								'<code class="gp-code">gopher://localhost:7070</code>'
							);
							?>
						</p>
					</div>
				</div>

				<?php // ── Managed hosting fallback viewer ── ?>
				<?php if ( ! $can_exec ) : ?>
				<div class="gp-section gp-fallback">
					<div class="gp-section-head">// GOPHER VIEWER (PREVIEW)</div>
					<p class="gp-notice-inline">
						&#x26A0;
						<?php esc_html_e( 'exec() and proc_open() are disabled on this host. The live Gopher daemon cannot run. Here\'s what your site would look like over Gopher:', 'gopherpress' ); ?>
					</p>
					<pre class="gp-preview"><?php echo esc_html( Content::instance()->render_root_menu_text() ); ?></pre>
				</div>
				<?php endif; ?>

				<?php // ── Footer ── ?>
				<div class="gp-footer">
					<?php esc_html_e( 'Built with GopherPress — Because the web peaked in 1991.', 'gopherpress' ); ?>
				</div>

			</div><?php // .gp-terminal ?>
		</div><?php // .gp-wrap ?>
		<?php
	}

	/**
	 * -------------------------------------------------------------------------
	 * AJAX handlers
	 * -------------------------------------------------------------------------
	 */

	/**
	 * AJAX: start the Gopher daemon.
	 *
	 * @return void
	 */
	public function ajax_start(): void {
		$this->verify_request();
		wp_send_json( Daemon::instance()->start() );
	}

	/**
	 * AJAX: stop the Gopher daemon.
	 *
	 * @return void
	 */
	public function ajax_stop(): void {
		$this->verify_request();
		wp_send_json( Daemon::instance()->stop() );
	}

	/**
	 * AJAX: restart the Gopher daemon (stop, brief pause, start).
	 *
	 * @return void
	 */
	public function ajax_restart(): void {
		$this->verify_request();
		Daemon::instance()->stop();
		usleep( 500000 ); // 500ms grace period.
		wp_send_json( Daemon::instance()->start() );
	}

	/**
	 * AJAX: return current daemon status + log tail.
	 *
	 * @return void
	 */
	public function ajax_status(): void {
		$this->verify_request();
		wp_send_json( Daemon::instance()->get_status() );
	}

	/**
	 * AJAX: save a new port setting.
	 *
	 * @return void
	 */
	public function ajax_save_port(): void {
		$this->verify_request();
		$port = isset( $_POST['port'] ) ? (int) $_POST['port'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$ok   = Daemon::instance()->set_port( $port );
		wp_send_json(
			array(
				'success' => $ok,
				'port'    => $ok ? $port : Daemon::instance()->get_port(),
				'message' => $ok
					? sprintf( 'Port saved: %d', $port )
					: sprintf( 'Invalid port: %d. Must be 1024–65535.', $port ),
			)
		);
	}

	/**
	 * AJAX: save the ASCII filter toggle.
	 *
	 * @return void
	 */
	public function ajax_save_ascii_filter(): void {
		$this->verify_request();
		$enabled = ! empty( $_POST['enabled'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		update_option( 'gopherpress_ascii_filter', $enabled ? 1 : 0, false );
		wp_send_json(
			array(
				'success' => true,
				'enabled' => $enabled,
				'message' => $enabled
					? '7-bit ASCII filter enabled.'
					: 'ASCII filter disabled — serving UTF-8.',
			)
		);
	}

	/**
	 * AJAX: save the text wrap width.
	 *
	 * @return void
	 */
	public function ajax_save_wrap_width(): void {
		$this->verify_request();
		$width = isset( $_POST['width'] ) ? (int) $_POST['width'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( $width < 1 ) {
			wp_send_json(
				array(
					'success' => false,
					'message' => sprintf( 'Invalid wrap width: %d. Must be a positive integer.', $width ),
				)
			);
		}
		update_option( 'gopherpress_wrap_width', $width, false );
		wp_send_json(
			array(
				'success' => true,
				'width'   => $width,
				'message' => sprintf( 'Wrap width saved: %d', $width ),
			)
		);
	}

	/**
	 * -------------------------------------------------------------------------
	 * Private helpers
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Verifies nonce and capability for every AJAX request.
	 * Terminates with a 403 JSON error if checks fail.
	 *
	 * @return void
	 */
	private function verify_request(): void {
		check_ajax_referer( 'gopherpress_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Insufficient permissions.' ), 403 );
		}
	}

	/**
	 * Returns the multi-line ASCII banner shown at the top of the admin page.
	 *
	 * @return string
	 */
	private function get_banner(): string {
		$font = Figlet::load_flf( GOPHERPRESS_DIR . 'assets/standard.flf' );
		$name = (string) get_bloginfo( 'name' );
		$art  = $font ? Figlet::render( $name, $font ) : Figlet::render( $name, 'standard' );
		return "\n" . $art . "\n\n  Serving the web since 1991.\n";
	}

	/**
	 * Formats an uptime value in seconds as a human-readable string.
	 *
	 * @param int $seconds Uptime in seconds.
	 * @return string e.g. "2h 14m 5s"
	 */
	private function format_uptime( int $seconds ): string {
		$h = (int) floor( $seconds / 3600 );
		$m = (int) floor( ( $seconds % 3600 ) / 60 );
		$s = $seconds % 60;

		$parts = array();
		if ( $h > 0 ) {
			$parts[] = $h . 'h';
		}
		if ( $m > 0 || $h > 0 ) {
			$parts[] = $m . 'm';
		}
		$parts[] = $s . 's';

		return implode( ' ', $parts );
	}
}
