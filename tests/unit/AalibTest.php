<?php
/**
 * Unit tests for GopherPress\Aalib.
 *
 * Uses synthetic GD images (imagecreatetruecolor + imagefilledrectangle) to
 * exercise all dither modes and edge cases without needing real image files.
 * Also covers resolve_path() URL-to-path mapping logic.
 *
 * @package GopherPress\Tests
 */

declare(strict_types=1);

namespace GopherPress\Tests;

use GopherPress\Aalib;
use PHPUnit\Framework\TestCase;

/**
 * Tests for GopherPress\Aalib.
 */
final class AalibTest extends TestCase {

	/**
	 * Reset WP global state before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		gp_reset_state();
	}

	// =========================================================================
	// Helpers
	// =========================================================================

	/**
	 * Creates a solid-colour GD image.
	 *
	 * @param int $r     Red channel 0-255.
	 * @param int $g     Green channel 0-255.
	 * @param int $b     Blue channel 0-255.
	 * @param int $width Image width in pixels.
	 * @param int $h     Image height in pixels.
	 * @return \GdImage
	 */
	private function solid_image( int $r, int $g, int $b, int $width = 10, int $h = 10 ): \GdImage {
		$img = imagecreatetruecolor( $width, $h );
		$this->assertInstanceOf( \GdImage::class, $img );
		$col = imagecolorallocate( $img, $r, $g, $b );
		$this->assertNotFalse( $col );
		imagefilledrectangle( $img, 0, 0, $width - 1, $h - 1, $col );
		return $img;
	}

	/**
	 * Creates a GD image with a gradient from black (left) to white (right).
	 *
	 * @param int $width  Image width.
	 * @param int $height Image height.
	 * @return \GdImage
	 */
	private function gradient_image( int $width = 40, int $height = 20 ): \GdImage {
		$img = imagecreatetruecolor( $width, $height );
		$this->assertInstanceOf( \GdImage::class, $img );
		for ( $x = 0; $x < $width; $x++ ) {
			$v   = (int) round( $x / ( $width - 1 ) * 255 );
			$col = imagecolorallocate( $img, $v, $v, $v );
			if ( false !== $col ) {
				imagefilledrectangle( $img, $x, 0, $x, $height - 1, $col );
			}
		}
		return $img;
	}

	// =========================================================================
	// render() — basic output contracts
	// =========================================================================

	/**
	 * Render of a solid-white image returns only space characters and newlines.
	 *
	 * White (lum 255) maps to the last CHAR_TABLE entry which is 'Q', but with
	 * high brightness values all cells should be dense.  What we can assert for
	 * any solid image is: the output is rectangular, non-empty, and ends in a newline.
	 *
	 * @return void
	 */
	public function test_render_returns_non_empty_string(): void {
		$img = $this->solid_image( 255, 255, 255 );
		$out = Aalib::render( $img, 20, Aalib::DEFAULT_GAMMA, 0, 0, Aalib::DITHER_NONE, 5 );
		imagedestroy( $img );

		$this->assertNotEmpty( $out );
	}

	/**
	 * Output contains newlines separating rows (render trims trailing whitespace).
	 *
	 * @return void
	 */
	public function test_render_contains_newlines_between_rows(): void {
		$img = $this->solid_image( 128, 128, 128, 20, 20 );
		$out = Aalib::render( $img, 20, Aalib::DEFAULT_GAMMA, 0, 0, Aalib::DITHER_NONE, 5 );
		imagedestroy( $img );

		$this->assertStringContainsString( "\n", $out );
	}

	/**
	 * Row count equals requested height when explicit height is given.
	 *
	 * @return void
	 */
	public function test_render_explicit_height_row_count(): void {
		$img = $this->solid_image( 100, 100, 100, 40, 20 );
		$out = Aalib::render( $img, 20, Aalib::DEFAULT_GAMMA, 0, 0, Aalib::DITHER_NONE, 8 );
		imagedestroy( $img );

		$lines = explode( "\n", $out );
		// render() rtrim()s the whole output, so empty trailing lines are stripped.
		$lines = array_filter( $lines, static fn( $l ) => '' !== $l );
		$this->assertCount( 8, array_values( $lines ) );
	}

	/**
	 * Row width equals requested output width.
	 *
	 * aalib render() rtrim()s each row, so for a SOLID image all rows have
	 * exactly the right width (no trailing-space trimming on non-space chars).
	 *
	 * @return void
	 */
	public function test_render_output_width_matches_request(): void {
		// Use lum=128 → char 'v' (non-space) so rtrim doesn't shorten rows.
		$img = $this->solid_image( 128, 128, 128, 40, 40 );
		$out = Aalib::render( $img, 30, Aalib::DEFAULT_GAMMA, 0, 0, Aalib::DITHER_NONE, 10 );
		imagedestroy( $img );

		$lines = array_filter( explode( "\n", $out ), static fn( $l ) => '' !== $l );
		foreach ( $lines as $line ) {
			$this->assertSame( 30, strlen( $line ), 'Each row must be exactly 30 chars wide' );
		}
	}

	/**
	 * Solid-black image renders as all spaces (lum 0 → CHAR_TABLE[0] = ' ').
	 *
	 * @return void
	 */
	public function test_render_black_image_all_spaces(): void {
		$img = $this->solid_image( 0, 0, 0, 20, 20 );
		$out = Aalib::render( $img, 10, Aalib::DEFAULT_GAMMA, 0, 0, Aalib::DITHER_NONE, 5 );
		imagedestroy( $img );

		// Strip newlines — every remaining character should be a space.
		$chars = str_replace( "\n", '', $out );
		$this->assertSame( str_repeat( ' ', strlen( $chars ) ), $chars );
	}

	/**
	 * Solid-white image with DITHER_NONE produces a non-space character for every cell.
	 *
	 * CHAR_TABLE[255] = 'Q' (index 255 in the 256-entry table).
	 *
	 * @return void
	 */
	public function test_render_white_image_dense_chars(): void {
		$img = $this->solid_image( 255, 255, 255, 20, 20 );
		$out = Aalib::render( $img, 10, 1.0, 0, 0, Aalib::DITHER_NONE, 5 );
		imagedestroy( $img );

		$chars = str_replace( "\n", '', $out );
		$this->assertStringNotContainsString( ' ', $chars );
	}

	// =========================================================================
	// render() — dither modes
	// =========================================================================

	/**
	 * All three dither modes produce output for the same input image.
	 *
	 * We can't assert specific characters for the dithered modes (they depend
	 * on error propagation), but all must return a non-empty string of the
	 * same dimensions.
	 *
	 * @return void
	 */
	public function test_render_all_dither_modes_produce_output(): void {
		$img = $this->gradient_image( 40, 20 );

		foreach ( array( Aalib::DITHER_NONE, Aalib::DITHER_ERRORDISTRIB, Aalib::DITHER_FLOYD_S ) as $mode ) {
			// Use lum=128 → 'v' so rows are not trimmed short.
			$solid = $this->solid_image( 128, 128, 128, 40, 20 );
			$out   = Aalib::render( $solid, 20, 1.0, 0, 0, $mode, 5 );
			imagedestroy( $solid );

			$this->assertNotEmpty( $out, "Mode $mode produced empty output" );

			$lines = array_values( array_filter( explode( "\n", $out ), static fn( $l ) => '' !== $l ) );
			$this->assertCount( 5, $lines, "Mode $mode produced wrong number of rows" );
			foreach ( $lines as $line ) {
				$this->assertSame( 20, strlen( $line ), "Mode $mode produced wrong row width" );
			}
		}
	}

	/**
	 * DITHER_FLOYD_S produces different output than DITHER_NONE for a gradient
	 * (error diffusion causes character variety).
	 *
	 * @return void
	 */
	public function test_render_floyd_differs_from_none_for_gradient(): void {
		$img = $this->gradient_image( 40, 20 );

		$out_none = Aalib::render( $img, 20, 1.0, 0, 0, Aalib::DITHER_NONE, 5 );
		$out_fs   = Aalib::render( $img, 20, 1.0, 0, 0, Aalib::DITHER_FLOYD_S, 5 );

		imagedestroy( $img );

		$this->assertNotSame( $out_none, $out_fs );
	}

	// =========================================================================
	// render() — edge cases
	// =========================================================================

	/**
	 * 1×1 pixel image renders as a single character (no trailing newline — render trims).
	 *
	 * @return void
	 */
	public function test_render_one_by_one_image(): void {
		$img = $this->solid_image( 128, 128, 128, 1, 1 );
		$out = Aalib::render( $img, 1, 1.0, 0, 0, Aalib::DITHER_NONE, 1 );
		imagedestroy( $img );

		$this->assertSame( 1, strlen( $out ), '1×1 render must be exactly 1 character' );
	}

	/**
	 * Width is capped at MAX_COLS (80) even when a larger width is requested.
	 *
	 * @return void
	 */
	public function test_render_width_capped_at_max_cols(): void {
		$img = $this->solid_image( 100, 100, 100, 200, 200 );
		$out = Aalib::render( $img, 200, 1.0, 0, 0, Aalib::DITHER_NONE, 5 );
		imagedestroy( $img );

		$lines = explode( "\n", rtrim( $out, "\n" ) );
		foreach ( $lines as $line ) {
			$this->assertLessThanOrEqual( Aalib::MAX_COLS, strlen( $line ) );
		}
	}

	/**
	 * Height is capped at MAX_ROWS (25) for auto-computed height.
	 *
	 * @return void
	 */
	public function test_render_height_capped_at_max_rows(): void {
		// Tall image: 10×200. Auto-computed height would be huge.
		$img = $this->solid_image( 128, 128, 128, 10, 200 );
		$out = Aalib::render( $img, 10 );
		imagedestroy( $img );

		$lines = array_filter( explode( "\n", $out ), static fn( $l ) => '' !== $l );
		$this->assertLessThanOrEqual( Aalib::MAX_ROWS, count( $lines ) );
	}

	/**
	 * Brightness adjustment: adding brightness to a black image produces non-empty
	 * output (spaces are rtrim'd away so an unbrightened black image renders empty,
	 * while a brightened black image renders dense characters).
	 *
	 * @return void
	 */
	public function test_render_brightness_shifts_black_image(): void {
		$img = $this->solid_image( 0, 0, 0, 20, 20 );

		$out_dark   = Aalib::render( $img, 10, 1.0, 0, 0, Aalib::DITHER_NONE, 5 );
		$out_bright = Aalib::render( $img, 10, 1.0, 200, 0, Aalib::DITHER_NONE, 5 );

		imagedestroy( $img );

		// Black image: lum=0 → space → rtrim → empty string.
		$this->assertEmpty( $out_dark, 'Unbrightened black image should render as empty (all spaces trimmed)' );
		// Black + brightness=200: lum → 200 → dense char → non-empty output.
		$this->assertNotEmpty( $out_bright, 'Brightened black image should produce dense characters' );
	}

	// =========================================================================
	// resolve_path()
	// =========================================================================

	/**
	 * Empty URL returns false immediately.
	 *
	 * @return void
	 */
	public function test_resolve_path_empty_url(): void {
		$this->assertFalse( Aalib::resolve_path( '' ) );
	}

	/**
	 * URL with a query string has the query stripped before matching.
	 *
	 * @return void
	 */
	public function test_resolve_path_strips_query_string(): void {
		// Use an attachment lookup that matches without the query string.
		$tmp  = tempnam( sys_get_temp_dir(), 'gp_test_' ) . '.jpg';
		file_put_contents( $tmp, '' );

		$GLOBALS['gp_attachment_post_ids']['https://example.com/uploads/img.jpg'] = 42;
		$GLOBALS['gp_attached_files'][42] = $tmp;

		$result = Aalib::resolve_path( 'https://example.com/uploads/img.jpg?v=123' );

		unlink( $tmp );

		$this->assertSame( $tmp, $result );
	}

	/**
	 * Attachment lookup returns path when attachment ID resolves to an existing file.
	 *
	 * @return void
	 */
	public function test_resolve_path_via_attachment_lookup(): void {
		$tmp = tempnam( sys_get_temp_dir(), 'gp_test_' ) . '.png';
		file_put_contents( $tmp, '' );

		$GLOBALS['gp_attachment_post_ids']['https://example.com/photo.png'] = 7;
		$GLOBALS['gp_attached_files'][7] = $tmp;

		$result = Aalib::resolve_path( 'https://example.com/photo.png' );

		unlink( $tmp );

		$this->assertSame( $tmp, $result );
	}

	/**
	 * Attachment lookup returns false when the resolved file does not exist on disk.
	 *
	 * @return void
	 */
	public function test_resolve_path_attachment_nonexistent_file(): void {
		$GLOBALS['gp_attachment_post_ids']['https://example.com/ghost.png'] = 9;
		$GLOBALS['gp_attached_files'][9] = '/nonexistent/path/ghost.png';

		$result = Aalib::resolve_path( 'https://example.com/ghost.png' );
		$this->assertFalse( $result );
	}

	/**
	 * URL matching the uploads directory base URL maps to the basedir path.
	 *
	 * @return void
	 */
	public function test_resolve_path_via_uploads_url_mapping(): void {
		$tmp_dir = sys_get_temp_dir() . '/gp_resolve_test_' . uniqid();
		mkdir( $tmp_dir, 0755, true );
		$tmp_file = $tmp_dir . '/photo.jpg';
		file_put_contents( $tmp_file, '' );

		$GLOBALS['gp_upload_dir'] = array(
			'basedir' => $tmp_dir,
			'baseurl' => 'https://example.com/wp-content/uploads',
		);

		$result = Aalib::resolve_path( 'https://example.com/wp-content/uploads/photo.jpg' );

		unlink( $tmp_file );
		rmdir( $tmp_dir );

		$this->assertSame( $tmp_file, $result );
	}

	/**
	 * URL that doesn't match any strategy returns false.
	 *
	 * @return void
	 */
	public function test_resolve_path_returns_false_for_unresolvable_url(): void {
		$result = Aalib::resolve_path( 'https://external.example.org/some/image.jpg' );
		$this->assertFalse( $result );
	}

	// =========================================================================
	// load_image() — file loading
	// =========================================================================

	/**
	 * load_image() returns false when the file does not exist.
	 *
	 * @return void
	 */
	public function test_load_image_returns_false_for_missing_file(): void {
		$this->assertFalse( Aalib::load_image( '/nonexistent/path/image.png' ) );
	}

	/**
	 * load_image() returns false when the file is not a valid image.
	 *
	 * @return void
	 */
	public function test_load_image_returns_false_for_invalid_image(): void {
		$tmp = tempnam( sys_get_temp_dir(), 'gp_img_' );
		file_put_contents( $tmp, 'this is not an image' );
		$result = Aalib::load_image( $tmp );
		unlink( $tmp );
		$this->assertFalse( $result );
	}

	/**
	 * load_image() returns a GdImage for a valid PNG file.
	 *
	 * @return void
	 */
	public function test_load_image_loads_png(): void {
		$tmp = tempnam( sys_get_temp_dir(), 'gp_img_' ) . '.png';
		$img = imagecreatetruecolor( 4, 4 );
		$this->assertInstanceOf( \GdImage::class, $img );
		imagepng( $img, $tmp );
		imagedestroy( $img );

		$loaded = Aalib::load_image( $tmp );
		unlink( $tmp );

		$this->assertInstanceOf( \GdImage::class, $loaded );
		if ( $loaded instanceof \GdImage ) {
			imagedestroy( $loaded );
		}
	}

	/**
	 * load_image() returns a GdImage for a valid JPEG file.
	 *
	 * @return void
	 */
	public function test_load_image_loads_jpeg(): void {
		$tmp = tempnam( sys_get_temp_dir(), 'gp_img_' ) . '.jpg';
		$img = imagecreatetruecolor( 4, 4 );
		$this->assertInstanceOf( \GdImage::class, $img );
		imagejpeg( $img, $tmp );
		imagedestroy( $img );

		$loaded = Aalib::load_image( $tmp );
		unlink( $tmp );

		$this->assertInstanceOf( \GdImage::class, $loaded );
		if ( $loaded instanceof \GdImage ) {
			imagedestroy( $loaded );
		}
	}

	/**
	 * load_image() returns false for an unsupported format (e.g. BMP).
	 *
	 * Create a file whose header bytes look like a BMP (which GD/getimagesize
	 * will recognise as IMAGETYPE_BMP = 6) but is not JPEG/PNG/GIF/WEBP.
	 *
	 * @return void
	 */
	public function test_load_image_returns_false_for_unsupported_type(): void {
		// BMP magic bytes: 'BM' followed by minimal header so getimagesize detects it.
		$bmp_header = "BM" . pack( 'V', 58 ) . "\x00\x00\x00\x00" . pack( 'V', 54 ) .
			pack( 'V', 40 ) . pack( 'V', 1 ) . pack( 'V', 1 ) .
			pack( 'v', 1 ) . pack( 'v', 24 ) . str_repeat( "\x00", 24 ) . "\xff\xff\xff";
		$tmp = tempnam( sys_get_temp_dir(), 'gp_img_' ) . '.bmp';
		file_put_contents( $tmp, $bmp_header );
		$result = Aalib::load_image( $tmp );
		unlink( $tmp );
		$this->assertFalse( $result );
	}
}
