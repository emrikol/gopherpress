<?php
/**
 * Unit tests for GopherPress\Content.
 *
 * Covers: sanitize_selector, html_to_plaintext, table_to_ascii,
 * dispatch routing, menu/document builders, and wire-format primitives.
 *
 * No live WordPress stack is required — all WP functions are stubbed in
 * tests/bootstrap.php.
 *
 * @package GopherPress\Tests
 */

declare(strict_types=1);

namespace GopherPress\Tests;

use GopherPress\Content;
use PHPUnit\Framework\TestCase;
use WP_Post;
use WP_Term;
use WP_User;

/**
 * Tests for GopherPress\Content.
 */
final class ContentTest extends TestCase {

	/**
	 * @var Content
	 */
	private Content $content;

	/**
	 * Reset global state and get a fresh singleton before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		gp_reset_state();
		$this->content = Content::instance();
	}

	// =========================================================================
	// Wire-format primitives
	// =========================================================================

	/**
	 * menu_line() must produce: type + display + TAB + selector + TAB + host + TAB + port + CRLF.
	 *
	 * @return void
	 */
	public function test_menu_line_format(): void {
		$line = $this->content->menu_line( '1', 'Recent Posts', 'recent', 'example.com', 7070 );
		$this->assertSame( "1Recent Posts\trecent\texample.com\t7070\r\n", $line );
	}

	/**
	 * menu_line() works for type-0 (text document) links.
	 *
	 * @return void
	 */
	public function test_menu_line_type_zero(): void {
		$line = $this->content->menu_line( '0', 'About', 'about', 'host.test', 1234 );
		$this->assertSame( "0About\tabout\thost.test\t1234\r\n", $line );
	}

	/**
	 * info() on an empty string must produce the RFC 1436 null info line.
	 *
	 * @return void
	 */
	public function test_info_empty_string(): void {
		$line = $this->content->info( '' );
		$this->assertSame( "i\tfake\t(NULL)\t0\r\n", $line );
	}

	/**
	 * info() on a short string produces a single info line.
	 *
	 * @return void
	 */
	public function test_info_short_text(): void {
		$line = $this->content->info( 'Hello, world!' );
		$this->assertSame( "iHello, world!\tfake\t(NULL)\t0\r\n", $line );
	}

	/**
	 * info() wraps long text at 70 characters and splits into multiple lines.
	 * Uses space-separated words so wordwrap can find a break point.
	 *
	 * @return void
	 */
	public function test_info_long_text_wraps(): void {
		// 10 words of 8 chars = 89 chars with spaces, guaranteed to wrap at 70.
		$long = implode( ' ', array_fill( 0, 10, 'longlong' ) );
		$out  = $this->content->info( $long );
		$lines = explode( "\r\n", rtrim( $out, "\r\n" ) );
		$this->assertGreaterThan( 1, count( $lines ), 'Expected multiple info lines for long text' );
		foreach ( $lines as $l ) {
			$this->assertStringStartsWith( 'i', $l );
		}
	}

	// =========================================================================
	// get_wrap() / wrap width option
	// =========================================================================

	/**
	 * get_wrap() returns 70 when no option is set (default).
	 *
	 * @return void
	 */
	public function test_get_wrap_defaults_to_70(): void {
		$method = new \ReflectionMethod( Content::class, 'get_wrap' );
		$method->setAccessible( true );
		$this->assertSame( 70, $method->invoke( $this->content ) );
	}

	/**
	 * get_wrap() reads the gopherpress_wrap_width option.
	 *
	 * @return void
	 */
	public function test_get_wrap_reads_option(): void {
		$GLOBALS['gp_options']['gopherpress_wrap_width'] = 80;
		$method = new \ReflectionMethod( Content::class, 'get_wrap' );
		$method->setAccessible( true );
		$this->assertSame( 80, $method->invoke( $this->content ) );
	}

	/**
	 * get_wrap() clamps values below 1 to 1.
	 *
	 * @return void
	 */
	public function test_get_wrap_clamps_zero_to_one(): void {
		$GLOBALS['gp_options']['gopherpress_wrap_width'] = 0;
		$method = new \ReflectionMethod( Content::class, 'get_wrap' );
		$method->setAccessible( true );
		$this->assertSame( 1, $method->invoke( $this->content ) );
	}

	/**
	 * info() respects a custom wrap width from the option.
	 *
	 * With wrap=20, 3 words of 8 chars exceed the limit and must split.
	 *
	 * @return void
	 */
	public function test_info_wraps_at_custom_width(): void {
		$GLOBALS['gp_options']['gopherpress_wrap_width'] = 20;
		// "longlong longlong longlong" = 26 chars — must split at width 20.
		$out   = $this->content->info( 'longlong longlong longlong' );
		$lines = explode( "\r\n", rtrim( $out, "\r\n" ) );
		$this->assertGreaterThan( 1, count( $lines ), 'Expected multiple lines at wrap=20' );
	}

	/**
	 * error_response() must produce a type-3 Gopher error line followed by ".".
	 *
	 * @return void
	 */
	public function test_error_response_format(): void {
		$out = $this->content->error_response( 'Not found.' );
		$this->assertSame( "3Not found.\terror\terror.host\t0\r\n.\r\n", $out );
	}

	// =========================================================================
	// hr() and title_box()
	// =========================================================================

	/**
	 * hr() without a prefix returns exactly 70 '─' characters.
	 *
	 * @return void
	 */
	public function test_hr_default_width(): void {
		$hr = $this->content->hr();
		$this->assertSame( 70, mb_strlen( $hr ) );
		$this->assertStringContainsString( '-', $hr );
	}

	/**
	 * hr() with a prefix fills the remainder up to 70 chars.
	 *
	 * @return void
	 */
	public function test_hr_with_prefix(): void {
		$hr = $this->content->hr( '--- SECTION ' );
		$this->assertSame( 70, mb_strlen( $hr ) );
		$this->assertStringStartsWith( '--- SECTION ', $hr );
	}

	/**
	 * title_box() wraps a short title in ASCII box characters
	 * and produces exactly three CRLF-terminated lines.
	 *
	 * @return void
	 */
	public function test_title_box_structure(): void {
		$box   = $this->content->title_box( 'Hello' );
		$lines = explode( "\r\n", rtrim( $box, "\r\n" ) );
		$this->assertCount( 3, $lines );
		$this->assertStringStartsWith( '+', $lines[0] );
		$this->assertStringStartsWith( '|', $lines[1] );
		$this->assertStringStartsWith( '+', $lines[2] );
		$this->assertStringContainsString( 'Hello', $lines[1] );
	}

	/**
	 * title_box() minimum width is 40 characters.
	 *
	 * @return void
	 */
	public function test_title_box_minimum_width(): void {
		$box   = $this->content->title_box( 'Hi' );
		$lines = explode( "\r\n", rtrim( $box, "\r\n" ) );
		// Top line is '+' + (width-2) '-' + '+'.
		$this->assertSame( 40, mb_strlen( $lines[0] ) );
	}

	/**
	 * title_box() caps at 70 characters (WRAP) for very long titles.
	 *
	 * @return void
	 */
	public function test_title_box_max_width(): void {
		$box   = $this->content->title_box( str_repeat( 'A', 80 ) );
		$lines = explode( "\r\n", rtrim( $box, "\r\n" ) );
		$this->assertSame( 70, mb_strlen( $lines[0] ) );
	}

	// =========================================================================
	// sanitize_selector()
	// =========================================================================

	/**
	 * Null bytes, CR, and LF are stripped from selectors.
	 *
	 * @return void
	 */
	public function test_sanitize_strips_null_and_line_endings(): void {
		$clean = $this->content->sanitize_selector( "post/1\0\r\n" );
		$this->assertSame( 'post/1', $clean );
	}

	/**
	 * PHP stream-wrapper prefixes are removed.
	 *
	 * @return void
	 */
	public function test_sanitize_strips_php_wrapper(): void {
		$clean = $this->content->sanitize_selector( 'php://input' );
		$this->assertSame( 'input', $clean );
	}

	/**
	 * HTTP wrapper prefixes are removed.
	 *
	 * @return void
	 */
	public function test_sanitize_strips_http_wrapper(): void {
		$clean = $this->content->sanitize_selector( 'http://evil.com/path' );
		$this->assertSame( 'evil.com/path', $clean );
	}

	/**
	 * data: URI prefixes are removed.
	 *
	 * @return void
	 */
	public function test_sanitize_strips_data_uri(): void {
		$clean = $this->content->sanitize_selector( 'data:text/html,<h1>Hi</h1>' );
		$this->assertStringNotContainsString( 'data:', $clean );
	}

	/**
	 * Path traversal sequences are collapsed.
	 *
	 * @return void
	 */
	public function test_sanitize_strips_traversal(): void {
		$clean = $this->content->sanitize_selector( '../../../etc/passwd' );
		$this->assertStringNotContainsString( '../', $clean );
	}

	/**
	 * Long selectors are truncated at 256 characters.
	 *
	 * @return void
	 */
	public function test_sanitize_truncates_at_256(): void {
		$long  = str_repeat( 'a', 300 );
		$clean = $this->content->sanitize_selector( $long );
		$this->assertSame( 256, strlen( $clean ) );
	}

	/**
	 * Leading/trailing slashes and whitespace are trimmed.
	 *
	 * @return void
	 */
	public function test_sanitize_trims_slashes_and_whitespace(): void {
		$clean = $this->content->sanitize_selector( '  /recent/  ' );
		$this->assertSame( 'recent', $clean );
	}

	/**
	 * A clean selector passes through unchanged.
	 *
	 * @return void
	 */
	public function test_sanitize_passthrough_clean_selector(): void {
		$clean = $this->content->sanitize_selector( 'post/42' );
		$this->assertSame( 'post/42', $clean );
	}

	// =========================================================================
	// dispatch() — routing
	// =========================================================================

	/**
	 * Empty selector dispatches to the root menu (starts with a banner info line).
	 *
	 * @return void
	 */
	public function test_dispatch_root_empty_selector(): void {
		$out = $this->content->dispatch( '', 'example.com', 7070 );
		$this->assertStringContainsString( 'GopherPress', $out );
		$this->assertStringEndsWith( ".\r\n", $out );
	}

	/**
	 * "/" selector also routes to the root menu.
	 *
	 * @return void
	 */
	public function test_dispatch_root_slash_selector(): void {
		$out = $this->content->dispatch( '/', 'example.com', 7070 );
		$this->assertStringContainsString( 'GopherPress', $out );
	}

	/**
	 * "recent" dispatches to the post list with empty posts → "(No posts found.)".
	 *
	 * @return void
	 */
	public function test_dispatch_recent_empty(): void {
		$out = $this->content->dispatch( 'recent', 'example.com', 7070 );
		$this->assertStringContainsString( 'No posts found', $out );
	}

	/**
	 * "recent" with posts in global state lists those posts.
	 *
	 * @return void
	 */
	public function test_dispatch_recent_with_posts(): void {
		$p              = new WP_Post();
		$p->ID          = 1;
		$p->post_title  = 'My Test Post';
		$p->post_status = 'publish';
		$p->post_date   = '2024-06-01 12:00:00';

		$GLOBALS['gp_posts'] = array( $p );
		$GLOBALS['gp_post_count'] = (object) array( 'publish' => 1 );

		$out = $this->content->dispatch( 'recent', 'example.com', 7070 );
		$this->assertStringContainsString( 'My Test Post', $out );
	}

	/**
	 * "categories" with no categories → "(No categories found.)".
	 *
	 * @return void
	 */
	public function test_dispatch_categories_empty(): void {
		$out = $this->content->dispatch( 'categories', 'example.com', 7070 );
		$this->assertStringContainsString( 'No categories found', $out );
	}

	/**
	 * "categories" with a category present includes it in the menu.
	 *
	 * @return void
	 */
	public function test_dispatch_categories_with_entries(): void {
		$cat           = new WP_Term();
		$cat->term_id  = 5;
		$cat->name     = 'Technology';
		$cat->slug     = 'technology';
		$cat->count    = 3;

		$GLOBALS['gp_categories'] = array( $cat );

		$out = $this->content->dispatch( 'categories', 'example.com', 7070 );
		$this->assertStringContainsString( 'Technology', $out );
	}

	/**
	 * "category/{slug}" with a matching category returns post list for that category.
	 *
	 * @return void
	 */
	public function test_dispatch_category_slug_with_posts(): void {
		$cat           = new WP_Term();
		$cat->term_id  = 5;
		$cat->name     = 'Technology';
		$cat->slug     = 'technology';
		$cat->count    = 1;

		$p              = new WP_Post();
		$p->ID          = 10;
		$p->post_title  = 'A Tech Article';
		$p->post_status = 'publish';
		$p->post_date   = '2024-01-01 00:00:00';

		$GLOBALS['gp_categories']        = array( $cat );
		$GLOBALS['gp_posts']             = array( $p );
		$GLOBALS['gp_post_categories']   = array( 10 => array( 5 ) );

		$out = $this->content->dispatch( 'category/technology', 'example.com', 7070 );
		$this->assertStringContainsString( 'A Tech Article', $out );
	}

	/**
	 * "category/{slug}" with an unknown slug returns post list "(No posts found.)".
	 *
	 * @return void
	 */
	public function test_dispatch_category_slug_unknown(): void {
		$out = $this->content->dispatch( 'category/nope', 'example.com', 7070 );
		$this->assertStringContainsString( 'No posts found', $out );
	}

	/**
	 * "post/{id}" with a published post returns the post document.
	 *
	 * @return void
	 */
	public function test_dispatch_post_by_id_found(): void {
		$p              = new WP_Post();
		$p->ID          = 42;
		$p->post_title  = 'My Article';
		$p->post_status = 'publish';
		$p->post_content = 'Hello world.';
		$p->post_date   = '2024-03-01 00:00:00';

		$GLOBALS['gp_posts'] = array( $p );

		$out = $this->content->dispatch( 'post/42', 'example.com', 7070 );
		// Title is now figlet art — check body text and that it isn't an error response.
		$this->assertStringNotContainsString( '3Not found', $out );
		$this->assertStringContainsString( 'Hello world.', $out );
	}

	/**
	 * "post/{id}" for a non-existent ID returns an error response.
	 *
	 * @return void
	 */
	public function test_dispatch_post_by_id_not_found(): void {
		$out = $this->content->dispatch( 'post/999', 'example.com', 7070 );
		$this->assertStringStartsWith( '3', $out );
		$this->assertStringContainsString( 'not found', strtolower( $out ) );
	}

	/**
	 * "archives" with no posts returns "(No archives found.)".
	 *
	 * @return void
	 */
	public function test_dispatch_archives_empty(): void {
		$out = $this->content->dispatch( 'archives', 'example.com', 7070 );
		$this->assertStringContainsString( 'No archives found', $out );
	}

	/**
	 * "archives" with posts lists the correct year.
	 *
	 * @return void
	 */
	public function test_dispatch_archives_with_posts(): void {
		$p              = new WP_Post();
		$p->ID          = 1;
		$p->post_status = 'publish';
		$p->post_date   = '2023-05-10 00:00:00';
		$GLOBALS['gp_posts'] = array( $p );

		$out = $this->content->dispatch( 'archives', 'example.com', 7070 );
		$this->assertStringContainsString( '2023', $out );
	}

	/**
	 * "archives/{year}" with posts for that year lists months.
	 *
	 * @return void
	 */
	public function test_dispatch_archives_year(): void {
		$p              = new WP_Post();
		$p->ID          = 1;
		$p->post_status = 'publish';
		$p->post_date   = '2023-07-15 00:00:00';
		$GLOBALS['gp_posts'] = array( $p );

		$out = $this->content->dispatch( 'archives/2023', 'example.com', 7070 );
		$this->assertStringContainsString( 'July', $out );
	}

	/**
	 * "archives/{year}/{month}" returns the post list for that period.
	 *
	 * @return void
	 */
	public function test_dispatch_archives_year_month(): void {
		$p              = new WP_Post();
		$p->ID          = 1;
		$p->post_title  = 'Summer Post';
		$p->post_status = 'publish';
		$p->post_date   = '2023-07-20 00:00:00';
		$GLOBALS['gp_posts'] = array( $p );

		$out = $this->content->dispatch( 'archives/2023/07', 'example.com', 7070 );
		$this->assertStringContainsString( 'Summer Post', $out );
	}

	/**
	 * "about" with no "about" page in global state returns an auto-generated doc.
	 *
	 * @return void
	 */
	public function test_dispatch_about_fallback(): void {
		$out = $this->content->dispatch( 'about', 'example.com', 7070 );
		$this->assertStringContainsString( 'About', $out );
		$this->assertStringEndsWith( ".\r\n", $out );
	}

	/**
	 * "about" with a published "about" page renders that page's content.
	 *
	 * @return void
	 */
	public function test_dispatch_about_with_static_page(): void {
		$p               = new WP_Post();
		$p->ID           = 99;
		$p->post_title   = 'About Us';
		$p->post_content = 'We are great.';
		$p->post_status  = 'publish';
		$p->post_type    = 'page';
		$p->post_name    = 'about';
		$p->post_date    = '2024-01-01 00:00:00';

		$GLOBALS['gp_page_by_path']['about'] = $p;

		$out = $this->content->dispatch( 'about', 'example.com', 7070 );
		// Title is now figlet art — check page body text instead.
		$this->assertStringContainsString( 'We are great.', $out );
	}

	/**
	 * "gopher" selector returns the ASCII gopher easter egg.
	 *
	 * @return void
	 */
	public function test_dispatch_gopher_easter_egg(): void {
		$out = $this->content->dispatch( 'gopher', 'example.com', 7070 );
		$this->assertStringContainsString( 'secret gopher', $out );
	}

	/**
	 * "about-gopher" returns the Gopher history document.
	 *
	 * @return void
	 */
	public function test_dispatch_about_gopher(): void {
		$out = $this->content->dispatch( 'about-gopher', 'example.com', 7070 );
		$this->assertStringContainsString( 'University of Minnesota', $out );
	}

	/**
	 * "secret" is an alias for "about-gopher".
	 *
	 * @return void
	 */
	public function test_dispatch_secret_alias(): void {
		$out_ag = $this->content->dispatch( 'about-gopher', 'example.com', 7070 );
		$out_s  = $this->content->dispatch( 'secret', 'example.com', 7070 );
		$this->assertSame( $out_ag, $out_s );
	}

	/**
	 * Unknown selectors return a type-3 error response.
	 *
	 * @return void
	 */
	public function test_dispatch_unknown_selector_returns_error(): void {
		$out = $this->content->dispatch( 'totally/unknown/path', 'example.com', 7070 );
		$this->assertStringStartsWith( '3', $out );
	}

	/**
	 * dispatch() falls back to get_option('siteurl') for host when host is empty.
	 *
	 * @return void
	 */
	public function test_dispatch_uses_siteurl_when_host_empty(): void {
		$GLOBALS['gp_options']['siteurl'] = 'https://mysite.test';
		$out = $this->content->dispatch( 'gopher', '', 7070 );
		// Should not contain an empty host in menu lines.
		$this->assertStringNotContainsString( "\t\t", $out );
	}

	// =========================================================================
	// html_to_plaintext()
	// =========================================================================

	/**
	 * Plain text content passes through without modification (beyond wrap).
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_plain_text(): void {
		$out = $this->content->html_to_plaintext( 'Hello, world!' );
		$this->assertSame( 'Hello, world!', $out );
	}

	/**
	 * <p> tags are stripped, leaving the inner text.
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_strips_p_tags(): void {
		$out = $this->content->html_to_plaintext( '<p>Paragraph one.</p><p>Paragraph two.</p>' );
		$this->assertStringContainsString( 'Paragraph one.', $out );
		$this->assertStringContainsString( 'Paragraph two.', $out );
		$this->assertStringNotContainsString( '<p>', $out );
	}

	/**
	 * <img> with alt text produces [IMAGE: alt].
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_img_fallback(): void {
		$out = $this->content->html_to_plaintext( '<img src="https://example.com/pic.jpg" alt="A cool photo">' );
		$this->assertStringContainsString( '[IMAGE: A cool photo]', $out );
	}

	/**
	 * <img> without alt text produces [IMAGE].
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_img_no_alt(): void {
		$out = $this->content->html_to_plaintext( '<img src="https://example.com/pic.jpg">' );
		$this->assertStringContainsString( '[IMAGE]', $out );
	}

	/**
	 * <a href="...">text</a> produces [LINK: text → url].
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_anchor_link(): void {
		$out = $this->content->html_to_plaintext( '<a href="https://example.com">Click here</a>' );
		$this->assertStringContainsString( '[LINK: Click here -> https://example.com]', $out );
	}

	/**
	 * <video src="..."> produces [VIDEO: url].
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_video_with_src(): void {
		$out = $this->content->html_to_plaintext( '<video src="https://example.com/clip.mp4"></video>' );
		$this->assertStringContainsString( '[VIDEO: https://example.com/clip.mp4]', $out );
	}

	/**
	 * <video> with no src attribute anywhere produces [VIDEO].
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_video_no_src(): void {
		$out = $this->content->html_to_plaintext( '<video autoplay></video>' );
		$this->assertStringContainsString( '[VIDEO]', $out );
	}

	/**
	 * <audio src="..."> produces [AUDIO: url].
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_audio_with_src(): void {
		$out = $this->content->html_to_plaintext( '<audio src="https://example.com/song.mp3"></audio>' );
		$this->assertStringContainsString( '[AUDIO: https://example.com/song.mp3]', $out );
	}

	/**
	 * <iframe src="..."> produces [EMBED: url].
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_iframe(): void {
		$out = $this->content->html_to_plaintext( '<iframe src="https://youtube.com/embed/xyz"></iframe>' );
		$this->assertStringContainsString( '[EMBED: https://youtube.com/embed/xyz]', $out );
	}

	/**
	 * <figcaption> produces [Fig: caption text].
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_figcaption(): void {
		$out = $this->content->html_to_plaintext( '<figcaption>A diagram of things</figcaption>' );
		$this->assertStringContainsString( '[Fig: A diagram of things]', $out );
	}

	/**
	 * <blockquote> produces lines prefixed with "> ".
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_blockquote(): void {
		$out = $this->content->html_to_plaintext( '<blockquote>Wise words here.</blockquote>' );
		$this->assertStringContainsString( '> Wise words here.', $out );
	}

	/**
	 * <pre> blocks are fenced with dashes and the code is preserved verbatim.
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_pre_block(): void {
		$out = $this->content->html_to_plaintext( '<pre>echo "hello";</pre>' );
		$this->assertStringContainsString( '----------------------------------------', $out );
		$this->assertStringContainsString( 'echo "hello";', $out );
	}

	/**
	 * <code> tags are backtick-wrapped.
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_inline_code(): void {
		$out = $this->content->html_to_plaintext( 'Use <code>array_map()</code> here.' );
		$this->assertStringContainsString( '`array_map()`', $out );
	}

	/**
	 * <ol> items are numbered starting from 1.
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_ordered_list(): void {
		$html = '<ol><li>First</li><li>Second</li><li>Third</li></ol>';
		$out  = $this->content->html_to_plaintext( $html );
		$this->assertStringContainsString( '1. First', $out );
		$this->assertStringContainsString( '2. Second', $out );
		$this->assertStringContainsString( '3. Third', $out );
	}

	/**
	 * <ul> items are bulleted.
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_unordered_list(): void {
		$html = '<ul><li>Apple</li><li>Banana</li></ul>';
		$out  = $this->content->html_to_plaintext( $html );
		$this->assertStringContainsString( '* Apple', $out );
		$this->assertStringContainsString( '* Banana', $out );
	}

	/**
	 * HTML entities are decoded in the output.
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_decodes_entities(): void {
		$out = $this->content->html_to_plaintext( 'AT&amp;T &mdash; always &lt;great&gt;' );
		$this->assertStringContainsString( 'AT&T', $out );
		$this->assertStringContainsString( '—', $out );
	}

	/**
	 * Shortcodes are stripped before any other processing.
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_strips_shortcodes(): void {
		$out = $this->content->html_to_plaintext( '[gallery ids="1,2,3"] Some text.' );
		$this->assertStringNotContainsString( '[gallery', $out );
		$this->assertStringContainsString( 'Some text.', $out );
	}

	/**
	 * <h4> is plain text + "=" underline.
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_h4_underline(): void {
		$out = $this->content->html_to_plaintext( '<h4>Section Title</h4>' );
		$this->assertStringContainsString( 'Section Title', $out );
		$this->assertStringContainsString( '=', $out );
	}

	/**
	 * <h5> is plain text + "-" underline.
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_h5_underline(): void {
		$out = $this->content->html_to_plaintext( '<h5>Subsection</h5>' );
		$this->assertStringContainsString( 'Subsection', $out );
		$this->assertStringContainsString( '-', $out );
	}

	/**
	 * Table HTML is converted to a Unicode box-drawing table.
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_table(): void {
		$html = '<table><tr><th>Name</th><th>Age</th></tr><tr><td>Alice</td><td>30</td></tr></table>';
		$out  = $this->content->html_to_plaintext( $html );
		$this->assertStringContainsString( '┌', $out );
		$this->assertStringContainsString( 'Name', $out );
		$this->assertStringContainsString( 'Alice', $out );
	}

	// =========================================================================
	// table_to_ascii() via html_to_plaintext
	// =========================================================================

	/**
	 * Empty table HTML produces no output (empty table_to_ascii returns empty string).
	 *
	 * @return void
	 */
	public function test_table_empty_produces_no_box(): void {
		$out = $this->content->html_to_plaintext( '<table></table>' );
		$this->assertStringNotContainsString( '┌', $out );
	}

	/**
	 * Single-column table renders one-column box.
	 *
	 * @return void
	 */
	public function test_table_single_column(): void {
		$html = '<table><tr><td>Cell A</td></tr><tr><td>Cell B</td></tr></table>';
		$out  = $this->content->html_to_plaintext( $html );
		$this->assertStringContainsString( 'Cell A', $out );
		$this->assertStringContainsString( 'Cell B', $out );
	}

	/**
	 * Long cell content is truncated and an ellipsis is appended.
	 *
	 * @return void
	 */
	public function test_table_long_cell_truncated(): void {
		$long_cell = str_repeat( 'A', 100 );
		$html      = '<table><tr><td>' . $long_cell . '</td><td>B</td><td>C</td></tr></table>';
		$out       = $this->content->html_to_plaintext( $html );
		// Truncated cell ends with ellipsis.
		$this->assertStringContainsString( '…', $out );
	}

	// =========================================================================
	// build_post_list() specifics
	// =========================================================================

	/**
	 * Posts tagged 'featured' get a "* " prefix in the menu listing.
	 *
	 * @return void
	 */
	public function test_build_post_list_featured_star(): void {
		$p              = new WP_Post();
		$p->ID          = 5;
		$p->post_title  = 'Featured Article';
		$p->post_status = 'publish';
		$p->post_date   = '2024-01-01 00:00:00';

		$GLOBALS['gp_posts']     = array( $p );
		$GLOBALS['gp_post_tags'] = array( 5 => array( 'featured' ) );

		$out = $this->content->dispatch( 'recent', 'example.com', 7070 );
		$this->assertStringContainsString( '* ', $out );
	}

	/**
	 * Posts with zero comments get "[crickets]" in the document.
	 *
	 * @return void
	 */
	public function test_build_post_document_crickets(): void {
		$p                = new WP_Post();
		$p->ID            = 7;
		$p->post_title    = 'Silent Post';
		$p->post_status   = 'publish';
		$p->post_content  = 'No one commented.';
		$p->post_date     = '2024-01-01 00:00:00';
		$p->comment_count = 0;

		$GLOBALS['gp_posts'] = array( $p );

		$out = $this->content->dispatch( 'post/7', 'example.com', 7070 );
		$this->assertStringContainsString( '[crickets]', $out );
	}

	/**
	 * Posts with comments show the count in the document.
	 *
	 * @return void
	 */
	public function test_build_post_document_comment_count(): void {
		$p                = new WP_Post();
		$p->ID            = 8;
		$p->post_title    = 'Active Post';
		$p->post_status   = 'publish';
		$p->post_content  = 'Many people commented.';
		$p->post_date     = '2024-01-01 00:00:00';
		$p->comment_count = 5;

		$GLOBALS['gp_posts'] = array( $p );

		$out = $this->content->dispatch( 'post/8', 'example.com', 7070 );
		$this->assertStringContainsString( '[5 comments]', $out );
	}

	/**
	 * Featured posts get the "*  FEATURED  *" banner in the document.
	 *
	 * @return void
	 */
	public function test_build_post_document_featured_banner(): void {
		$p              = new WP_Post();
		$p->ID          = 9;
		$p->post_title  = 'Epic Post';
		$p->post_status = 'publish';
		$p->post_content = 'Great content.';
		$p->post_date   = '2024-01-01 00:00:00';

		$GLOBALS['gp_posts']     = array( $p );
		$GLOBALS['gp_post_tags'] = array( 9 => array( 'featured' ) );

		$out = $this->content->dispatch( 'post/9', 'example.com', 7070 );
		$this->assertStringContainsString( '*  FEATURED  *', $out );
	}

	/**
	 * Navigation links appear when previous/next posts are set.
	 *
	 * @return void
	 */
	public function test_build_post_document_nav_links(): void {
		$p              = new WP_Post();
		$p->ID          = 11;
		$p->post_title  = 'Middle Post';
		$p->post_status = 'publish';
		$p->post_content = 'Content here.';
		$p->post_date   = '2024-01-01 00:00:00';

		$prev           = new WP_Post();
		$prev->ID       = 10;
		$prev->post_title = 'Old Post';

		$next           = new WP_Post();
		$next->ID       = 12;
		$next->post_title = 'New Post';

		$GLOBALS['gp_posts']        = array( $p );
		$GLOBALS['gp_previous_post'] = $prev;
		$GLOBALS['gp_next_post']     = $next;

		$out = $this->content->dispatch( 'post/11', 'example.com', 7070 );
		$this->assertStringContainsString( 'Old Post', $out );
		$this->assertStringContainsString( 'New Post', $out );
	}

	// =========================================================================
	// Verbatim sentinel — pre-formatted blocks must not be wordwrapped
	// =========================================================================

	/**
	 * A <pre> block with lines longer than the wrap width must not be broken.
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_pre_block_not_wordwrapped(): void {
		// 80-char line — exceeds default wrap of 70.
		$long_line = str_repeat( 'x', 80 );
		$out       = $this->content->html_to_plaintext( '<pre>' . $long_line . '</pre>' );
		// The long line must appear intact; no wrapping allowed inside a pre block.
		$this->assertStringContainsString( $long_line, $out );
	}

	/**
	 * A heading rendered via Figlet must not be wordwrapped mid-line.
	 *
	 * Figlet art contains lines up to 80 chars; they must survive html_to_plaintext
	 * unchanged. We verify that no verbatim sentinel leaks into the output.
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_heading_not_wordwrapped(): void {
		$out = $this->content->html_to_plaintext( '<h2>Hello</h2>' );
		// Sentinel bytes must be stripped from final output.
		$this->assertStringNotContainsString( "\x02VERBATIM\x02", $out );
		$this->assertStringNotContainsString( "\x02/VERBATIM\x02", $out );
		// Output must contain something recognisable from the heading.
		$this->assertNotEmpty( trim( $out ) );
	}

	/**
	 * An image fallback placeholder must not be wordwrapped.
	 *
	 * With GD unavailable the image falls back to [IMAGE: alt], which is a
	 * short string — but the sentinel must still be stripped cleanly.
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_image_sentinel_stripped(): void {
		$out = $this->content->html_to_plaintext( '<img src="https://example.com/img.jpg" alt="Test image">' );
		$this->assertStringNotContainsString( "\x02VERBATIM\x02", $out );
		$this->assertStringNotContainsString( "\x02/VERBATIM\x02", $out );
		$this->assertStringContainsString( 'Test image', $out );
	}

	// =========================================================================
	// build_post_document() — featured image
	// =========================================================================

	/**
	 * build_post_document() includes the featured image fallback when a
	 * thumbnail URL is set (GD unavailable → [IMAGE: title]).
	 *
	 * @return void
	 */
	public function test_build_post_document_shows_featured_image(): void {
		$p               = new WP_Post();
		$p->ID           = 50;
		$p->post_title   = 'My Post With Thumbnail';
		$p->post_status  = 'publish';
		$p->post_content = 'Body text here.';
		$p->post_date    = '2024-06-01 00:00:00';

		$GLOBALS['gp_posts']           = array( $p );
		$GLOBALS['gp_post_thumbnail']  = array( 50 => 'https://example.com/hero.jpg' );

		$out = $this->content->dispatch( 'post/50', 'example.com', 7070 );
		// GD is unavailable in unit tests, so render_image() falls back to [IMAGE: ...].
		// The image fallback must appear in the document.
		$this->assertMatchesRegularExpression( '/\[IMAGE.*\]/i', $out );
		// Body text must be present.
		$this->assertStringContainsString( 'Body text here.', $out );
	}

	/**
	 * build_post_document() omits the featured image section when no thumbnail is set.
	 *
	 * @return void
	 */
	public function test_build_post_document_no_featured_image_when_unset(): void {
		$p               = new WP_Post();
		$p->ID           = 51;
		$p->post_title   = 'Plain Post';
		$p->post_status  = 'publish';
		$p->post_content = 'Just text.';
		$p->post_date    = '2024-06-01 00:00:00';

		$GLOBALS['gp_posts'] = array( $p );
		// gp_post_thumbnail is empty — no thumbnail.

		$out = $this->content->dispatch( 'post/51', 'example.com', 7070 );
		$this->assertStringNotContainsString( '[IMAGE', $out );
	}

	// =========================================================================
	// Tags
	// =========================================================================

	/**
	 * dispatch('tags') returns a menu containing the tag name.
	 *
	 * @return void
	 */
	public function test_tags_selector_returns_tag_menu(): void {
		$tag           = new WP_Term();
		$tag->term_id  = 7;
		$tag->name     = 'PHP';
		$tag->slug     = 'php';
		$tag->count    = 4;
		$tag->taxonomy = 'post_tag';

		$GLOBALS['gp_tags'] = array( $tag );

		$out = $this->content->dispatch( 'tags', 'example.com', 7070 );
		$this->assertStringContainsString( 'PHP', $out );
	}

	/**
	 * dispatch('tag/php') returns the post list for that tag.
	 *
	 * @return void
	 */
	public function test_tag_by_slug_returns_post_list(): void {
		$tag           = new WP_Term();
		$tag->term_id  = 7;
		$tag->name     = 'PHP';
		$tag->slug     = 'php';
		$tag->count    = 1;
		$tag->taxonomy = 'post_tag';

		$p              = new WP_Post();
		$p->ID          = 20;
		$p->post_title  = 'PHP is great';
		$p->post_status = 'publish';
		$p->post_date   = '2024-06-01 00:00:00';
		$p->post_author = 1;

		$GLOBALS['gp_tags']      = array( $tag );
		$GLOBALS['gp_posts']     = array( $p );
		$GLOBALS['gp_post_tags'] = array( 20 => array( 7 ) );

		$out = $this->content->dispatch( 'tag/php', 'example.com', 7070 );
		$this->assertStringContainsString( 'PHP is great', $out );
	}

	/**
	 * dispatch('tags') with no gp_tags shows "(No tags found.)".
	 *
	 * @return void
	 */
	public function test_tags_selector_empty(): void {
		$out = $this->content->dispatch( 'tags', 'example.com', 7070 );
		$this->assertStringContainsString( 'No tags found', $out );
	}

	/**
	 * dispatch('tag/nonexistent') returns an empty post list.
	 *
	 * @return void
	 */
	public function test_unknown_tag_slug_returns_empty_list(): void {
		$out = $this->content->dispatch( 'tag/nonexistent', 'example.com', 7070 );
		$this->assertStringContainsString( 'No posts found', $out );
	}

	// =========================================================================
	// Authors
	// =========================================================================

	/**
	 * dispatch('authors') returns a menu with the author display name.
	 *
	 * @return void
	 */
	public function test_authors_selector_returns_author_menu(): void {
		$user                 = new WP_User();
		$user->ID             = 1;
		$user->display_name   = 'Jane Doe';
		$user->user_nicename  = 'jane';
		$user->user_login     = 'jane';

		$GLOBALS['gp_users'] = array( $user );

		$out = $this->content->dispatch( 'authors', 'example.com', 7070 );
		$this->assertStringContainsString( 'Jane Doe', $out );
	}

	/**
	 * dispatch('author/jane') returns the post list for that author.
	 *
	 * @return void
	 */
	public function test_author_by_nicename_returns_post_list(): void {
		$user                 = new WP_User();
		$user->ID             = 2;
		$user->display_name   = 'Jane Doe';
		$user->user_nicename  = 'jane';
		$user->user_login     = 'jane';

		$p              = new WP_Post();
		$p->ID          = 30;
		$p->post_title  = 'Jane\'s First Post';
		$p->post_status = 'publish';
		$p->post_date   = '2024-07-01 00:00:00';
		$p->post_author = 2;

		$GLOBALS['gp_users'] = array( $user );
		$GLOBALS['gp_posts'] = array( $p );

		$out = $this->content->dispatch( 'author/jane', 'example.com', 7070 );
		$this->assertStringContainsString( "Jane's First Post", $out );
	}

	/**
	 * dispatch('authors') with no gp_users shows "(No authors found.)".
	 *
	 * @return void
	 */
	public function test_authors_selector_empty(): void {
		$out = $this->content->dispatch( 'authors', 'example.com', 7070 );
		$this->assertStringContainsString( 'No authors found', $out );
	}

	// =========================================================================
	// MAX_REQUESTS constant
	// =========================================================================

	/**
	 * The MAX_REQUESTS constant is publicly accessible and equals 500.
	 *
	 * @return void
	 */
	public function test_max_requests_constant(): void {
		$this->assertSame( 500, Content::MAX_REQUESTS );
	}

	// =========================================================================
	// render_root_menu_text()
	// =========================================================================

	/**
	 * render_root_menu_text() returns a non-empty string ending with ".\r\n".
	 *
	 * @return void
	 */
	public function test_render_root_menu_text(): void {
		$out = $this->content->render_root_menu_text();
		$this->assertNotEmpty( $out );
		$this->assertStringEndsWith( ".\r\n", $out );
	}

	// =========================================================================
	// Type-7 search (RFC 1436 §3.7)
	// =========================================================================

	/**
	 * Root menu must include a Type-7 search entry.
	 *
	 * @return void
	 */
	public function test_root_menu_has_type7_search_entry(): void {
		$out = $this->content->build_root_menu( 'host.test', 7070 );
		$this->assertStringContainsString( "7> Search\tsearch\thost.test\t7070\r\n", $out );
	}

	/**
	 * dispatch() routes a tab-delimited search selector to build_search_results().
	 *
	 * @return void
	 */
	public function test_dispatch_type7_routes_to_search(): void {
		$GLOBALS['gp_rest_response'] = new \WP_REST_Response(
			array(
				array( 'id' => 5, 'title' => array( 'rendered' => 'Hello World' ) ),
			),
			200
		);
		$out = $this->content->dispatch( "search\tgopher protocol", 'host.test', 7070 );
		$this->assertStringContainsString( 'Hello World', $out );
		$this->assertStringContainsString( 'post/5', $out );
	}

	/**
	 * dispatch() with a tab-delimited selector whose base is not "search"
	 * falls through to the normal not-found error response.
	 *
	 * @return void
	 */
	public function test_dispatch_type7_unknown_base_returns_error(): void {
		$out = $this->content->dispatch( "unknown\tquery", 'host.test', 7070 );
		$this->assertStringStartsWith( '3', $out );
	}

	/**
	 * build_search_results() with an empty query returns the "No query" message.
	 *
	 * @return void
	 */
	public function test_build_search_results_empty_query(): void {
		$out = $this->content->build_search_results( '', 'host.test', 7070 );
		$this->assertStringContainsString( 'No query provided.', $out );
		$this->assertStringEndsWith( ".\r\n", $out );
	}

	/**
	 * build_search_results() with no REST results returns "No results found."
	 *
	 * @return void
	 */
	public function test_build_search_results_no_results(): void {
		$GLOBALS['gp_rest_response'] = new \WP_REST_Response( array(), 200 );
		$out = $this->content->build_search_results( 'noresults', 'host.test', 7070 );
		$this->assertStringContainsString( 'No results found.', $out );
		$this->assertStringEndsWith( ".\r\n", $out );
	}

	/**
	 * build_search_results() includes the query string in the header.
	 *
	 * @return void
	 */
	public function test_build_search_results_shows_query_in_header(): void {
		$GLOBALS['gp_rest_response'] = new \WP_REST_Response( array(), 200 );
		$out = $this->content->build_search_results( 'gopher', 'host.test', 7070 );
		$this->assertStringContainsString( 'Search: gopher', $out );
	}

	/**
	 * build_search_results() formats each result as a Type-0 menu line.
	 *
	 * @return void
	 */
	public function test_build_search_results_formats_type0_lines(): void {
		$GLOBALS['gp_rest_response'] = new \WP_REST_Response(
			array(
				array( 'id' => 42, 'title' => array( 'rendered' => 'My Post' ) ),
				array( 'id' => 43, 'title' => array( 'rendered' => 'Another Post' ) ),
			),
			200
		);
		$out = $this->content->build_search_results( 'test', 'host.test', 7070 );
		$this->assertStringContainsString( "0My Post\tpost/42\thost.test\t7070\r\n", $out );
		$this->assertStringContainsString( "0Another Post\tpost/43\thost.test\t7070\r\n", $out );
	}

	/**
	 * build_search_results() includes a back link and terminates with ".\r\n".
	 *
	 * @return void
	 */
	public function test_build_search_results_has_back_link_and_terminator(): void {
		$GLOBALS['gp_rest_response'] = new \WP_REST_Response( array(), 200 );
		$out = $this->content->build_search_results( 'test', 'host.test', 7070 );
		$this->assertStringContainsString( "1<< Back\t/\thost.test\t7070\r\n", $out );
		$this->assertStringEndsWith( ".\r\n", $out );
	}

	/**
	 * build_search_results() strips HTML tags from post titles.
	 *
	 * @return void
	 */
	public function test_build_search_results_strips_html_from_titles(): void {
		$GLOBALS['gp_rest_response'] = new \WP_REST_Response(
			array(
				array( 'id' => 1, 'title' => array( 'rendered' => '<em>Bold</em> Title' ) ),
			),
			200
		);
		$out = $this->content->build_search_results( 'test', 'host.test', 7070 );
		$this->assertStringContainsString( 'Bold Title', $out );
		$this->assertStringNotContainsString( '<em>', $out );
	}

	/**
	 * build_search_results() handles a REST error response gracefully.
	 *
	 * @return void
	 */
	public function test_build_search_results_handles_rest_error(): void {
		$GLOBALS['gp_rest_response'] = new \WP_REST_Response( array(), 500 );
		$out = $this->content->build_search_results( 'test', 'host.test', 7070 );
		$this->assertStringContainsString( 'No results found.', $out );
		$this->assertStringEndsWith( ".\r\n", $out );
	}

	// =========================================================================
	// html_to_plaintext() — audio/embed no-src fallbacks
	// =========================================================================

	// =========================================================================
	// Post-password protection — public endpoint must not leak gated content
	// =========================================================================

	/**
	 * A password-protected post returns an error response, not the post body.
	 *
	 * @return void
	 */
	public function test_password_protected_post_returns_error(): void {
		$p                = new WP_Post();
		$p->ID            = 99;
		$p->post_title    = 'Secret Post';
		$p->post_status   = 'publish';
		$p->post_password = 'hunter2';
		$p->post_content  = 'This is private content.';
		$p->post_date     = '2024-01-01 00:00:00';

		$GLOBALS['gp_posts'] = array( $p );

		$out = $this->content->dispatch( 'post/99', 'example.com', 7070 );
		$this->assertStringNotContainsString( 'This is private content.', $out );
		$this->assertStringNotContainsString( 'Secret Post', $out );
	}

	/**
	 * A password-protected post does not appear in the recent-posts list.
	 *
	 * @return void
	 */
	public function test_password_protected_post_excluded_from_recent(): void {
		$p                = new WP_Post();
		$p->ID            = 100;
		$p->post_title    = 'Hidden From Lists';
		$p->post_status   = 'publish';
		$p->post_password = 's3cr3t';
		$p->post_date     = '2024-06-01 00:00:00';

		$GLOBALS['gp_posts'] = array( $p );

		$out = $this->content->dispatch( 'recent', 'example.com', 7070 );
		$this->assertStringNotContainsString( 'Hidden From Lists', $out );
	}

	// =========================================================================
	// html_to_plaintext() — audio/embed no-src fallbacks
	// =========================================================================

	/**
	 * <audio> without a src attribute produces bare [AUDIO] placeholder.
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_audio_no_src(): void {
		$out = $this->content->html_to_plaintext( '<audio controls></audio>' );
		$this->assertStringContainsString( '[AUDIO]', $out );
	}

	/**
	 * <iframe> without a src attribute produces bare [EMBED] placeholder.
	 *
	 * @return void
	 */
	public function test_html_to_plaintext_iframe_no_src(): void {
		$out = $this->content->html_to_plaintext( '<iframe title="player"></iframe>' );
		$this->assertStringContainsString( '[EMBED]', $out );
	}
}
