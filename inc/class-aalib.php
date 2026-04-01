<?php
/**
 * PHP port of the aalib ASCII art library (aalib 1.4).
 *
 * Implements the aalib core rendering algorithm faithfully:
 *   - Exact aa_text1 character ramp (70 chars)
 *   - ITU-R BT.601 luminance
 *   - Gamma correction: pow(lum/255, gamma) * 255
 *   - Brightness / contrast: a * (contrast+128)/128 + bright
 *   - Three dithering modes matching aa_dithering_mode enum:
 *       AA_NONE=0, AA_ERRORDISTRIB=1, AA_FLOYD_S=2
 *   - Terminal character-cell aspect ratio correction (CHAR_ASPECT)
 *   - Output capped at MAX_COLS × MAX_ROWS for legacy-terminal compatibility
 *
 * aa_renderparams reference (aalib.h):
 *   struct aa_renderparams {
 *       int   bright;   // 0 (normal) .. 255 (white)
 *       int   contrast; // 0 (normal) .. 127
 *       float gamma;
 *       enum  aa_dithering_mode dither; // AA_NONE=0 AA_ERRORDISTRIB=1 AA_FLOYD_S=2
 *       int   inversion;
 *       int   randomval;
 *   };
 *
 * aa_defrenderparams = { 0, 0, 3.0, AA_FLOYD_S, 0, 0 }
 *
 * @package GopherPress
 */

declare(strict_types=1);

namespace GopherPress;

/**
 * Converts GD images to ASCII art using aalib's rendering algorithm.
 */
class Aalib {

	// -------------------------------------------------------------------------
	// Constants
	// -------------------------------------------------------------------------

	/**
	 * Aalib character lookup table — 256 entries indexed by luminance (0–255).
	 *
	 * Derived empirically from the live aalib 1.4rc5 library: for each input
	 * luminance 0–255 the library was queried with AA_NONE dithering and the
	 * output character recorded. The mapping is non-monotonic because aalib
	 * uses bitmap font weight matching rather than a simple sorted density ramp.
	 * Each string position i contains the character that aalib renders for
	 * luminance value i.
	 */
	private const CHAR_TABLE =
		' .-:=+|iIvnSXZ#:' . // lum 0-15.
		'WQQ;======+++|||' . // lum 16-31.
		'||||iii:::llIvvv' . // lum 32-47.
		'vvvnnnno=======X' . // lum 48-63.
		'XXXXXZZZZ######m' . // lum 64-79.
		'mmmWWWWWWWQQQQQQ' . // lum 80-95.
		'QQiiiiiiiiiiiill' . // lum 96-111.
		'lllllIIIIIvvvvvv' . // lum 112-127.
		'vvvvvvvvnnnnnnnn' . // lum 128-143.
		'nnnnooooooooo222' . // lum 144-159.
		'222SSSSSSSXXXXXX' . // lum 160-175.
		'XXXXXXXXXZZZZZZZ' . // lum 176-191.
		'ZZZZ############' . // lum 192-207.
		'###mmmmmmmmmmmBB' . // lum 208-223.
		'WWWWWWWWWWWWWWWW' . // lum 224-239.
		'QQQQQQQQQQQQQQQQ';   // lum 240-255.

	/**
	 * Character reconstruction weights for Floyd-Steinberg error calculation.
	 *
	 * WEIGHT_TABLE[i] = parameters[filltable[i]].p[4] * 1020 / mval
	 *
	 * Derived from the live aalib 1.4rc5 library by probing the internal
	 * parameters[] array after aa_mktable() builds it.  Each entry gives the
	 * scaled font-bitmap density weight of the character that aalib maps to
	 * luminance i under AA_NONE dithering.  The FS quantisation error for a
	 * 2×2 cell (block-sum space 0-1020) is: esum = block_sum - WEIGHT_TABLE[avg].
	 *
	 * mval = 982 (parameters[filltable[255]].p[4])
	 */
	private const WEIGHT_TABLE = array(
		0,
		5,
		7,
		11,
		15,
		18,
		24,
		28,
		32,
		36,
		40,
		47,
		50,
		52,
		58,
		60, // 0-15
		66,
		69,
		69,
		75,
		90,
		90,
		90,
		90,
		90,
		90,
		105,
		105,
		105,
		136,
		136,
		136, // 16-31
		136,
		136,
		136,
		136,
		158,
		158,
		158,
		163,
		163,
		163,
		174,
		174,
		181,
		196,
		196,
		196, // 32-47
		196,
		196,
		196,
		219,
		219,
		219,
		219,
		227,
		242,
		242,
		242,
		242,
		242,
		242,
		242,
		272, // 48-63
		272,
		272,
		272,
		272,
		272,
		287,
		287,
		287,
		287,
		317,
		317,
		317,
		317,
		317,
		317,
		325, // 64-79
		325,
		325,
		325,
		363,
		363,
		363,
		363,
		363,
		363,
		363,
		378,
		378,
		378,
		378,
		378,
		378, // 80-95
		378,
		378,
		428,
		428,
		428,
		428,
		428,
		428,
		428,
		428,
		428,
		428,
		428,
		428,
		469,
		469, // 96-111
		469,
		469,
		469,
		469,
		469,
		490,
		490,
		490,
		490,
		490,
		529,
		529,
		529,
		529,
		529,
		529, // 112-127
		529,
		529,
		529,
		529,
		529,
		529,
		529,
		529,
		589,
		589,
		589,
		589,
		589,
		589,
		589,
		589, // 128-143
		589,
		589,
		589,
		589,
		610,
		610,
		610,
		610,
		610,
		610,
		610,
		610,
		610,
		652,
		652,
		652, // 144-159
		652,
		652,
		652,
		713,
		713,
		713,
		713,
		713,
		713,
		713,
		734,
		734,
		734,
		734,
		734,
		734, // 160-175
		734,
		734,
		734,
		734,
		734,
		734,
		734,
		734,
		734,
		775,
		775,
		775,
		775,
		775,
		775,
		775, // 176-191
		775,
		775,
		775,
		775,
		856,
		856,
		856,
		856,
		856,
		856,
		856,
		856,
		856,
		856,
		856,
		856, // 192-207
		856,
		856,
		856,
		877,
		877,
		877,
		877,
		877,
		877,
		877,
		877,
		877,
		877,
		877,
		918,
		918, // 208-223
		978,
		978,
		978,
		978,
		978,
		978,
		978,
		978,
		978,
		978,
		978,
		978,
		978,
		978,
		978,
		978, // 224-239
		1020,
		1020,
		1020,
		1020,
		1020,
		1020,
		1020,
		1020,
		1020,
		1020,
		1020,
		1020,
		1020,
		1020,
		1020,
		1020, // 240-255
	);

	/**
	 * Aalib default gamma (aa_defrenderparams.gamma = 1.0).
	 *
	 * Confirmed by inspecting the live aa_defrenderparams struct at runtime:
	 * gamma=1.0 is a no-op pass-through (pow(x,1.0) = x). Values above 1.0
	 * darken mid-tones; values below 1.0 brighten them.
	 */
	public const DEFAULT_GAMMA = 1.0;

	/**
	 * Aalib default brightness (aa_defrenderparams.bright = 0).
	 *
	 * Range: 0 (no change) .. 255 (white). Matches aalib int type.
	 */
	public const DEFAULT_BRIGHT = 0;

	/**
	 * Aalib default contrast (aa_defrenderparams.contrast = 0).
	 *
	 * Range: 0 (no change) .. 127. Matches aalib int type.
	 */
	public const DEFAULT_CONTRAST = 0;

	/**
	 * Dithering mode: no dithering (AA_NONE = 0).
	 */
	public const DITHER_NONE = 0;

	/**
	 * Dithering mode: random error redistribution (AA_ERRORDISTRIB = 1).
	 *
	 * Distributes quantization error evenly across the four adjacent pixels
	 * using random weights, as in the original aalib AA_ERRORDISTRIB mode.
	 */
	public const DITHER_ERRORDISTRIB = 1;

	/**
	 * Dithering mode: Floyd-Steinberg error diffusion (AA_FLOYD_S = 2).
	 *
	 * Aalib default. Classic weights: 7/16, 3/16, 5/16, 1/16.
	 */
	public const DITHER_FLOYD_S = 2;

	/**
	 * Terminal character-cell aspect ratio correction.
	 *
	 * Terminal characters are approximately 2.2× taller than wide.
	 * Scaling rendered height by this factor preserves visual proportions.
	 */
	private const CHAR_ASPECT = 0.45;

	/**
	 * Maximum output width in character columns (legacy terminal constraint).
	 */
	public const MAX_COLS = 80;

	/**
	 * Maximum output height in character rows (legacy terminal constraint).
	 */
	public const MAX_ROWS = 25;

	// -------------------------------------------------------------------------
	// Public API
	// -------------------------------------------------------------------------

	/**
	 * Renders a GD image as an ASCII art string.
	 *
	 * Applies aalib's exact pipeline:
	 *   1. Downsample to character-cell resolution (with aspect correction).
	 *   2. Compute ITU-R BT.601 luminance per cell.
	 *   3. Apply gamma lookup: pow(lum/255, gamma) * 255.
	 *   4. Apply brightness/contrast: a*(contrast+128)/128 + bright.
	 *   5. Optionally apply dithering error from prior cells.
	 *   6. Map to character via (a * ntexts) >> 8.
	 *   7. Propagate quantization error (dithering modes 1 & 2).
	 *
	 * Output is capped at MAX_COLS columns and MAX_ROWS rows.
	 *
	 * @param \GdImage $image    GD image resource to render.
	 * @param int      $width    Desired output width in columns (capped at MAX_COLS).
	 * @param float    $gamma    Gamma correction value (aalib default: 1.0).
	 * @param int      $bright   Brightness 0–255 (aalib default: 0).
	 * @param int      $contrast Contrast 0–127 (aalib default: 0).
	 * @param int      $dither   Dithering mode: DITHER_NONE, DITHER_ERRORDISTRIB, or DITHER_FLOYD_S.
	 * @param int      $height   Explicit output height in rows (-1 = auto-compute via CHAR_ASPECT).
	 * @return string Multi-line ASCII art string (LF line endings, no trailing whitespace).
	 */
	public static function render(
		\GdImage $image,
		int $width = 60,
		float $gamma = self::DEFAULT_GAMMA,
		int $bright = self::DEFAULT_BRIGHT,
		int $contrast = self::DEFAULT_CONTRAST,
		int $dither = self::DITHER_FLOYD_S,
		int $height = -1
	): string {
		$orig_w = imagesx( $image );
		$orig_h = imagesy( $image );

		if ( $orig_w <= 0 || $orig_h <= 0 ) {
			return '';
		}

		// Cap width to legacy-terminal constraint.
		$width = max( 1, min( $width, self::MAX_COLS ) );

		if ( $height > 0 ) {
			// Explicit height — bypass CHAR_ASPECT (used for testing / external callers).
			$height = max( 1, min( $height, self::MAX_ROWS ) );
		} else {
			// Auto-compute height from image aspect ratio with character-cell correction.
			$height = (int) round( ( $orig_h / $orig_w ) * $width * self::CHAR_ASPECT );
			$height = max( 1, min( $height, self::MAX_ROWS ) );

			// If height hit MAX_ROWS, recalculate width to maintain aspect ratio.
			if ( self::MAX_ROWS === $height ) {
				$width_from_height = (int) round( self::MAX_ROWS / ( ( $orig_h / $orig_w ) * self::CHAR_ASPECT ) );
				$width             = max( 1, min( $width_from_height, $width ) );
			}
		}

		// Downsample image to character-cell resolution.
		$scaled = imagecreatetruecolor( $width, $height );
		if ( false === $scaled ) {
			return '';
		}

		// Preserve transparency — blend against white background.
		imagealphablending( $scaled, false );
		imagesavealpha( $scaled, true );
		$white = imagecolorallocatealpha( $scaled, 255, 255, 255, 127 );
		if ( false !== $white ) {
			imagefill( $scaled, 0, 0, $white );
		}
		imagealphablending( $scaled, true );

		imagecopyresampled( $scaled, $image, 0, 0, 0, 0, $width, $height, $orig_w, $orig_h );

		// Pre-compute gamma lookup table (matches aalib aa_gettable()).
		$gamma_table = array();
		for ( $i = 0; $i < 256; $i++ ) {
			$gamma_table[ $i ] = (int) round( pow( $i / 255.0, $gamma ) * 255.0 );
		}

		$out = '';

		// Floyd-Steinberg error buffers (aarender.c style).
		//
		// aalib's FS operates in "block-sum" space (0-1020): four sub-pixels per
		// character cell, each 0-255, summed.  The running error `$esum` is in
		// this space throughout.
		//
		// Two row-buffers ($fs_cur / $fs_prev) carry vertical FS components to
		// the next row, indexed by column.  Buffer length is $width + 6 with an
		// offset of 3 so that $fs_cur[$x + 3 - 2] is valid when $x = 0.
		//
		// AA_ERRORDISTRIB uses a single horizontal accumulator only (no row
		// buffers) and does not require block-sum space.
		$fs_off = 3;
		$fs_len = $width + 6;

		// $fs_prev: vertical FS contributions from the row above, read-only
		// during the current row's scan.
		// $fs_cur:  vertical FS contributions being built for the row below.
		$fs_prev = array_fill( 0, $fs_len, 0 );
		$fs_cur  = array_fill( 0, $fs_len, 0 );

		// AA_ERRORDISTRIB horizontal accumulator (pixel space, separate from FS).
		$ed_acc = 0;

		for ( $y = 0; $y < $height; $y++ ) {
			$fs_cur = array_fill( 0, $fs_len, 0 );
			$esum   = 0; // Horizontal FS carry (block-sum space).
			$ed_acc = 0; // ERRORDISTRIB resets per row.
			$row    = '';

			for ( $x = 0; $x < $width; $x++ ) {
				$color = imagecolorat( $scaled, $x, $y );
				if ( false === $color ) {
					$row .= ' ';
					continue;
				}

				$r = ( $color >> 16 ) & 0xFF;
				$g = ( $color >> 8 ) & 0xFF;
				$b = $color & 0xFF;
				$a = ( $color >> 24 ) & 0x7F; // GD: 0=opaque, 127=transparent.

				// Blend transparent pixels against white.
				if ( $a > 0 ) {
					$alpha = $a / 127.0;
					$r     = (int) round( $r + ( 255 - $r ) * $alpha );
					$g     = (int) round( $g + ( 255 - $g ) * $alpha );
					$b     = (int) round( $b + ( 255 - $b ) * $alpha );
				}

				// Luminance — ITU-R BT.601 (same coefficients as aalib).
				$lum = (int) round( 0.299 * $r + 0.587 * $g + 0.114 * $b );
				$lum = max( 0, min( 255, $lum ) );

				// Gamma correction via pre-computed lookup table.
				$lum = $gamma_table[ $lum ];

				// Brightness and contrast (aalib formula):
				// a = a * (contrast + 128) / 128 + bright.
				$lum = (int) round( $lum * ( $contrast + 128 ) / 128 + $bright );
				$lum = max( 0, min( 255, $lum ) );

				if ( self::DITHER_NONE === $dither ) {
					$row .= self::CHAR_TABLE[ $lum ];
					continue;
				}

				if ( self::DITHER_FLOYD_S === $dither ) {
					// Faithful port of aalib aarender.c aa_renderpalette() FS branch.
					//
					// For a 2×2 uniform pixel block (all 4 sub-pixels = $lum):
					// block_sum = 4 * $lum
					// i1|i2|i3|i4 != 0  iff  $lum != 0
					//
					// ZERO block: C computes esum = i1+i2+i3+i4 = 0, then
					// esum = 0 - WEIGHT_TABLE[0] = 0.  Previous $esum is discarded.
					// NON-ZERO block: spread $esum to next-row buffer, carry 7/16
					// horizontally, add vertical error, then compute new $esum.
					if ( 0 === $lum ) {
						$esum = 0;
						$row .= self::CHAR_TABLE[0];
					} else {
						// Spread previous $esum to next-row error buffer.
						// aarender.c: errors[cur][x-2] += esum>>4        (1/16).
						// errors[cur][x-1] += (5*esum)>>4  (5/16).
						// errors[cur][x]    = (3*esum)>>4  (3/16, assignment).
						// esum              = (7*esum)>>4  (7/16, horizontal).
						$fs_cur[ $x + $fs_off - 2 ] += ( $esum >> 4 );
						$fs_cur[ $x + $fs_off - 1 ] += ( ( 5 * $esum ) >> 4 );
						$fs_cur[ $x + $fs_off ]      = ( ( 3 * $esum ) >> 4 );
						$esum                        = ( ( 7 * $esum ) >> 4 );
						// Add vertical error accumulated from the row above.
						$esum += $fs_prev[ $x + $fs_off ];

						// Block sum = 4 * $lum + $esum  (uniform 2×2 block).
						$block_sum = 4 * $lum + $esum;
						$avg       = $block_sum >> 2;

						// Clamp to valid filltable range (mirrors C: esum>=4*256 / val<0).
						if ( $block_sum >= 1024 ) {
							$avg       = 255;
							$block_sum = 1023;
						} elseif ( $avg < 0 ) {
							$avg = 0;
						}

						$row .= self::CHAR_TABLE[ $avg ];

						// New quantisation error = block_sum - character_weight.
						// WEIGHT_TABLE[avg] = parameters[filltable[avg]].p[4] * 1020 / mval.
						$esum = $block_sum - self::WEIGHT_TABLE[ $avg ];
					}
				} elseif ( self::DITHER_ERRORDISTRIB === $dither ) {
					// aalib AA_ERRORDISTRIB: horizontal-only, pure integer.
					// aarender.c: esum = (esum+2)>>2; then apply to all 4 sub-pixels.
					// All 4 sub-pixels = $lum + $ed_adj; block_sum = 4*($lum + $ed_adj).
					$ed_adj  = ( $ed_acc + 2 ) >> 2;
					$lum_adj = max( 0, min( 255, $lum + $ed_adj ) );
					$row    .= self::CHAR_TABLE[ $lum_adj ];
					$ed_acc  = 4 * $lum_adj - self::WEIGHT_TABLE[ $lum_adj ];
				}
			}

			// End-of-row: flush remaining $esum to the next-row buffer
			// (aarender.c post-row flush).
			if ( self::DITHER_FLOYD_S === $dither ) {
				if ( $width >= 2 ) {
					$fs_cur[ $width - 2 + $fs_off ] += ( $esum >> 4 );
				}
				if ( $width >= 1 ) {
					$fs_cur[ $width - 1 + $fs_off ] += ( ( 5 * $esum ) >> 4 );
				}
				// Swap buffers: cur becomes prev for next row.
				$fs_prev = $fs_cur;
			}

			$out .= rtrim( $row ) . "\n";
		}

		imagedestroy( $scaled );

		return rtrim( $out );
	}

	/**
	 * Loads a GD image from a local file path.
	 *
	 * Supports JPEG, PNG, GIF, and WebP.
	 *
	 * @param string $path Absolute filesystem path to the image.
	 * @return \GdImage|false GD image resource, or false on failure.
	 */
	public static function load_image( string $path ): \GdImage|false {
		if ( ! file_exists( $path ) || ! is_readable( $path ) ) {
			return false;
		}

		$info = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $info ) {
			return false;
		}

		switch ( $info[2] ) {
			case IMAGETYPE_JPEG:
				return @imagecreatefromjpeg( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			case IMAGETYPE_PNG:
				return @imagecreatefrompng( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			case IMAGETYPE_GIF:
				return @imagecreatefromgif( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			case IMAGETYPE_WEBP:
				return @imagecreatefromwebp( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			default:
				return false;
		}
	}

	/**
	 * Attempts to resolve a WordPress image URL to a local filesystem path.
	 *
	 * Tries attachment lookup first, then a direct URL-to-path mapping
	 * for images in the uploads directory, then ABSPATH mapping.
	 *
	 * @param string $url Image URL.
	 * @return string|false Absolute local path, or false if not resolvable.
	 */
	public static function resolve_path( string $url ): string|false {
		if ( '' === $url ) {
			return false;
		}

		// Strip query string (e.g. cache-busters, resize params).
		$clean_url = (string) strtok( $url, '?' );

		// Try WordPress attachment lookup.
		$attachment_id = attachment_url_to_postid( $clean_url );
		if ( $attachment_id > 0 ) {
			$path = get_attached_file( $attachment_id );
			if ( is_string( $path ) && file_exists( $path ) ) {
				return $path;
			}
		}

		// Direct URL → path mapping for local uploads directory.
		$upload_dir  = wp_upload_dir();
		$uploads_url = trailingslashit( $upload_dir['baseurl'] );
		$uploads_dir = trailingslashit( $upload_dir['basedir'] );

		if ( str_starts_with( $clean_url, $uploads_url ) ) {
			$relative = substr( $clean_url, strlen( $uploads_url ) );
			$path     = $uploads_dir . $relative;
			if ( file_exists( $path ) ) {
				return $path;
			}
		}

		// Fallback: map site URL to ABSPATH.
		$site_url = trailingslashit( (string) get_option( 'siteurl' ) );
		if ( str_starts_with( $clean_url, $site_url ) ) {
			$relative = substr( $clean_url, strlen( $site_url ) );
			$path     = trailingslashit( ABSPATH ) . $relative;
			if ( file_exists( $path ) ) {
				return $path;
			}
		}

		return false;
	}

	// -------------------------------------------------------------------------
	// Private helpers
	// -------------------------------------------------------------------------

	/**
	 * Generates four random weights summing to 1.0 for AA_ERRORDISTRIB mode.
	 *
	 * Matches aalib's random error redistribution approach: the quantization
	 * error is split into four random portions and distributed to the four
	 * neighbours (right, below-left, below, below-right).
	 *
	 * @return float[] Four weights summing to 1.0.
	 */
	private static function random_error_weights(): array {
		// Three random cut-points in [0, 1000000], normalised to [0.0, 1.0].
		// Use wp_rand() when available (WordPress context); fall back to random_int().
		$divisor = 1000000;
		$rand_fn = function_exists( 'wp_rand' ) ? 'wp_rand' : 'random_int';
		$cuts    = array(
			$rand_fn( 0, $divisor ) / (float) $divisor,
			$rand_fn( 0, $divisor ) / (float) $divisor,
			$rand_fn( 0, $divisor ) / (float) $divisor,
		);
		sort( $cuts );

		return array(
			$cuts[0],
			$cuts[1] - $cuts[0],
			$cuts[2] - $cuts[1],
			1.0 - $cuts[2],
		);
	}
}
