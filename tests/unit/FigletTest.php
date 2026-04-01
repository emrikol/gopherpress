<?php
/**
 * Unit tests for GopherPress\Figlet.
 *
 * Covers render_heading() for all six levels and render() with the two
 * built-in fonts.  No WP functions are called by Figlet, so no global
 * state reset is needed.
 *
 * @package GopherPress\Tests
 */

declare(strict_types=1);

namespace GopherPress\Tests;

use GopherPress\Figlet;
use PHPUnit\Framework\TestCase;

/**
 * Tests for GopherPress\Figlet.
 */
final class FigletTest extends TestCase {

	// =========================================================================
	// render_heading() — per-level contracts
	// =========================================================================

	/**
	 * h1 produces "===" bar, ASCII art, "===" bar.
	 *
	 * @return void
	 */
	public function test_render_heading_h1_has_bars_and_art(): void {
		$out = Figlet::render_heading( 'HI', 1 );
		$lines = explode( "\n", $out );
		// First and last lines must be all "=" (possibly with centering spaces).
		$this->assertMatchesRegularExpression( '/^\s*=+\s*$/', $lines[0], 'Top bar must be "=" chars' );
		$this->assertMatchesRegularExpression( '/^\s*=+\s*$/', $lines[ count( $lines ) - 1 ], 'Bottom bar must be "=" chars' );
		// At least 3 lines: top bar, at least one art line, bottom bar.
		$this->assertGreaterThan( 2, count( $lines ) );
	}

	/**
	 * h1 bar width matches the width of the rendered art.
	 *
	 * @return void
	 */
	public function test_render_heading_h1_bar_matches_art_width(): void {
		$out   = Figlet::render_heading( 'HELLO', 1 );
		$lines = explode( "\n", $out );
		$bar_w = strlen( $lines[0] );
		$last_w = strlen( $lines[ count( $lines ) - 1 ] );
		$this->assertSame( $bar_w, $last_w, 'Top and bottom bars must be the same width' );
		// Art lines (excluding first and last) should be <= bar_w.
		for ( $i = 1; $i < count( $lines ) - 1; $i++ ) {
			$this->assertLessThanOrEqual( $bar_w, strlen( $lines[ $i ] ) );
		}
	}

	/**
	 * h2 uses the "small" font — no "===" wrapper bars.
	 *
	 * @return void
	 */
	public function test_render_heading_h2_no_bars(): void {
		$out   = Figlet::render_heading( 'HI', 2 );
		$lines = explode( "\n", $out );
		// h2 must NOT have "===" bars.
		$this->assertDoesNotMatchRegularExpression( '/^=+$/', $lines[0], 'h2 must not have top bar' );
	}

	/**
	 * h2 and h3 produce the same result (both use "small" font).
	 *
	 * @return void
	 */
	public function test_render_heading_h2_and_h3_match(): void {
		$this->assertSame(
			Figlet::render_heading( 'TEST', 2 ),
			Figlet::render_heading( 'TEST', 3 )
		);
	}

	/**
	 * h4 produces plain text with a "=" underline.
	 *
	 * @return void
	 */
	public function test_render_heading_h4_plain_equals_underline(): void {
		$out   = Figlet::render_heading( 'Section', 4 );
		$lines = explode( "\n", $out );
		$this->assertCount( 2, $lines );
		$this->assertSame( 'Section', $lines[0] );
		$this->assertMatchesRegularExpression( '/^=+$/', $lines[1] );
		$this->assertSame( mb_strlen( 'Section' ), mb_strlen( $lines[1] ) );
	}

	/**
	 * h5 produces plain text with a "-" underline.
	 *
	 * @return void
	 */
	public function test_render_heading_h5_plain_dash_underline(): void {
		$out   = Figlet::render_heading( 'Subsection', 5 );
		$lines = explode( "\n", $out );
		$this->assertCount( 2, $lines );
		$this->assertSame( 'Subsection', $lines[0] );
		$this->assertMatchesRegularExpression( '/^-+$/', $lines[1] );
	}

	/**
	 * h6 produces plain text with a "." underline.
	 *
	 * @return void
	 */
	public function test_render_heading_h6_plain_dot_underline(): void {
		$out   = Figlet::render_heading( 'Minor', 6 );
		$lines = explode( "\n", $out );
		$this->assertCount( 2, $lines );
		$this->assertSame( 'Minor', $lines[0] );
		$this->assertMatchesRegularExpression( '/^\.+$/', $lines[1] );
	}

	/**
	 * Empty text returns empty string for all heading levels.
	 *
	 * @return void
	 */
	public function test_render_heading_empty_text_all_levels(): void {
		for ( $level = 1; $level <= 6; $level++ ) {
			$this->assertSame(
				'',
				Figlet::render_heading( '', $level ),
				"Level $level should return empty string for empty text"
			);
		}
	}

	/**
	 * Whitespace-only text returns empty string (trimmed before render).
	 *
	 * @return void
	 */
	public function test_render_heading_whitespace_text_returns_empty(): void {
		$this->assertSame( '', Figlet::render_heading( '   ', 1 ) );
	}

	// =========================================================================
	// render() — built-in font contracts
	// =========================================================================

	/**
	 * render() with "standard" font returns a multi-line string for any input.
	 *
	 * @return void
	 */
	public function test_render_standard_font_multi_line(): void {
		$out = Figlet::render( 'HELLO', 'standard' );
		$this->assertStringContainsString( "\n", $out );
	}

	/**
	 * render() with "small" font returns a multi-line string.
	 *
	 * @return void
	 */
	public function test_render_small_font_multi_line(): void {
		$out = Figlet::render( 'HI', 'small' );
		$this->assertStringContainsString( "\n", $out );
	}

	/**
	 * render() converts input to uppercase internally (lowercase === uppercase result).
	 *
	 * @return void
	 */
	public function test_render_lowercase_same_as_uppercase(): void {
		$this->assertSame(
			Figlet::render( 'HELLO', 'standard' ),
			Figlet::render( 'hello', 'standard' )
		);
	}

	/**
	 * render() with an unknown font name falls back gracefully (returns non-empty string).
	 *
	 * @return void
	 */
	public function test_render_unknown_font_fallback(): void {
		$out = Figlet::render( 'HI', 'nonexistent_font' );
		$this->assertNotEmpty( $out );
	}

	/**
	 * render() with a single character produces non-empty output.
	 *
	 * @return void
	 */
	public function test_render_single_character(): void {
		$out = Figlet::render( 'A', 'standard' );
		$this->assertNotEmpty( $out );
	}

	/**
	 * render() does not produce trailing whitespace on any line.
	 *
	 * @return void
	 */
	public function test_render_no_trailing_whitespace(): void {
		$out   = Figlet::render( 'HELLO WORLD', 'standard' );
		$lines = explode( "\n", $out );
		foreach ( $lines as $line ) {
			$this->assertSame( rtrim( $line ), $line, 'Line must not have trailing whitespace' );
		}
	}

	// =========================================================================
	// load_flf() — FLF font loading
	// =========================================================================

	/**
	 * load_flf() returns false for a nonexistent path.
	 *
	 * @return void
	 */
	public function test_load_flf_returns_false_for_missing_file(): void {
		$this->assertFalse( Figlet::load_flf( '/nonexistent/path/font.flf' ) );
	}

	/**
	 * load_flf() parses the bundled standard.flf correctly.
	 *
	 * @return void
	 */
	public function test_load_flf_parses_standard_font(): void {
		$font = Figlet::load_flf( GOPHERPRESS_DIR . 'assets/standard.flf' );
		$this->assertIsArray( $font );
		$this->assertSame( 6, $font['height'] );
		$this->assertArrayHasKey( 'chars', $font );
		$this->assertArrayHasKey( 'smushmode', $font );
		$this->assertArrayHasKey( 'hardblank', $font );
	}

	/**
	 * load_flf() sets SM_SMUSH (128) in the smushmode for standard.flf.
	 *
	 * @return void
	 */
	public function test_load_flf_standard_font_has_smush_enabled(): void {
		$font = Figlet::load_flf( GOPHERPRESS_DIR . 'assets/standard.flf' );
		$this->assertIsArray( $font );
		$this->assertGreaterThan( 0, $font['smushmode'] & 128, 'SM_SMUSH bit must be set' );
	}

	/**
	 * load_flf() exposes lowercase glyphs from standard.flf.
	 *
	 * @return void
	 */
	public function test_load_flf_standard_font_has_lowercase_glyphs(): void {
		$font = Figlet::load_flf( GOPHERPRESS_DIR . 'assets/standard.flf' );
		$this->assertIsArray( $font );
		$this->assertArrayHasKey( 'a', $font['chars'] );
		$this->assertArrayHasKey( 'z', $font['chars'] );
	}

	// =========================================================================
	// render() with a loaded FLF font
	// =========================================================================

	/**
	 * Rendering with the loaded font produces multi-line output.
	 *
	 * @return void
	 */
	public function test_render_with_loaded_font_is_multiline(): void {
		$font = Figlet::load_flf( GOPHERPRESS_DIR . 'assets/standard.flf' );
		$this->assertIsArray( $font );
		$out = Figlet::render( 'GopherPress', $font );
		$this->assertStringContainsString( "\n", $out );
	}

	/**
	 * Rendering with the loaded font preserves mixed case (lowercase ≠ uppercase).
	 *
	 * @return void
	 */
	public function test_render_with_loaded_font_preserves_case(): void {
		$font = Figlet::load_flf( GOPHERPRESS_DIR . 'assets/standard.flf' );
		$this->assertIsArray( $font );
		$upper = Figlet::render( 'HELLO', $font );
		$lower = Figlet::render( 'hello', $font );
		$this->assertNotSame( $upper, $lower, 'Mixed-case font should differ for upper vs lower input' );
	}

	// =========================================================================
	// load_flf() — error paths and smushmode branches
	// =========================================================================

	/**
	 * load_flf() returns false for a file that is not a valid FLF (bad magic line).
	 *
	 * @return void
	 */
	public function test_load_flf_returns_false_for_invalid_magic(): void {
		$tmp = tempnam( sys_get_temp_dir(), 'gp_flf_' ) . '.flf';
		file_put_contents( $tmp, "not a figlet font\nsome data\n" );
		$this->assertFalse( Figlet::load_flf( $tmp ) );
		unlink( $tmp );
	}

	/**
	 * load_flf() returns false when height is 0.
	 *
	 * @return void
	 */
	public function test_load_flf_returns_false_for_zero_height(): void {
		// Craft a header that parses but has height=0.
		$tmp = tempnam( sys_get_temp_dir(), 'gp_flf_' ) . '.flf';
		file_put_contents( $tmp, "flf2a\$ 0 0 10 0 0\n" );
		$this->assertFalse( Figlet::load_flf( $tmp ) );
		unlink( $tmp );
	}

	/**
	 * load_flf() with old_layout = 0 sets SM_KERN (64) smushmode.
	 *
	 * @return void
	 */
	public function test_load_flf_old_layout_zero_sets_kern(): void {
		// Minimal 1-row FLF with old_layout=0 and no full_layout field.
		$tmp  = tempnam( sys_get_temp_dir(), 'gp_flf_' ) . '.flf';
		$rows = '';
		for ( $ord = 32; $ord <= 126; $ord++ ) {
			$rows .= "x@@\n";
		}
		file_put_contents( $tmp, "flf2a\$ 1 1 2 0 0\n" . $rows );
		$font = Figlet::load_flf( $tmp );
		unlink( $tmp );

		$this->assertIsArray( $font );
		$this->assertSame( 64, $font['smushmode'] ); // SM_KERN = 64.
	}

	/**
	 * load_flf() with old_layout < 0 sets smushmode = 0 (full overlap).
	 *
	 * @return void
	 */
	public function test_load_flf_negative_old_layout_sets_zero_smushmode(): void {
		$tmp  = tempnam( sys_get_temp_dir(), 'gp_flf_' ) . '.flf';
		$rows = '';
		for ( $ord = 32; $ord <= 126; $ord++ ) {
			$rows .= "x@@\n";
		}
		file_put_contents( $tmp, "flf2a\$ 1 1 2 -1 0\n" . $rows );
		$font = Figlet::load_flf( $tmp );
		unlink( $tmp );

		$this->assertIsArray( $font );
		$this->assertSame( 0, $font['smushmode'] );
	}

	/**
	 * load_flf() with positive old_layout sets (old_layout & 31) | SM_SMUSH.
	 *
	 * @return void
	 */
	public function test_load_flf_positive_old_layout_sets_smush_flags(): void {
		$tmp  = tempnam( sys_get_temp_dir(), 'gp_flf_' ) . '.flf';
		$rows = '';
		for ( $ord = 32; $ord <= 126; $ord++ ) {
			$rows .= "x@@\n";
		}
		// old_layout = 1 → smushmode = (1 & 31) | 128 = 129.
		file_put_contents( $tmp, "flf2a\$ 1 1 2 1 0\n" . $rows );
		$font = Figlet::load_flf( $tmp );
		unlink( $tmp );

		$this->assertIsArray( $font );
		$this->assertSame( 129, $font['smushmode'] ); // 1 | SM_SMUSH(128).
	}

	// =========================================================================
	// render() — character fallback
	// =========================================================================

	/**
	 * render() falls back to '?' for a character not in the font, and to space
	 * if '?' is also absent.  Use a minimal font missing most characters to
	 * trigger the fallback code path.
	 *
	 * @return void
	 */
	public function test_render_fallback_for_missing_character(): void {
		// Build a minimal font array that only has ' ' (space).
		$font = array(
			'height'    => 1,
			'hardblank' => '$',
			'smushmode' => 64, // SM_KERN.
			'chars'     => array(
				' ' => array( '  ' ),
				'?' => array( '??' ),
			),
		);
		// 'A' is not in the font — should fall back to '?'.
		$out = Figlet::render( 'A', $font );
		$this->assertStringContainsString( '?', $out, 'Missing char must fall back to ?' );
	}

	/**
	 * Smushing produces more compact output than the built-in no-smush font
	 * for the same input.
	 *
	 * @return void
	 */
	public function test_render_with_loaded_font_smushing_is_compact(): void {
		$font = Figlet::load_flf( GOPHERPRESS_DIR . 'assets/standard.flf' );
		$this->assertIsArray( $font );
		$builtin_width = max( array_map( 'strlen', explode( "\n", Figlet::render( 'HELLO', 'standard' ) ) ) );
		$loaded_width  = max( array_map( 'strlen', explode( "\n", Figlet::render( 'HELLO', $font ) ) ) );
		$this->assertLessThan( $builtin_width, $loaded_width, 'Smushed output must be narrower than un-smushed' );
	}

	/**
	 * render() with a loaded font produces no trailing whitespace on any line.
	 *
	 * @return void
	 */
	public function test_render_with_loaded_font_no_trailing_whitespace(): void {
		$font = Figlet::load_flf( GOPHERPRESS_DIR . 'assets/standard.flf' );
		$this->assertIsArray( $font );
		$lines = explode( "\n", Figlet::render( 'GopherPress', $font ) );
		foreach ( $lines as $line ) {
			$this->assertSame( rtrim( $line ), $line, 'No trailing whitespace on any line' );
		}
	}

	// =========================================================================
	// Pixel-perfect smushing — hardblank preservation regression tests
	// =========================================================================

	/**
	 * Word-space before a letter: leading spaces must match system figlet.
	 *
	 * System figlet (small font): " S" → "  ___\n / __|\n \\__ \\\n |___/"
	 * Before hardblank fix the PHP renderer produced only 1 leading space.
	 *
	 * @return void
	 */
	public function test_small_font_space_then_letter_leading_spaces(): void {
		$font = Figlet::load_flf( GOPHERPRESS_DIR . 'assets/small.flf' );
		$this->assertIsArray( $font );
		$out   = Figlet::render( ' S', $font );
		$lines = explode( "\n", $out );
		// First art line must start with exactly two spaces (matches system figlet).
		$this->assertStringStartsWith( '  ', $lines[0], 'Space glyph must contribute 2 leading spaces before S' );
	}

	/**
	 * "Test" rendered with small font matches the expected system figlet output.
	 *
	 * Expected (trimmed per line, verified against `figlet -f small Test`):
	 *   _____       _
	 *  |_   _|__ __| |_
	 *    | |/ -_|_-<  _|
	 *    |_|\___/__/\__|
	 *
	 * @return void
	 */
	public function test_small_font_test_string_matches_system_figlet(): void {
		$font = Figlet::load_flf( GOPHERPRESS_DIR . 'assets/small.flf' );
		$this->assertIsArray( $font );
		$out = Figlet::render( 'Test', $font );
		// Spot-check key substrings that distinguish correct smushing.
		$this->assertStringContainsString( '_____', $out, 'T cap row must appear' );
		$this->assertStringContainsString( '|_   _|', $out, 'T+e smush row must appear' );
		$this->assertStringContainsString( '\___/__/', $out, 'bottom row must appear' );
	}
}
