<?php
/**
 * Gopher content builder.
 *
 * Pure string-builder class. No I/O. All output uses CRLF line endings
 * as required by RFC 1436.
 *
 * @package GopherPress
 */

declare(strict_types=1);

namespace GopherPress;

/**
 * Builds Gopher protocol-formatted strings from WordPress content.
 */
class Content {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * CRLF line ending required by RFC 1436.
	 */
	private const EOL = "\r\n";

	/**
	 * Mapping of common Unicode characters to 7-bit ASCII equivalents.
	 * Used by to_ascii() to sanitize all Gopher output.
	 *
	 * @var array<string,string>
	 */
	private const ASCII_MAP = array(
		// Box-drawing.
		'─'            => '-',
		'━'            => '-',
		'═'            => '=',
		'│'            => '|',
		'║'            => '|',
		'┌'            => '+',
		'┐'            => '+',
		'└'            => '+',
		'┘'            => '+',
		'├'            => '+',
		'┤'            => '+',
		'┬'            => '+',
		'┴'            => '+',
		'┼'            => '+',
		'╔'            => '+',
		'╗'            => '+',
		'╚'            => '+',
		'╝'            => '+',
		'╠'            => '+',
		'╣'            => '+',
		'╦'            => '+',
		'╩'            => '+',
		'╬'            => '+',
		// Arrows / navigation.
		'→'            => '->',
		'←'            => '<-',
		'↑'            => '^',
		'↓'            => 'v',
		'⇒'            => '=>',
		'⇐'            => '<=',
		'⇔'            => '<=>',
		'»'            => '>>',
		'«'            => '<<',
		// Punctuation.
		"\xe2\x80\x94" => ' - ',  // Em dash.
		"\xe2\x80\x93" => '-',    // En dash.
		"\xe2\x80\x98" => "'",    // Left single quote.
		"\xe2\x80\x99" => "'",    // Right single quote / apostrophe.
		"\xe2\x80\x9c" => '"',    // Left double quote.
		"\xe2\x80\x9d" => '"',    // Right double quote.
		"\xe2\x80\xa6" => '...',  // Ellipsis.
		// Bullets / symbols.
		'•'            => '*',
		'·'            => '.',
		'◦'            => 'o',
		'★'            => '*',
		'☆'            => '*',
		'✓'            => '+',
		'✗'            => 'x',
		'✘'            => 'x',
		'©'            => '(c)',
		'®'            => '(R)',
		'™'            => '(TM)',
		// Math / misc.
		'°'            => ' deg',
		'±'            => '+/-',
		'×'            => 'x',
		'÷'            => '/',
		'½'            => '1/2',
		'¼'            => '1/4',
		'¾'            => '3/4',
		// Non-breaking space.
		"\xc2\xa0"     => ' ',
	);

	/**
	 * Default line wrap width for plain-text documents.
	 * Used as the compile-time default for html_to_plaintext() and as the
	 * fallback when the gopherpress_wrap_width option is not set.
	 */
	private const WRAP = 70;

	/**
	 * Returns the configured wrap width, falling back to the default.
	 *
	 * @return int Wrap column count (always ≥ 1).
	 */
	private function get_wrap(): int {
		$val = (int) get_option( 'gopherpress_wrap_width', self::WRAP );
		return max( 1, $val );
	}

	/**
	 * Maximum requests before the daemon auto-restarts.
	 */
	public const MAX_REQUESTS = 500;

	/**
	 * Fortune cookie quotes shown on the root menu.
	 *
	 * @var string[]
	 */
	private array $fortunes = array(
		'"The Internet is for everyone." -- Vint Cerf, RFC 3271',
		'"640K ought to be enough for anybody." -- Apocryphally, Bill Gates',
		'"You\'ve got mail."',
		'"Welcome to the information superhighway."',
		'"Be excellent to each other." -- Bill & Ted',
		'"The Web will be big." -- Everyone, 1994',
		'"I think there is a world market for maybe five computers." -- Thomas Watson, IBM, 1943',
		'"This \'telephone\' has too many shortcomings... of no value to us." -- Western Union, 1876',
		'"The question is not if the Internet will change your company, but when." -- 1996 business memo',
		'"Gopher: Because not everything needs to be a web app."',
		'"You are in a maze of twisty little passages, all alike."',
		'"It\'s not a bug, it\'s an undocumented feature."',
	);

	/**
	 * Fun facts about the Gopher protocol.
	 *
	 * @var string[]
	 */
	private array $fun_facts = array(
		'The Gopher protocol was created at the University of Minnesota in 1991.',
		'Gopher was named after the University of Minnesota\'s mascot, the Golden Gopher.',
		'At its peak in 1993, over 10,000 Gopher servers were running worldwide.',
		'Gopher predates the World Wide Web going mainstream by about two years.',
		'The Gopher protocol is defined in RFC 1436, published March 1993.',
		'A "gopher hole" is the colloquial term for a Gopher server\'s root menu.',
		'Veronica was a search engine for Gopher, analogous to Google for the web.',
		'Jughead was another Gopher search engine focused on single-server indexing.',
		'In 1993, the University of Minnesota briefly tried to charge licensing fees for Gopher - accelerating the web\'s adoption.',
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
	 * Public API
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Converts a UTF-8 string to 7-bit ASCII using a translation table.
	 *
	 * Common Unicode characters are mapped to ASCII equivalents; anything
	 * that remains above 0x7F is stripped so the output is safe for Gopher
	 * clients that do not handle multi-byte encodings.
	 *
	 * @param string $text Input UTF-8 text.
	 * @return string Pure 7-bit ASCII text.
	 */
	public function to_ascii( string $text ): string {
		$text = str_replace( array_keys( self::ASCII_MAP ), array_values( self::ASCII_MAP ), $text );
		return (string) preg_replace( '/[^\x00-\x7F]/', '', $text );
	}

	/**
	 * Routes a Gopher selector to its content. Entry point shared by the
	 * socket daemon and the REST endpoint.
	 *
	 * All output is passed through to_ascii() before being returned, so
	 * responses are always pure 7-bit ASCII as required by RFC 1436.
	 *
	 * @param string $selector Raw selector from the Gopher client.
	 * @param string $host     Hostname to embed in menu lines.
	 * @param int    $port     Port to embed in menu lines.
	 * @return string Gopher wire-format response (CRLF terminated).
	 */
	public function dispatch( string $selector, string $host = '', int $port = 7070 ): string {
		return $this->to_ascii( $this->route( $selector, $host, $port ) );
	}

	/**
	 * Internal routing logic. Returns raw UTF-8 output before the ASCII pass.
	 *
	 * @param string $selector Raw selector from the Gopher client.
	 * @param string $host     Hostname to embed in menu lines.
	 * @param int    $port     Port to embed in menu lines.
	 * @return string Gopher wire-format response.
	 */
	private function route( string $selector, string $host = '', int $port = 7070 ): string {
		if ( '' === $host ) {
			$host = (string) wp_parse_url( (string) get_option( 'siteurl' ), PHP_URL_HOST );
		}
		if ( 0 === $port ) {
			$port = (int) get_option( 'gopherpress_port', GOPHERPRESS_DEFAULT_PORT );
		}

		/*
		 * Type 7 (search): client sends "base_selector\tsearch_query".
		 * Split before sanitize_selector() so the tab is not trimmed away.
		 */
		$tab_pos = strpos( $selector, "\t" );
		if ( false !== $tab_pos ) {
			$base  = ltrim( substr( $selector, 0, $tab_pos ), '/' );
			$query = sanitize_text_field( substr( $selector, $tab_pos + 1 ) );
			if ( 'search' === $base ) {
				return $this->build_search_results( $query, $host, $port );
			}
		}

		// Sanitize selector.
		$selector = $this->sanitize_selector( $selector );

		// Root.
		if ( '' === $selector || '/' === $selector ) {
			return $this->build_root_menu( $host, $port );
		}

		// Recent posts.
		if ( 'recent' === $selector ) {
			$posts = get_posts( // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.get_posts_get_posts
				array(
					'numberposts'      => 10,
					'post_status'      => 'publish',
					'has_password'     => false,
					'no_found_rows'    => true,
					'suppress_filters' => false,
				)
			);
			return $this->build_post_list( $posts, 'Recent Posts', $host, $port );
		}

		// Category list.
		if ( 'categories' === $selector ) {
			return $this->build_category_menu( $host, $port );
		}

		// Posts in a category.
		if ( preg_match( '/^category\/([a-z0-9_-]+)$/', $selector, $m ) ) {
			$cat   = get_category_by_slug( $m[1] );
			$posts = $cat instanceof \WP_Term
				? get_posts( // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.get_posts_get_posts
					array(
						'numberposts'      => 50,
						'category'         => $cat->term_id,
						'post_status'      => 'publish',
						'has_password'     => false,
						'no_found_rows'    => true,
						'suppress_filters' => false,
					)
				)
				: array();
			return $this->build_post_list( $posts, $cat instanceof \WP_Term ? $cat->name : 'Category', $host, $port );
		}

		// Individual post by ID.
		if ( preg_match( '/^post\/(\d+)$/', $selector, $m ) ) {
			$post = get_post( (int) $m[1] );
			if ( $post instanceof \WP_Post && 'publish' === $post->post_status && '' === $post->post_password ) {
				return $this->build_post_document( $post, $host, $port );
			}
			return $this->error_response( 'Post not found.' );
		}

		// Individual post by slug.
		if ( preg_match( '/^post\/([a-z0-9_-]+)$/', $selector, $m ) ) {
			$post = get_page_by_path( $m[1], OBJECT, 'post' );
			if ( $post instanceof \WP_Post && 'publish' === $post->post_status ) {
				return $this->build_post_document( $post, $host, $port );
			}
			return $this->error_response( 'Post not found.' );
		}

		// Archives root.
		if ( 'archives' === $selector ) {
			return $this->build_archives_menu( $host, $port );
		}

		// Archives by year.
		if ( preg_match( '/^archives\/(\d{4})$/', $selector, $m ) ) {
			return $this->build_archive_year_menu( (int) $m[1], $host, $port );
		}

		// Archives by year/month.
		if ( preg_match( '/^archives\/(\d{4})\/(\d{2})$/', $selector, $m ) ) {
			$year  = (int) $m[1];
			$month = (int) $m[2];
			$posts = get_posts( // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.get_posts_get_posts
				array(
					'numberposts'      => 100,
					'year'             => $year,
					'monthnum'         => $month,
					'post_status'      => 'publish',
					'has_password'     => false,
					'no_found_rows'    => true,
					'suppress_filters' => false,
				)
			);
			$title = gmdate( 'F Y', (int) mktime( 0, 0, 0, $month, 1, $year ) );
			return $this->build_post_list( $posts, $title, $host, $port );
		}

		// Tag list.
		if ( 'tags' === $selector ) {
			return $this->build_tag_menu( $host, $port );
		}

		// Posts by tag.
		if ( preg_match( '/^tag\/([a-z0-9_-]+)$/', $selector, $m ) ) {
			$tag   = get_term_by( 'slug', $m[1], 'post_tag' );
			$posts = $tag instanceof \WP_Term
				? get_posts( // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.get_posts_get_posts
					array(
						'numberposts'      => 50,
						'tag_id'           => $tag->term_id,
						'post_status'      => 'publish',
						'has_password'     => false,
						'no_found_rows'    => true,
						'suppress_filters' => false,
					)
				)
				: array();
			return $this->build_post_list( $posts, $tag instanceof \WP_Term ? $tag->name : 'Tag', $host, $port );
		}

		// Author list.
		if ( 'authors' === $selector ) {
			return $this->build_author_menu( $host, $port );
		}

		// Posts by author.
		if ( preg_match( '/^author\/([a-z0-9_-]+)$/', $selector, $m ) ) {
			$user  = get_user_by( 'slug', $m[1] );
			$posts = $user instanceof \WP_User
				? get_posts( // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.get_posts_get_posts
					array(
						'numberposts'      => 50,
						'author'           => $user->ID,
						'post_status'      => 'publish',
						'has_password'     => false,
						'no_found_rows'    => true,
						'suppress_filters' => false,
					)
				)
				: array();
			$name  = $user instanceof \WP_User ? $user->display_name : 'Author';
			return $this->build_post_list( $posts, $name, $host, $port );
		}

		// About page.
		if ( 'about' === $selector ) {
			return $this->build_about_page( $host, $port );
		}

		// Easter eggs.
		if ( 'gopher' === $selector ) {
			return $this->build_ascii_gopher();
		}

		if ( 'about-gopher' === $selector || 'secret' === $selector ) {
			return $this->build_gopher_history();
		}

		return $this->error_response( 'Selector not found: ' . $selector );
	}

	/**
	 * Returns a random fun fact about the Gopher protocol.
	 *
	 * @return string
	 */
	public function random_fun_fact(): string {
		return $this->fun_facts[ array_rand( $this->fun_facts ) ];
	}

	/**
	 * Renders the root menu as plain text (no host/port links) for the
	 * managed-hosting fallback viewer in the admin UI.
	 *
	 * @return string
	 */
	public function render_root_menu_text(): string {
		return $this->build_root_menu( 'yoursite.com', 7070 );
	}

	/**
	 * -------------------------------------------------------------------------
	 * Menu builders
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Builds the root Gopher menu.
	 *
	 * @param string $host Hostname.
	 * @param int    $port Port.
	 * @return string
	 */
	public function build_root_menu( string $host, int $port ): string {
		$out   = '';
		$name  = (string) get_bloginfo( 'name' );
		$desc  = (string) get_bloginfo( 'description' );
		$count = (int) wp_count_posts()->publish;

		// Banner.
		foreach ( $this->get_banner_lines() as $line ) {
			$out .= $this->info( $line );
		}
		$out .= $this->info( '' );
		$out .= $this->info( $name );
		if ( '' !== $desc ) {
			$out .= $this->info( $desc );
		}
		$out .= $this->info( sprintf( 'Posts: %d  |  Serving the web since 1991.', $count ) );
		$out .= $this->info( '' );
		$out .= $this->info( $this->hr() );
		$out .= $this->info( '' );

		// Navigation.
		$out .= $this->menu_line( '1', '> Recent Posts', 'recent', $host, $port );
		$out .= $this->menu_line( '1', '> All Categories', 'categories', $host, $port );
		$out .= $this->menu_line( '1', '> Tags', 'tags', $host, $port );
		$out .= $this->menu_line( '1', '> Authors', 'authors', $host, $port );
		$out .= $this->menu_line( '1', '> Archives', 'archives', $host, $port );
		$out .= $this->menu_line( '7', '> Search', 'search', $host, $port );
		$out .= $this->menu_line( '0', '> About This Site', 'about', $host, $port );
		$out .= $this->menu_line( '0', '> About the Gopher Protocol', 'about-gopher', $host, $port );
		$out .= $this->info( '' );

		// Fortune.
		$out .= $this->info( $this->hr( '--- TODAY\'S FORTUNE ' ) );
		$out .= $this->info( '' );
		$out .= $this->info( $this->fortunes[ array_rand( $this->fortunes ) ] );
		$out .= $this->info( '' );

		// Footer.
		$out .= $this->info( $this->hr() );
		$out .= $this->info( 'Built with GopherPress - Because the web peaked in 1991.' );
		$out .= $this->info( sprintf( 'gopher://%s:%d/', $host, $port ) );

		$out .= '.' . self::EOL;
		return $out;
	}

	/**
	 * Builds a post list menu.
	 *
	 * @param \WP_Post[] $posts List of posts.
	 * @param string     $title Section heading.
	 * @param string     $host  Hostname.
	 * @param int        $port  Port.
	 * @return string
	 */
	public function build_post_list( array $posts, string $title, string $host, int $port ): string {
		$out  = '';
		$out .= $this->info( $this->hr() );
		$out .= $this->info( '  ' . strtoupper( $title ) );
		$out .= $this->info( $this->hr() );
		$out .= $this->info( '' );

		if ( empty( $posts ) ) {
			$out .= $this->info( '  (No posts found.)' );
		} else {
			foreach ( $posts as $post ) {
				$prefix  = has_tag( 'featured', $post ) ? '* ' : '  ';
				$date    = get_the_date( 'Y-m-d', $post );
				$display = sprintf( '%s%s  [%s]', $prefix, $post->post_title, $date );
				$out    .= $this->menu_line( '0', $display, 'post/' . $post->ID, $host, $port );
			}
		}

		$out .= $this->info( '' );
		$out .= $this->menu_line( '1', '<< Back to Root', '', $host, $port );
		$out .= '.' . self::EOL;
		return $out;
	}

	/**
	 * Builds the category list menu.
	 *
	 * @param string $host Hostname.
	 * @param int    $port Port.
	 * @return string
	 */
	public function build_category_menu( string $host, int $port ): string {
		$cats = get_categories( array( 'hide_empty' => true ) );
		$out  = '';
		$out .= $this->info( $this->hr() );
		$out .= $this->info( '  CATEGORIES' );
		$out .= $this->info( $this->hr() );
		$out .= $this->info( '' );

		if ( empty( $cats ) ) {
			$out .= $this->info( '  (No categories found.)' );
		} else {
			foreach ( $cats as $cat ) {
				if ( ! $cat instanceof \WP_Term ) {
					continue;
				}
				$display = sprintf( '  %s  (%d posts)', $cat->name, $cat->count );
				$out    .= $this->menu_line( '1', $display, 'category/' . $cat->slug, $host, $port );
			}
		}

		$out .= $this->info( '' );
		$out .= $this->menu_line( '1', '<< Back to Root', '', $host, $port );
		$out .= '.' . self::EOL;
		return $out;
	}

	/**
	 * Builds the tag list menu.
	 *
	 * @param string $host Hostname.
	 * @param int    $port Port.
	 * @return string
	 */
	public function build_tag_menu( string $host, int $port ): string {
		$tags = get_tags( array( 'hide_empty' => true ) );
		$out  = '';
		$out .= $this->info( $this->hr() );
		$out .= $this->info( '  TAGS' );
		$out .= $this->info( $this->hr() );
		$out .= $this->info( '' );

		if ( empty( $tags ) ) {
			$out .= $this->info( '  (No tags found.)' );
		} else {
			foreach ( $tags as $tag ) {
				if ( ! $tag instanceof \WP_Term ) {
					continue;
				}
				$display = sprintf( '  %s  (%d posts)', $tag->name, $tag->count );
				$out    .= $this->menu_line( '1', $display, 'tag/' . $tag->slug, $host, $port );
			}
		}

		$out .= $this->info( '' );
		$out .= $this->menu_line( '1', '<< Back to Root', '', $host, $port );
		$out .= '.' . self::EOL;
		return $out;
	}

	/**
	 * Builds the author list menu.
	 *
	 * @param string $host Hostname.
	 * @param int    $port Port.
	 * @return string
	 */
	public function build_author_menu( string $host, int $port ): string {
		$users = get_users(
			array(
				'who'                 => 'authors',
				'has_published_posts' => true,
			)
		);
		$out   = '';
		$out  .= $this->info( $this->hr() );
		$out  .= $this->info( '  AUTHORS' );
		$out  .= $this->info( $this->hr() );
		$out  .= $this->info( '' );

		if ( empty( $users ) ) {
			$out .= $this->info( '  (No authors found.)' );
		} else {
			foreach ( $users as $user ) {
				if ( ! $user instanceof \WP_User ) {
					continue;
				}
				$display = sprintf( '  %s', $user->display_name );
				$out    .= $this->menu_line( '1', $display, 'author/' . $user->user_nicename, $host, $port );
			}
		}

		$out .= $this->info( '' );
		$out .= $this->menu_line( '1', '<< Back to Root', '', $host, $port );
		$out .= '.' . self::EOL;
		return $out;
	}

	/**
	 * Builds the archives root menu (list of years).
	 *
	 * @param string $host Hostname.
	 * @param int    $port Port.
	 * @return string
	 */
	public function build_archives_menu( string $host, int $port ): string {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$years = $wpdb->get_col( "SELECT DISTINCT YEAR(post_date) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_password = '' ORDER BY post_date DESC" );

		$out  = '';
		$out .= $this->info( $this->hr() );
		$out .= $this->info( '  ARCHIVES' );
		$out .= $this->info( $this->hr() );
		$out .= $this->info( '' );

		if ( empty( $years ) ) {
			$out .= $this->info( '  (No archives found.)' );
		} else {
			foreach ( $years as $year ) {
				$out .= $this->menu_line( '1', '  ' . $year, 'archives/' . $year, $host, $port );
			}
		}

		$out .= $this->info( '' );
		$out .= $this->menu_line( '1', '<< Back to Root', '', $host, $port );
		$out .= '.' . self::EOL;
		return $out;
	}

	/**
	 * Builds an archive year menu (list of months with posts).
	 *
	 * @param int    $year Year.
	 * @param string $host Hostname.
	 * @param int    $port Port.
	 * @return string
	 */
	public function build_archive_year_menu( int $year, string $host, int $port ): string {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$months = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT MONTH(post_date) AS month, COUNT(*) AS count FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_password = '' AND YEAR(post_date) = %d GROUP BY MONTH(post_date) ORDER BY post_date DESC",
				$year
			)
		);

		$out  = '';
		$out .= $this->info( $this->hr() );
		$out .= $this->info( '  ARCHIVES: ' . $year );
		$out .= $this->info( $this->hr() );
		$out .= $this->info( '' );

		if ( empty( $months ) ) {
			$out .= $this->info( '  (No posts found for this year.)' );
		} else {
			foreach ( $months as $row ) {
				$month_num  = (int) $row->month;
				$month_name = gmdate( 'F', (int) mktime( 0, 0, 0, $month_num, 1, $year ) );
				$display    = sprintf( '  %s %d  (%d posts)', $month_name, $year, (int) $row->count );
				$selector   = sprintf( 'archives/%d/%02d', $year, $month_num );
				$out       .= $this->menu_line( '1', $display, $selector, $host, $port );
			}
		}

		$out .= $this->info( '' );
		$out .= $this->menu_line( '1', '<< Back to Archives', 'archives', $host, $port );
		$out .= '.' . self::EOL;
		return $out;
	}

	/**
	 * -------------------------------------------------------------------------
	 * Document builders
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Builds a plain-text Gopher document for a single post.
	 *
	 * @param \WP_Post $post Post object.
	 * @param string   $host Hostname.
	 * @param int      $port Port.
	 * @return string
	 */
	public function build_post_document( \WP_Post $post, string $host, int $port ): string {
		$author   = get_the_author_meta( 'display_name', (int) $post->post_author );
		$date     = get_the_date( 'Y-m-d', $post );
		$cats     = wp_get_post_categories( $post->ID, array( 'fields' => 'names' ) );
		$cat_name = is_array( $cats ) && ! empty( $cats ) ? implode( ', ', $cats ) : 'Uncategorized';
		$words    = str_word_count( wp_strip_all_tags( $post->post_content ) );
		$mins     = max( 1, (int) ceil( $words / 200 ) );
		$comments = 0 === (int) $post->comment_count ? '[crickets]' : '[' . $post->comment_count . ' comments]';
		$featured = has_tag( 'featured', $post ) ? '*  FEATURED  *' . self::EOL : '';

		/*
		 * Render Gutenberg blocks to HTML, then convert to plaintext.
		 * We use do_blocks() + wptexturize() + wpautop() rather than the
		 * full the_content filter chain, which can require a live $wp_query
		 * context (unavailable when running inside the CLI daemon).
		 */
		$html = do_blocks( $post->post_content );
		$html = wptexturize( $html );
		$html = wpautop( $html );
		$body = $this->html_to_plaintext( $html, $this->get_wrap() );

		// Title as figlet h1 art.
		$out  = Figlet::render_heading( $post->post_title, 1, $this->get_wrap() ) . self::EOL;
		$out .= self::EOL;
		if ( '' !== $featured ) {
			$out .= $featured;
		}
		$out .= sprintf( 'By %s  |  %s  |  %s  |  ~%d min read  |  %s', $author, $date, $cat_name, $mins, $comments ) . self::EOL;
		$out .= $this->hr() . self::EOL;
		$out .= self::EOL;

		/*
		 * Featured image (post thumbnail — not embedded in post content),
		 * rendered as aalib ASCII art and placed just below the title/byline.
		 */
		if ( has_post_thumbnail( $post->ID ) ) {
			$thumb_url = (string) get_the_post_thumbnail_url( $post->ID, 'full' );
			if ( '' !== $thumb_url ) {
				$out .= trim( $this->render_image( $thumb_url, $post->post_title ) ) . self::EOL;
				$out .= self::EOL;
			}
		}

		$out .= $body . self::EOL;
		$out .= self::EOL;
		$out .= $this->hr() . self::EOL;

		// Navigation links.
		$prev = get_previous_post();
		$next = get_next_post();
		if ( $prev instanceof \WP_Post ) {
			$out .= sprintf( '[LINK: << Older: %s -> post/%d]', $prev->post_title, $prev->ID ) . self::EOL;
		}
		if ( $next instanceof \WP_Post ) {
			$out .= sprintf( '[LINK: Newer: %s -> post/%d]', $next->post_title, $next->ID ) . self::EOL;
		}
		$out .= '[LINK: << Back to Recent Posts -> recent]' . self::EOL;
		$out .= self::EOL;
		$out .= $this->hr() . self::EOL;
		$out .= sprintf( 'Served with love by GopherPress  |  gopher://%s:%d/', $host, $port ) . self::EOL;

		$out .= '.' . self::EOL;
		return $out;
	}

	/**
	 * Builds the About page document.
	 *
	 * @param string $host Hostname.
	 * @param int    $port Port.
	 * @return string
	 */
	/**
	 * Builds a search results menu using the WordPress REST API internally.
	 *
	 * Invoked for Type-7 selectors: "search\t{query}".
	 *
	 * @param string $query Search query string (already sanitized).
	 * @param string $host  Hostname for menu lines.
	 * @param int    $port  Port for menu lines.
	 * @return string Gopher wire-format response.
	 */
	public function build_search_results( string $query, string $host, int $port ): string {
		$out  = '';
		$out .= $this->info( sprintf( 'Search: %s', $query ) );
		$out .= $this->info( $this->hr() );
		$out .= $this->info( '' );

		if ( '' === $query ) {
			$out .= $this->info( 'No query provided.' );
			$out .= $this->info( '' );
			$out .= $this->menu_line( '1', '<< Back', '/', $host, $port );
			$out .= '.' . self::EOL;
			return $out;
		}

		$request = new \WP_REST_Request( 'GET', '/wp/v2/posts' );
		$request->set_param( 'search', $query );
		$request->set_param( 'per_page', 20 );
		$request->set_param( 'status', 'publish' );
		$request->set_param( '_fields', 'id,title' );

		$response = rest_do_request( $request );
		$posts    = $response->get_data();

		if ( $response->is_error() || ! is_array( $posts ) || 0 === count( $posts ) ) {
			$out .= $this->info( 'No results found.' );
		} else {
			foreach ( $posts as $post_data ) {
				$id    = (int) ( $post_data['id'] ?? 0 );
				$title = wp_strip_all_tags( (string) ( $post_data['title']['rendered'] ?? '' ) );
				if ( $id > 0 && '' !== $title ) {
					$out .= $this->menu_line( '0', $title, 'post/' . $id, $host, $port );
				}
			}
		}

		$out .= $this->info( '' );
		$out .= $this->menu_line( '1', '<< Back', '/', $host, $port );
		$out .= '.' . self::EOL;
		return $out;
	}

	/**
	 * Builds the About page document.
	 *
	 * @param string $host Hostname for menu lines.
	 * @param int    $port Port for menu lines.
	 * @return string Gopher wire-format response.
	 */
	public function build_about_page( string $host, int $port ): string {
		// Look for a static "about" page first.
		$page = get_page_by_path( 'about' );
		if ( $page instanceof \WP_Post && 'publish' === $page->post_status && '' === $page->post_password ) {
			return $this->build_post_document( $page, $host, $port );
		}

		$name = (string) get_bloginfo( 'name' );
		$desc = (string) get_bloginfo( 'description' );
		$url  = (string) get_option( 'siteurl' );

		$out  = $this->title_box( 'About ' . $name );
		$out .= self::EOL;
		if ( '' !== $desc ) {
			$out .= wordwrap( $desc, $this->get_wrap(), self::EOL, true ) . self::EOL;
			$out .= self::EOL;
		}
		$out .= 'Website: ' . $url . self::EOL;
		$out .= self::EOL;
		$out .= $this->hr() . self::EOL;
		$out .= 'Built with GopherPress - Because the web peaked in 1991.' . self::EOL;
		$out .= sprintf( 'gopher://%s:%d/', $host, $port ) . self::EOL;
		$out .= '.' . self::EOL;
		return $out;
	}

	/**
	 * -------------------------------------------------------------------------
	 * Easter eggs
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Returns a large ASCII gopher drawing.
	 *
	 * @return string
	 */
	public function build_ascii_gopher(): string {
		$art = <<<'ART'
            .  .
           / \/ \
          (  oo  )
          _\    /_
         /  \  /  \
        / /\ \/ /\ \
       ( (  \/  )  ) )
        \ \/    \/ /
         \/  /\  \/
          |_|  |_|
         /       \
        (  (   )  )
         \  ) (  /
          |_| |_|

   The best AI Attempt at Gopher ASCII Art(TM)

ART;

		$out  = $art . self::EOL;
		$out .= $this->hr() . self::EOL;
		$out .= 'You found the secret gopher.' . self::EOL;
		$out .= 'RFC 1436 - The Internet Gopher Protocol' . self::EOL;
		$out .= 'Published March 1993 by the University of Minnesota.' . self::EOL;
		$out .= self::EOL;
		$out .= '"A distributed document search and retrieval protocol."' . self::EOL;
		$out .= '                         -- The entire description of Gopher' . self::EOL;
		$out .= self::EOL;
		$out .= $this->hr() . self::EOL;
		$out .= '[LINK: << Back to Root -> /]' . self::EOL;
		$out .= '.' . self::EOL;

		return $out;
	}

	/**
	 * Returns a Gopher protocol history document.
	 *
	 * @return string
	 */
	public function build_gopher_history(): string {
		$out  = $this->title_box( 'The Gopher Protocol: A History' );
		$out .= self::EOL;
		$out .= 'THE ORIGIN' . self::EOL;
		$out .= $this->hr( '---- ' ) . self::EOL;
		$out .= wordwrap(
			'The Gopher protocol was developed in 1991 by a team at the University of Minnesota, led by Mark McCahill. It was designed as a simple, menu-driven way to distribute documents across the nascent internet - before the World Wide Web had taken hold.',
			$this->get_wrap(),
			self::EOL,
			true
		) . self::EOL;
		$out .= self::EOL;

		$out .= 'THE GOLDEN AGE (1991-1993)' . self::EOL;
		$out .= $this->hr( '---- ' ) . self::EOL;
		$out .= wordwrap(
			'Gopher spread rapidly. By 1993, over 10,000 servers were running worldwide. The protocol was simple: a client sends a selector (a path string), the server responds with a menu or a document. No HTML. No CSS. No JavaScript. Just text.',
			$this->get_wrap(),
			self::EOL,
			true
		) . self::EOL;
		$out .= self::EOL;
		$out .= wordwrap(
			'The ecosystem flourished: Veronica indexed gopherspace like a primitive Google, and Jughead let you search individual servers. Terminal users were happy.',
			$this->get_wrap(),
			self::EOL,
			true
		) . self::EOL;
		$out .= self::EOL;

		$out .= 'THE LICENSING CONTROVERSY (1993)' . self::EOL;
		$out .= $this->hr( '---- ' ) . self::EOL;
		$out .= wordwrap(
			'In February 1993, the University of Minnesota announced it might charge licensing fees for the use of Gopher server software. This sent shockwaves through the internet community.',
			$this->get_wrap(),
			self::EOL,
			true
		) . self::EOL;
		$out .= self::EOL;
		$out .= wordwrap(
			'CERN had just released the World Wide Web to the public domain. The contrast was stark. Developers began migrating to HTTP and HTML. Gopher\'s growth stalled. The web won.',
			$this->get_wrap(),
			self::EOL,
			true
		) . self::EOL;
		$out .= self::EOL;

		$out .= 'THE MODERN GOPHERSPACE' . self::EOL;
		$out .= $this->hr( '---- ' ) . self::EOL;
		$out .= wordwrap(
			'Gopher never fully died. A dedicated community of enthusiasts still maintains hundreds of Gopher servers. The protocol is simple enough that a single developer can implement a complete server in an afternoon - or a WordPress plugin in a day.',
			$this->get_wrap(),
			self::EOL,
			true
		) . self::EOL;
		$out .= self::EOL;
		$out .= wordwrap(
			'You are reading this over GopherPress. Welcome to the future of 1991.',
			$this->get_wrap(),
			self::EOL,
			true
		) . self::EOL;
		$out .= self::EOL;

		$out .= $this->hr() . self::EOL;
		$out .= '[LINK: << Back to Root -> /]' . self::EOL;
		$out .= '.' . self::EOL;

		return $out;
	}

	/**
	 * -------------------------------------------------------------------------
	 * Wire-format primitives
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Builds a single Gopher menu line.
	 *
	 * Format: {type}{display}\t{selector}\t{host}\t{port}\r\n
	 *
	 * @param string $type     Single-character type ('0', '1', 'i', '3', etc.).
	 * @param string $display  Text shown to the user.
	 * @param string $selector Path sent back to server on selection.
	 * @param string $host     Hostname.
	 * @param int    $port     Port.
	 * @return string
	 */
	public function menu_line( string $type, string $display, string $selector, string $host, int $port ): string {
		return $type . $display . "\t" . $selector . "\t" . $host . "\t" . $port . self::EOL;
	}

	/**
	 * Builds a Gopher info line (no link, just display text).
	 * Long lines are automatically wrapped and split into multiple info lines.
	 *
	 * @param string $text Text to display.
	 * @return string
	 */
	public function info( string $text ): string {
		if ( '' === $text ) {
			return 'i' . "\t" . 'fake' . "\t" . '(NULL)' . "\t" . '0' . self::EOL;
		}

		$out   = '';
		$lines = explode( "\n", wordwrap( $text, $this->get_wrap(), "\n", false ) );
		foreach ( $lines as $line ) {
			$out .= 'i' . $line . "\t" . 'fake' . "\t" . '(NULL)' . "\t" . '0' . self::EOL;
		}
		return $out;
	}

	/**
	 * Returns a Gopher error response.
	 *
	 * @param string $message Error message.
	 * @return string
	 */
	public function error_response( string $message ): string {
		return '3' . $message . "\t" . 'error' . "\t" . 'error.host' . "\t" . '0' . self::EOL . '.' . self::EOL;
	}

	/**
	 * -------------------------------------------------------------------------
	 * HTML → plaintext
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Converts HTML content to Gopher-friendly plain text.
	 *
	 * @param string $html  HTML string to convert.
	 * @param int    $width Wrap width in characters.
	 * @return string
	 */
	public function html_to_plaintext( string $html, int $width = self::WRAP ): string {
		// Remove shortcodes.
		$text = strip_shortcodes( $html );

		/*
		 * HTML tables → Unicode box-drawing (before other tag processing).
		 * Wrapped in verbatim sentinels so the wordwrap pass skips them.
		 */
		$text = preg_replace_callback(
			'/<table[^>]*>(.*?)<\/table>/is',
			function ( array $matches ): string {
				return "\n\n\x02VERBATIM\x02" . $this->table_to_ascii( $matches[1] ) . "\x02/VERBATIM\x02\n\n";
			},
			$text
		) ?? $text;

		/*
		 * Pre blocks → fenced text (before other processing to preserve content).
		 * Wrapped in verbatim sentinels so the wordwrap pass skips them.
		 */
		$text = preg_replace_callback(
			'/<pre[^>]*>(.*?)<\/pre>/is',
			static function ( array $matches ): string {
				$code  = html_entity_decode( wp_strip_all_tags( $matches[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$code  = rtrim( $code );
				$fence = str_repeat( '-', 40 );
				return "\n\n\x02VERBATIM\x02" . $fence . "\n" . $code . "\n" . $fence . "\x02/VERBATIM\x02\n\n";
			},
			$text
		) ?? $text;

		// Inline code → backtick-wrapped.
		$text = preg_replace_callback(
			'/<code[^>]*>(.*?)<\/code>/is',
			static function ( array $matches ): string {
				$code = html_entity_decode( wp_strip_all_tags( $matches[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				return '`' . trim( $code ) . '`';
			},
			$text
		) ?? $text;

		// Video → [VIDEO: url].
		$text = preg_replace_callback(
			'/<video[^>]*>.*?<\/video>/is',
			static function ( array $matches ): string {
				if ( preg_match( '/src=["\']([^"\']*)["\']/', $matches[0], $m ) ) {
					return '[VIDEO: ' . $m[1] . ']';
				}
				return '[VIDEO]';
			},
			$text
		) ?? $text;

		// Audio → [AUDIO: url].
		$text = preg_replace_callback(
			'/<audio[^>]*>.*?<\/audio>/is',
			static function ( array $matches ): string {
				if ( preg_match( '/src=["\']([^"\']*)["\']/', $matches[0], $m ) ) {
					return '[AUDIO: ' . $m[1] . ']';
				}
				return '[AUDIO]';
			},
			$text
		) ?? $text;

		// Iframe → [EMBED: url].
		$text = preg_replace_callback(
			'/<iframe[^>]*>.*?<\/iframe>/is',
			static function ( array $matches ): string {
				if ( preg_match( '/src=["\']([^"\']*)["\']/', $matches[0], $m ) ) {
					return '[EMBED: ' . $m[1] . ']';
				}
				return '[EMBED]';
			},
			$text
		) ?? $text;

		// Figcaption → [Fig: caption].
		$text = preg_replace_callback(
			'/<figcaption[^>]*>(.*?)<\/figcaption>/is',
			static function ( array $matches ): string {
				$caption = trim( wp_strip_all_tags( $matches[1] ) );
				return '' !== $caption ? '[Fig: ' . $caption . ']' : '';
			},
			$text
		) ?? $text;

		/*
		 * Replace images with ASCII art (falls back to [IMAGE: alt]).
		 * Wrapped in verbatim sentinels so the wordwrap pass skips the art lines.
		 */
		$text = preg_replace_callback(
			'/<img[^>]+>/i',
			function ( array $matches ): string {
				$tag = $matches[0];
				$alt = '';
				$src = '';
				if ( preg_match( '/alt=["\']([^"\']*)["\']/', $tag, $m ) ) {
					$alt = $m[1];
				}
				if ( preg_match( '/src=["\']([^"\']*)["\']/', $tag, $m ) ) {
					$src = $m[1];
				}
				return "\n\n\x02VERBATIM\x02" . trim( $this->render_image( $src, $alt ) ) . "\x02/VERBATIM\x02\n\n";
			},
			$text
		) ?? $text;

		/*
		 * Headings — rendered as figlet ASCII art (h1–h3) or underlined plain text (h4–h6).
		 * Processed before link replacement so headings containing <a> tags have their
		 * inner HTML stripped cleanly (wp_strip_all_tags removes the <a>), rather than
		 * having [LINK: text -> url] substitutions fed into figlet.
		 * Wrapped in verbatim sentinels so the wordwrap pass skips the art lines.
		 */
		$text = preg_replace_callback(
			'/<h([1-6])[^>]*>(.*?)<\/h\1>/is',
			function ( array $matches ) use ( $width ): string {
				$level = (int) $matches[1];
				$inner = trim( wp_strip_all_tags( $matches[2] ) );
				if ( '' === $inner ) {
					return '';
				}
				return "\n\n\x02VERBATIM\x02" . Figlet::render_heading( $inner, $level, $width ) . "\x02/VERBATIM\x02\n\n";
			},
			$text
		) ?? $text;

		// Replace links with [LINK: text → url].
		$text = preg_replace_callback(
			'/<a[^>]+href=["\']([^"\']*)["\'][^>]*>(.*?)<\/a>/is',
			static function ( array $matches ): string {
				$url   = $matches[1];
				$label = wp_strip_all_tags( $matches[2] );
				$label = trim( $label );
				return '' !== $label ? '[LINK: ' . $label . ' -> ' . $url . ']' : '[LINK: ' . $url . ']';
			},
			$text
		) ?? $text;

		// Blockquote → lines indented with "> ".
		$text = preg_replace_callback(
			'/<blockquote[^>]*>(.*?)<\/blockquote>/is',
			static function ( array $matches ): string {
				$inner = trim( wp_strip_all_tags( $matches[1] ) );
				$inner = html_entity_decode( $inner, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$lines = explode( "\n", $inner );
				$lines = array_map( static fn( string $l ): string => '  > ' . trim( $l ), $lines );
				return "\n" . implode( "\n", $lines ) . "\n";
			},
			$text
		) ?? $text;

		// Ordered lists → numbered items.
		$text = preg_replace_callback(
			'/<ol[^>]*>(.*?)<\/ol>/is',
			static function ( array $matches ): string {
				$n   = 0;
				$out = preg_replace_callback(
					'/<li[^>]*>(.*?)<\/li>/is',
					static function ( array $m ) use ( &$n ): string {
						++$n;
						$item = trim( wp_strip_all_tags( $m[1] ) );
						return "\n  " . $n . '. ' . $item;
					},
					$matches[1]
				) ?? '';
				return "\n" . $out . "\n";
			},
			$text
		) ?? $text;

		// Unordered lists → bullet items.
		$text = preg_replace_callback(
			'/<ul[^>]*>(.*?)<\/ul>/is',
			static function ( array $matches ): string {
				$out = preg_replace_callback(
					'/<li[^>]*>(.*?)<\/li>/is',
					static function ( array $m ): string {
						$item = trim( wp_strip_all_tags( $m[1] ) );
						return "\n  * " . $item;
					},
					$matches[1]
				) ?? '';
				return "\n" . $out . "\n";
			},
			$text
		) ?? $text;

		// Block-level tags → newlines.
		$text = preg_replace( '/<\/?(p|div|li|blockquote|tr|figure)[^>]*>/i', "\n", $text ) ?? $text;
		$text = preg_replace( '/<br\s*\/?>/i', "\n", $text ) ?? $text;

		// Strip remaining tags.
		$text = wp_strip_all_tags( $text );

		// Decode entities.
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		// Normalise whitespace.
		$text = preg_replace( '/\r\n|\r/', "\n", $text ) ?? $text;
		$text = preg_replace( '/\n{3,}/', "\n\n", $text ) ?? $text;
		$text = trim( $text );

		/*
		 * Word-wrap each paragraph, skipping verbatim-sentinel blocks.
		 * Tables, pre/code fences, figlet art, and aalib images are wrapped in
		 * \x02VERBATIM\x02...\x02/VERBATIM\x02 sentinels earlier in this method
		 * so they land as their own "paragraph" and are never wordwrapped.
		 */
		$paras = explode( "\n\n", $text );
		$paras = array_map(
			static function ( string $p ) use ( $width ): string {
				if ( str_contains( $p, "\x02VERBATIM\x02" ) ) {
					return $p; // Pre-formatted block — preserve as-is.
				}
				return wordwrap( trim( $p ), $width, "\n", true );
			},
			$paras
		);
		$text  = implode( self::EOL . self::EOL, $paras );

		// Strip verbatim sentinels — content was already protected.
		$text = str_replace( array( "\x02VERBATIM\x02", "\x02/VERBATIM\x02" ), '', $text );

		return $text;
	}

	/**
	 * Converts HTML table markup to a Unicode box-drawing ASCII table.
	 *
	 * Parses tr/td/th structure, strips inner HTML, computes column widths,
	 * and renders with box-drawing characters (┌─┬─┐ / │ / ├─┼─┤ / └─┴─┘).
	 * Column widths are capped so the total table fits within WRAP characters.
	 *
	 * @param string $tbody_html Raw HTML inside &lt;table&gt;...&lt;/table&gt;.
	 * @return string ASCII table string, or empty string when no rows are found.
	 */
	private function table_to_ascii( string $tbody_html ): string {
		preg_match_all( '/<tr[^>]*>(.*?)<\/tr>/is', $tbody_html, $row_matches );

		$rows = array();
		foreach ( $row_matches[1] as $row_html ) {
			preg_match_all( '/<t[dh][^>]*>(.*?)<\/t[dh]>/is', $row_html, $cell_matches );
			$cells = array_map(
				static function ( string $cell ): string {
					$t = wp_strip_all_tags( $cell );
					$t = html_entity_decode( $t, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					return trim( (string) preg_replace( '/\s+/', ' ', $t ) );
				},
				$cell_matches[1]
			);
			if ( ! empty( $cells ) ) {
				$rows[] = $cells;
			}
		}

		if ( empty( $rows ) ) {
			return '';
		}

		// Determine column count and natural per-column widths.
		$ncols      = max( array_map( 'count', $rows ) );
		$col_widths = array_fill( 0, $ncols, 1 );
		foreach ( $rows as $cells ) {
			for ( $c = 0, $n = count( $cells ); $c < $n; $c++ ) {
				$len = mb_strlen( $cells[ $c ] );
				if ( $len > $col_widths[ $c ] ) {
					$col_widths[ $c ] = $len;
				}
			}
		}

		/*
		 * Cap column widths so the total table fits within WRAP.
		 * Total width = (ncols + 1) pipe chars + sum of (col_width + 2) per column.
		 */
		$available  = $this->get_wrap() - ( $ncols + 1 );
		$max_col    = max( 3, intdiv( $available, $ncols ) );
		$col_widths = array_map( static fn( int $w ): int => min( $w, $max_col ), $col_widths );

		// Build reusable border segments.
		$segs = array_map( static fn( int $w ): string => str_repeat( '─', $w + 2 ), $col_widths );
		$top  = '┌' . implode( '┬', $segs ) . '┐';
		$sep  = '├' . implode( '┼', $segs ) . '┤';
		$bot  = '└' . implode( '┴', $segs ) . '┘';

		$lines = array( $top );
		$nrows = count( $rows );
		foreach ( $rows as $i => $cells ) {
			$row = '│';
			for ( $c = 0; $c < $ncols; $c++ ) {
				$cell = $cells[ $c ] ?? '';
				if ( mb_strlen( $cell ) > $col_widths[ $c ] ) {
					$cell = mb_substr( $cell, 0, $col_widths[ $c ] - 1 ) . '…';
				}
				$pad  = $col_widths[ $c ] - mb_strlen( $cell );
				$row .= ' ' . $cell . str_repeat( ' ', $pad ) . ' │';
			}
			$lines[] = $row;
			if ( $i < $nrows - 1 ) {
				$lines[] = $sep;
			}
		}
		$lines[] = $bot;

		return implode( self::EOL, $lines );
	}

	/**
	 * -------------------------------------------------------------------------
	 * Formatting helpers
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Renders a post title inside an ASCII box.
	 *
	 * @param string $title Post title.
	 * @return string
	 */
	public function title_box( string $title ): string {
		$inner = mb_strlen( $title );
		$width = min( $this->get_wrap(), max( 40, $inner + 4 ) );
		$pad   = $this->mb_pad( $title, $width - 4 );
		$top   = '+' . str_repeat( '-', $width - 2 ) . '+' . self::EOL;
		$mid   = '| ' . $pad . ' |' . self::EOL;
		$bot   = '+' . str_repeat( '-', $width - 2 ) . '+' . self::EOL;
		return $top . $mid . $bot;
	}

	/**
	 * Returns a horizontal rule of $width characters.
	 *
	 * @param string $prefix Optional prefix text (e.g. '--- SECTION ').
	 * @return string
	 */
	public function hr( string $prefix = '' ): string {
		$len = $this->get_wrap() - mb_strlen( $prefix );
		return $prefix . str_repeat( '-', max( 0, $len ) );
	}

	/**
	 * Returns the GopherPress ASCII banner as an array of lines.
	 *
	 * @return string[]
	 */
	private function get_banner_lines(): array {
		$font = Figlet::load_flf( GOPHERPRESS_DIR . 'assets/standard.flf' );
		$name = (string) get_bloginfo( 'name' );
		$art  = $font ? Figlet::render( $name, $font ) : Figlet::render( $name, 'standard' );
		return array_merge( array( '' ), explode( "\n", $art ), array( '' ) );
	}

	/**
	 * -------------------------------------------------------------------------
	 * Selector sanitization
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Sanitizes a raw Gopher selector from the wire.
	 *
	 * @param string $selector Raw selector.
	 * @return string Sanitized selector.
	 */
	public function sanitize_selector( string $selector ): string {
		// Strip null bytes and line endings.
		$selector = str_replace( array( "\0", "\r", "\n" ), '', $selector );

		// Strip PHP and other stream wrapper prefixes.
		$selector = (string) preg_replace( '/^[a-zA-Z][a-zA-Z0-9+\-.]*:\/\//', '', $selector );
		$selector = (string) preg_replace( '/^data:/i', '', $selector );

		// Collapse path traversal sequences.
		$selector = (string) preg_replace( '/\.\.+\//', '', $selector );

		// Enforce maximum length.
		$selector = substr( $selector, 0, 256 );

		// Trim leading/trailing slashes and whitespace.
		return trim( $selector, "/ \t" );
	}

	/**
	 * -------------------------------------------------------------------------
	 * Image rendering
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Renders an image as ASCII art (aalib algorithm), or falls back to
	 * [IMAGE: alt] if GD is unavailable or the image cannot be resolved.
	 *
	 * @param string $src Image src URL.
	 * @param string $alt Alt text fallback.
	 * @return string ASCII art block, or [IMAGE: alt] placeholder.
	 */
	private function render_image( string $src, string $alt ): string {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			return $this->image_fallback( $alt );
		}

		$path = Aalib::resolve_path( $src );
		if ( false === $path ) {
			return $this->image_fallback( $alt );
		}

		$image = Aalib::load_image( $path );
		if ( false === $image ) {
			return $this->image_fallback( $alt );
		}

		$wrap = $this->get_wrap();
		$art  = Aalib::render( $image, $wrap );
		imagedestroy( $image );

		if ( '' === $art ) {
			return $this->image_fallback( $alt );
		}

		// Center the art block within the configured wrap width.
		$lines     = explode( "\n", $art );
		$art_width = max( 1, max( array_map( 'strlen', $lines ) ) );
		$pad       = max( 0, intdiv( $wrap - $art_width, 2 ) );
		if ( $pad > 0 ) {
			$prefix = str_repeat( ' ', $pad );
			$lines  = array_map(
				static fn( string $l ): string => '' !== $l ? $prefix . $l : '',
				$lines
			);
			$art    = implode( "\n", $lines );
		}

		$label = '' !== $alt ? $alt : basename( $src );
		return "\n[~ " . $label . " ~]\n" . $art . "\n";
	}

	/**
	 * Returns a plain-text image placeholder.
	 *
	 * @param string $alt Alt text.
	 * @return string
	 */
	private function image_fallback( string $alt ): string {
		return '' !== $alt ? '[IMAGE: ' . $alt . ']' : '[IMAGE]';
	}

	/**
	 * -------------------------------------------------------------------------
	 * Private helpers
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Multibyte-safe string padding (right-pad with spaces).
	 * Replaces mb_str_pad() which requires PHP 8.3.
	 *
	 * @param string $str   String to pad.
	 * @param int    $width Target width in characters.
	 * @return string
	 */
	private function mb_pad( string $str, int $width ): string {
		$pad = $width - mb_strlen( $str );
		return $pad > 0 ? $str . str_repeat( ' ', $pad ) : $str;
	}
}
