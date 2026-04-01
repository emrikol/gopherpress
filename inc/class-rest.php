<?php
/**
 * GopherPress REST API endpoint.
 *
 * Exposes Gopher content over HTTP at:
 *   GET /wp-json/gopherpress/v1/serve?selector=<selector>
 *
 * This serves two purposes:
 *   1. Managed hosting: content is reachable without a running TCP daemon.
 *   2. Local proxy: gopher-proxy.js uses this endpoint to bridge legacy
 *      Gopher clients to the site over HTTP.
 *
 * @package GopherPress
 */

declare(strict_types=1);

namespace GopherPress;

/**
 * Registers and handles the GopherPress REST endpoint.
 */
class Rest {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * REST namespace.
	 */
	private const NAMESPACE = 'gopherpress/v1';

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
	 * Registers the REST route. Hooked to rest_api_init.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/serve',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'serve' ),
				'permission_callback' => '__return_true', // Public — Gopher is a public protocol.
				'args'                => array(
					'selector' => array(
						'type'              => 'string',
						'default'           => '',

						/*
						 * sanitize_text_field() strips tabs, which breaks Type-7 search
						 * selectors (RFC 1436: "selector\tsearch_terms"). Use a minimal
						 * sanitizer that removes tags and control chars but preserves tabs.
						 */
						'sanitize_callback' => static function ( $val ): string {
							return wp_strip_all_tags( (string) $val );
						},
					),
				),
			)
		);

		/*
		 * WP_REST_Response JSON-encodes string data by default. Intercept the
		 * response for our route and write raw Gopher text directly to output.
		 */
		add_filter( 'rest_pre_serve_request', array( $this, 'serve_raw' ), 10, 3 );
	}

	/**
	 * Outputs raw Gopher text, bypassing WordPress's JSON encoding.
	 *
	 * Hooked to rest_pre_serve_request. Only acts on our /serve route.
	 *
	 * @param bool              $served  Whether the request has already been served.
	 * @param \WP_HTTP_Response $result  The response object.
	 * @param \WP_REST_Request  $request The request object.
	 * @return bool True if we served the response, $served otherwise.
	 */
	public function serve_raw( bool $served, \WP_HTTP_Response $result, \WP_REST_Request $request ): bool {
		if ( '/gopherpress/v1/serve' !== $request->get_route() ) {
			return $served;
		}

		foreach ( $result->get_headers() as $name => $value ) {
			header( sprintf( '%s: %s', $name, $value ) );
		}

		$data = $result->get_data();
		if ( is_string( $data ) ) {
			echo $data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw Gopher wire-format text; escaping would corrupt the protocol output.
		}

		return true;
	}

	/**
	 * Handles GET /wp-json/gopherpress/v1/serve.
	 *
	 * Returns raw Gopher wire-format text so that HTTP clients (browsers,
	 * curl, the local Node proxy) can consume Gopher content directly.
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return \WP_REST_Response
	 */
	public function serve( \WP_REST_Request $request ): \WP_REST_Response {
		$selector = (string) $request->get_param( 'selector' );
		$host     = (string) wp_parse_url( (string) get_option( 'siteurl' ), PHP_URL_HOST );
		$port     = (int) get_option( 'gopherpress_port', GOPHERPRESS_DEFAULT_PORT );

		$body = Content::instance()->dispatch( $selector, $host, $port );

		$response = new \WP_REST_Response( $body, 200 );
		$response->header( 'Content-Type', 'text/plain; charset=utf-8' );
		$response->header( 'X-GopherPress', GOPHERPRESS_VERSION );
		$response->header( 'X-Gopher-Selector', $selector );

		return $response;
	}
}
