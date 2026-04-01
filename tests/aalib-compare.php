#!/usr/bin/env php
<?php
/**
 * aalib-compare.php
 *
 * PHP-side counterpart to aalib-reference.c.  Runs identical test patterns
 * through GopherPress\Aalib::render() and prints output in the same format
 * so the two can be diffed directly.
 *
 * This script must be run from the plugin root directory so that
 * inc/class-aalib.php can be loaded.
 *
 * Usage:
 *   php tests/aalib-compare.php [--dither=none|floyd|errordistrib]
 */

declare(strict_types=1);

// Load the Aalib class — no WordPress, so we stub only what the class needs.
define( 'ABSPATH', __DIR__ . '/../' );

// Stub WordPress's wp_rand() for CLI context. Uses PHP's CSPRNG.
if ( ! function_exists( 'wp_rand' ) ) {
	function wp_rand( int $min = 0, int $max = 2147483647 ): int {
		return random_int( min( $min, $max ), max( $min, $max ) );
	}
}

require_once __DIR__ . '/../inc/class-aalib.php';

use GopherPress\Aalib;

// ── CLI args ─────────────────────────────────────────────────────────���────

$dither_mode = Aalib::DITHER_FLOYD_S;
$dither_name = 'floyd';

foreach ( $argv as $arg ) {
	if ( str_starts_with( $arg, '--dither=' ) ) {
		$d = substr( $arg, 9 );
		if ( 'none' === $d ) {
			$dither_mode = Aalib::DITHER_NONE;
			$dither_name = 'none';
		} elseif ( 'errordistrib' === $d ) {
			$dither_mode = Aalib::DITHER_ERRORDISTRIB;
			$dither_name = 'errordistrib';
		} else {
			$dither_mode = Aalib::DITHER_FLOYD_S;
			$dither_name = 'floyd';
		}
	}
}

// ── Constants matching the C harness ────────────────────────────────────

// aalib with maxwidth=80 → scr=80×25, img=160×50, cell=2×2.
const SCR_W  = 80;
const SCR_H  = 25;
const IMG_W  = 160;  // SCR_W * cell_w
const IMG_H  = 50;   // SCR_H * cell_h
const CELL_W = 2;
const CELL_H = 2;

$gamma    = Aalib::DEFAULT_GAMMA;   // 1.0 — matches aa_defrenderparams.gamma
$bright   = Aalib::DEFAULT_BRIGHT;  // 0
$contrast = Aalib::DEFAULT_CONTRAST; // 0

// ── Pattern builders ──────────────────────────────────────────────────────

/**
 * Creates a 160×50 GD image from a per-cell luminance callback.
 *
 * For each character cell (cx, cy), the callback returns a luminance 0–255.
 * The corresponding 2×2 pixel block is filled uniformly with that value.
 * This mirrors how aalib-reference.c fills its image buffer.
 *
 * @param callable(int $cx, int $cy): int $lum_fn Per-cell luminance callback.
 * @return GdImage
 */
function make_image( callable $lum_fn ): GdImage {
	$img = imagecreatetruecolor( IMG_W, IMG_H );
	if ( false === $img ) {
		fwrite( STDERR, "imagecreatetruecolor failed\n" );
		exit( 1 );
	}
	imagealphablending( $img, false );

	for ( $cy = 0; $cy < SCR_H; $cy++ ) {
		for ( $cx = 0; $cx < SCR_W; $cx++ ) {
			$lum   = max( 0, min( 255, $lum_fn( $cx, $cy ) ) );
			$color = imagecolorallocate( $img, $lum, $lum, $lum );
			if ( false === $color ) {
				continue;
			}
			// Fill the 2×2 pixel block for this character cell.
			for ( $dy = 0; $dy < CELL_H; $dy++ ) {
				for ( $dx = 0; $dx < CELL_W; $dx++ ) {
					imagesetpixel( $img, $cx * CELL_W + $dx, $cy * CELL_H + $dy, $color );
				}
			}
		}
	}

	return $img;
}

/**
 * Renders a GD image through Aalib and returns the character string.
 *
 * Passes explicit width=SCR_W and height=SCR_H so the PHP port matches
 * aalib's character grid exactly (bypasses CHAR_ASPECT auto-compute).
 *
 * @param GdImage $img      GD image (IMG_W × IMG_H pixels).
 * @param float   $gamma    Gamma value.
 * @param int     $bright   Brightness 0–255.
 * @param int     $contrast Contrast 0–127.
 * @param int     $dither   Dithering mode constant.
 * @return string
 */
function render_test( GdImage $img, float $gamma, int $bright, int $contrast, int $dither ): string {
	return Aalib::render( $img, SCR_W, $gamma, $bright, $contrast, $dither, SCR_H );
}

/**
 * Prints a test block in the same format as aalib-reference.c.
 *
 * @param string  $name     Pattern name.
 * @param GdImage $img      GD image to render.
 * @param float   $gamma    Gamma value.
 * @param int     $bright   Brightness.
 * @param int     $contrast Contrast.
 * @param int     $dither   Dithering mode.
 * @param string  $dname    Dithering name string.
 * @return void
 */
function run_test(
	string $name,
	GdImage $img,
	float $gamma,
	int $bright,
	int $contrast,
	int $dither,
	string $dname
): void {
	$art = render_test( $img, $gamma, $bright, $contrast, $dither );
	printf(
		"=== %s gamma=%.4f bright=%d contrast=%d dither=%s ===\n",
		$name,
		$gamma,
		$bright,
		$contrast,
		$dname
	);

	// Pad each line to SCR_W characters (matching C program's per-cell output).
	$lines = explode( "\n", $art );
	foreach ( $lines as $line ) {
		echo str_pad( $line, SCR_W ) . "\n";
	}
	// If art has fewer than SCR_H lines, pad with blank lines.
	$line_count = count( $lines );
	for ( $i = $line_count; $i < SCR_H; $i++ ) {
		echo str_repeat( ' ', SCR_W ) . "\n";
	}
}

// ── Test patterns (matching aalib-reference.c) ────────────────────────��───

fwrite( STDERR, 'php aalib: scr=' . SCR_W . '×' . SCR_H . '  img=' . IMG_W . '×' . IMG_H . '  cell=' . CELL_W . '×' . CELL_H . "\n" );
fwrite( STDERR, "renderparams: gamma={$gamma} bright={$bright} contrast={$contrast} dither={$dither_name}\n" );

// gradient: column cx → lum = cx * 255 / (SCR_W - 1)  [integer division, matching C]
$img_gradient = make_image( static fn( int $cx ): int => intdiv( $cx * 255, SCR_W - 1 ) );
run_test( 'gradient', $img_gradient, $gamma, $bright, $contrast, $dither_mode, $dither_name );
imagedestroy( $img_gradient );

// stripes: column cx → 0 if even, 255 if odd
$img_stripes = make_image( static fn( int $cx ): int => ( $cx % 2 === 0 ) ? 0 : 255 );
run_test( 'stripes', $img_stripes, $gamma, $bright, $contrast, $dither_mode, $dither_name );
imagedestroy( $img_stripes );

// solid_black: all 0
$img_black = make_image( static fn(): int => 0 );
run_test( 'solid_black', $img_black, $gamma, $bright, $contrast, $dither_mode, $dither_name );
imagedestroy( $img_black );

// solid_white: all 255
$img_white = make_image( static fn(): int => 255 );
run_test( 'solid_white', $img_white, $gamma, $bright, $contrast, $dither_mode, $dither_name );
imagedestroy( $img_white );

// solid_mid: all 128
$img_mid = make_image( static fn(): int => 128 );
run_test( 'solid_mid', $img_mid, $gamma, $bright, $contrast, $dither_mode, $dither_name );
imagedestroy( $img_mid );

// ramp: column cx → ramp[cx % 20] — same fixed values as C program
$ramp     = array( 0, 13, 27, 40, 54, 67, 80, 94, 107, 120, 134, 147, 161, 174, 188, 201, 214, 228, 241, 255 );
$img_ramp = make_image( static fn( int $cx ): int => $ramp[ $cx % 20 ] );
run_test( 'ramp', $img_ramp, $gamma, $bright, $contrast, $dither_mode, $dither_name );
imagedestroy( $img_ramp );
