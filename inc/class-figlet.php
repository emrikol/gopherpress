<?php
/**
 * PHP port of the figlet ASCII art renderer.
 *
 * Rendering engine ported directly from figlet.c by Glenn Chappell & Ian Chai
 * (figlet release 2.2). Implements full smushing and kerning per the FLF spec.
 *
 * Supports FLF font files (figlet native format) via load_flf(), as well as
 * two built-in fonts ("standard" and "small") used as fallbacks when no font
 * file is available.
 *
 * FLF format reference: https://github.com/cmatsuoka/figlet
 *
 * @package GopherPress
 */

declare(strict_types=1);

namespace GopherPress;

/**
 * Renders text as ASCII art (figlet-style).
 */
class Figlet {

	/**
	 * -------------------------------------------------------------------------
	 * Smush-mode constants (from figlet.c)
	 * -------------------------------------------------------------------------
	 */

	/** Smush equal characters (not hardblanks). */
	private const SM_EQUAL = 1;

	/** Smush '_' with any character in the hierarchy below. */
	private const SM_LOWLINE = 2;

	/**
	 * Hierarchy smushing: |, /\, [], {}, (), <>.
	 * Each class can be replaced by a later class.
	 */
	private const SM_HIERARCHY = 4;

	/** Bracket-pair smushing: [ + ] → |, { + } → |, ( + ) → |. */
	private const SM_PAIR = 8;

	/** Big-X smushing: /\ → |, \/ → Y, >< → X. */
	private const SM_BIGX = 16;

	/** Hardblank smushing: hardblank + hardblank → hardblank. */
	private const SM_HARDBLANK = 32;

	/** Kerning mode: snap characters together without smushing. */
	private const SM_KERN = 64;

	/** Enable smushing (if not set, kerning mode applies). */
	private const SM_SMUSH = 128;

	/**
	 * -------------------------------------------------------------------------
	 * Public API
	 * -------------------------------------------------------------------------
	 */

	/** Maximum column width for figlet headings (matches Gopher terminal width). */
	private const MAX_COLS = 80;

	/**
	 * Renders a heading at a given level.
	 *
	 * Long headings are word-wrapped (and, if necessary, character-wrapped) to
	 * fit within $max_cols columns. Each wrapped chunk is center-aligned
	 * independently so every line sits at the visual centre of the output.
	 *
	 * - Level 1    : "standard" font (6 rows), bordered with '=' lines.
	 * - Levels 2–3 : "small" font (4 rows).
	 * - Levels 4–6 : plain text + underline character (=, -, ·).
	 *
	 * @param string $text     Heading text.
	 * @param int    $level    Heading level 1–6.
	 * @param int    $max_cols Maximum output width in columns (default MAX_COLS).
	 * @return string Multi-line ASCII art string (LF line endings).
	 */
	public static function render_heading( string $text, int $level, int $max_cols = self::MAX_COLS ): string {
		$text     = trim( $text );
		$max_cols = max( 1, $max_cols );
		if ( '' === $text ) {
			return '';
		}

		if ( 1 === $level ) {
			$font   = self::load_font_file( 'standard' );
			$chunks = self::word_chunks( $text, $font, $max_cols );
			$arts   = array_map( static fn( string $c ): string => self::render( $c, $font ), $chunks );
			$max_w  = max( array_map( array( self::class, 'art_width' ), $arts ) );
			$art    = implode( "\n", array_map( static fn( string $a ): string => self::center_art( $a, $max_cols ), $arts ) );
			$bar    = str_repeat( '=', max( $max_w, 1 ) );
			$cbar   = str_repeat( ' ', max( 0, intdiv( $max_cols - $max_w, 2 ) ) ) . $bar;
			return $cbar . "\n" . $art . "\n" . $cbar;
		}

		if ( $level <= 3 ) {
			$font   = self::load_font_file( 'small' );
			$chunks = self::word_chunks( $text, $font, $max_cols );
			$arts   = array_map( static fn( string $c ): string => self::render( $c, $font ), $chunks );
			return implode( "\n", array_map( static fn( string $a ): string => self::center_art( $a, $max_cols ), $arts ) );
		}

		// h4–h6: plain text + underline.
		$under_char = array(
			4 => '=',
			5 => '-',
			6 => '.',
		);
		$under      = str_repeat( $under_char[ $level ] ?? '-', mb_strlen( $text ) );
		return $text . "\n" . $under;
	}

	/**
	 * Splits text into chunks that each render within $max_cols.
	 *
	 * Words are greedily packed onto a chunk (breaking at spaces). If a single
	 * word still exceeds $max_cols, it is broken at the character level so no
	 * chunk ever overflows.
	 *
	 * @param string                     $text     Text to split.
	 * @param string|array<string,mixed> $font     Font used for width measurement.
	 * @param int                        $max_cols Maximum output width in columns.
	 * @return string[] Non-empty text chunks, each rendering ≤ $max_cols wide.
	 */
	private static function word_chunks( string $text, string|array $font, int $max_cols = self::MAX_COLS ): array {
		if ( self::art_width( self::render( $text, $font ) ) <= $max_cols ) {
			return array( $text );
		}

		$words   = (array) preg_split( '/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY );
		$chunks  = array();
		$current = '';

		foreach ( $words as $word ) {
			// Word alone exceeds $max_cols — split at character boundaries.
			if ( self::art_width( self::render( $word, $font ) ) > $max_cols ) {
				if ( '' !== $current ) {
					$chunks[] = $current;
					$current  = '';
				}
				$sub     = self::char_chunks( $word, $font, $max_cols );
				$last    = (string) array_pop( $sub );
				$chunks  = array_merge( $chunks, $sub );
				$current = $last;
				continue;
			}

			// Greedy pack: try adding this word to the current chunk.
			$candidate = '' === $current ? $word : $current . ' ' . $word;
			if ( self::art_width( self::render( $candidate, $font ) ) <= $max_cols ) {
				$current = $candidate;
			} else {
				$chunks[] = $current;
				$current  = $word;
			}
		}

		if ( '' !== $current ) {
			$chunks[] = $current;
		}

		return $chunks;
	}

	/**
	 * Splits a single (wordless) string into character-level chunks, each
	 * rendering within $max_cols.
	 *
	 * @param string                     $word     Text without spaces to split.
	 * @param string|array<string,mixed> $font     Font used for width measurement.
	 * @param int                        $max_cols Maximum output width in columns.
	 * @return string[] Character-level chunks.
	 */
	private static function char_chunks( string $word, string|array $font, int $max_cols = self::MAX_COLS ): array {
		$chars   = mb_str_split( $word );
		$chunks  = array();
		$current = '';

		foreach ( $chars as $ch ) {
			$candidate = $current . $ch;
			if ( '' === $current || self::art_width( self::render( $candidate, $font ) ) <= $max_cols ) {
				$current = $candidate;
			} else {
				$chunks[] = $current;
				$current  = $ch;
			}
		}

		if ( '' !== $current ) {
			$chunks[] = $current;
		}

		return $chunks;
	}

	/**
	 * Center-aligns a single ASCII art block within $max_cols.
	 *
	 * Uses the block's intrinsic width (widest line) to compute a single left
	 * padding so the whole block moves as a unit. Empty lines are left empty.
	 *
	 * @param string $art      Multi-line art returned by render().
	 * @param int    $max_cols Maximum output width in columns (default MAX_COLS).
	 * @return string Art with leading spaces added to each non-empty line.
	 */
	private static function center_art( string $art, int $max_cols = self::MAX_COLS ): string {
		$lines = explode( "\n", $art );
		$width = max( 1, max( array_map( 'strlen', $lines ) ) );
		$pad   = max( 0, intdiv( $max_cols - $width, 2 ) );
		if ( 0 === $pad ) {
			return $art;
		}
		$prefix = str_repeat( ' ', $pad );
		return implode(
			"\n",
			array_map( static fn( string $l ): string => '' !== $l ? $prefix . $l : '', $lines )
		);
	}

	/**
	 * Renders text using a named built-in font or a loaded FLF font array.
	 *
	 * When using a loaded FLF font (array), mixed case is preserved.
	 * When using a built-in font (string name), input is uppercased since
	 * the built-in fonts only define A–Z.
	 *
	 * @param string                     $text Text to render.
	 * @param string|array<string,mixed> $font Font name ('standard'|'small') or loaded FLF array.
	 * @return string Multi-line ASCII art (LF line endings, no trailing whitespace).
	 */
	public static function render( string $text, string|array $font = 'standard' ): string {
		if ( is_string( $font ) ) {
			$font_data = self::get_builtin_font( $font );
			$text      = strtoupper( $text ); // built-in fonts are uppercase-only.
		} else {
			$font_data = $font;

			/*
			 * Loaded FLF fonts support full ASCII; preserve case unless the font
			 * has no lowercase glyphs (fall back to uppercase).
			 */
			if ( ! isset( $font_data['chars']['a'] ) ) {
				$text = strtoupper( $text );
			}
		}

		return self::render_with_font( $text, $font_data );
	}

	/**
	 * Loads and parses an FLF font file.
	 *
	 * Returns a font array compatible with render(), or false on failure.
	 *
	 * @param string $path Absolute path to a .flf font file.
	 * @return array{height:int,hardblank:string,smushmode:int,chars:array<string,array<int,string>>}|false
	 */
	public static function load_flf( string $path ): array|false {
		if ( ! is_readable( $path ) ) {
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$raw = file_get_contents( $path );
		if ( false === $raw ) {
			return false;
		}

		$lines = explode( "\n", str_replace( "\r\n", "\n", $raw ) );

		/*
		 * FLF header: flf2a<hardblank> <height> <baseline> <maxlen> <old_layout> <comment_lines>
		 * Optional: [<print_dir> <full_layout> <codetag_count>].
		 */
		if ( ! preg_match( '/^flf2a(.) (\d+) \d+ \d+ (-?\d+) (\d+)(?:\s+\d+\s+(\d+))?/', $lines[0], $m ) ) {
			return false;
		}

		$hardblank     = $m[1];
		$height        = (int) $m[2];
		$old_layout    = (int) $m[3];
		$comment_lines = (int) $m[4];
		$full_layout   = isset( $m[5] ) && '' !== $m[5] ? (int) $m[5] : null;

		if ( $height < 1 ) {
			return false;
		}

		// Decode smushmode — same logic as figlet.c.
		if ( null !== $full_layout ) {
			$smushmode = $full_layout;
		} elseif ( 0 === $old_layout ) {
			$smushmode = self::SM_KERN;
		} elseif ( $old_layout < 0 ) {
			$smushmode = 0;
		} else {
			$smushmode = ( $old_layout & 31 ) | self::SM_SMUSH;
		}

		$offset = 1 + $comment_lines;

		// Parse characters starting at ASCII 32 (space).
		$chars      = array();
		$ord        = 32;
		$line_count = count( $lines );

		while ( $offset < $line_count && $ord <= 126 ) {
			$char_rows = array();

			for ( $r = 0; $r < $height; $r++ ) {
				$line = $lines[ $offset + $r ] ?? '';
				// Strip trailing @ markers (last row has @@, others have @).
				$line = rtrim( $line, '@' );
				// Keep hardblank chars intact; replaced with spaces only in final render.
				$char_rows[] = $line;
			}

			$chars[ chr( $ord ) ] = $char_rows;
			$offset              += $height;
			++$ord;
		}

		return array(
			'height'    => $height,
			'hardblank' => $hardblank,
			'smushmode' => $smushmode,
			'chars'     => $chars,
		);
	}

	/**
	 * -------------------------------------------------------------------------
	 * Private rendering engine (ported from figlet.c)
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Renders text using a font data array with proper figlet smushing.
	 *
	 * Ports the addchar/smushamt/smushem logic from figlet.c.
	 *
	 * @param string              $text      Text to render (case already handled by caller).
	 * @param array<string,mixed> $font_data Loaded font data (height, chars, smushmode, hardblank).
	 * @return string Multi-line ASCII art.
	 */
	private static function render_with_font( string $text, array $font_data ): string {
		$height    = (int) $font_data['height'];
		$chars     = (array) $font_data['chars'];
		$smushmode = (int) ( $font_data['smushmode'] ?? self::SM_KERN );
		$hardblank = (string) ( $font_data['hardblank'] ?? '$' );

		// One output string per row, grown as each character is added.
		$output_rows = array_fill( 0, $height, '' );
		$out_len     = 0;    // Tracks strlen( $output_rows[0] ) — all rows stay in sync.
		$prev_width  = 0;    // Width of the previously added character (for smushem).

		foreach ( mb_str_split( $text ) as $letter ) {
			if ( ! isset( $chars[ $letter ] ) ) {
				$letter = isset( $chars['?'] ) ? '?' : ' ';
			}

			$char_rows = $chars[ $letter ] ?? array_fill( 0, $height, '' );

			// Pad all rows of this character to a uniform natural width.
			$curr_width = max( 1, max( array_map( 'strlen', $char_rows ) ) );
			$padded     = array();
			for ( $r = 0; $r < $height; $r++ ) {
				$padded[ $r ] = str_pad( (string) ( $char_rows[ $r ] ?? '' ), $curr_width );
			}

			// Compute how many columns to overlap (port of smushamt()).
			$smush_amt = self::smushamt(
				$output_rows,
				$padded,
				$curr_width,
				$out_len,
				$smushmode,
				$hardblank,
				$prev_width
			);

			// Apply the character with smushing (port of addchar()).
			for ( $r = 0; $r < $height; $r++ ) {
				// Smush the overlapping columns.
				for ( $k = 0; $k < $smush_amt; $k++ ) {
					$col     = $out_len - $smush_amt + $k;
					$col     = max( 0, $col );
					$row_len = strlen( $output_rows[ $r ] );
					$lch     = ( $col < $row_len ) ? $output_rows[ $r ][ $col ] : ' ';
					$rch     = $padded[ $r ][ $k ];
					$merged  = self::smushem( $lch, $rch, $smushmode, $hardblank, $prev_width, $curr_width );
					if ( '' !== $merged ) {
						if ( $col >= $row_len ) {
							$output_rows[ $r ] .= str_repeat( ' ', $col - $row_len + 1 );
						}
						$output_rows[ $r ][ $col ] = $merged;
					}
				}
				// Append the non-overlapping portion of this character row.
				$output_rows[ $r ] .= substr( $padded[ $r ], $smush_amt );
			}

			$out_len    = strlen( $output_rows[0] );
			$prev_width = $curr_width;
		}

		// Replace hardblanks with spaces, rtrim, and drop trailing blank lines.
		$lines = array();
		foreach ( $output_rows as $row ) {
			$lines[] = rtrim( str_replace( $hardblank, ' ', $row ) );
		}

		$line_count = count( $lines );
		while ( 0 < $line_count && '' === end( $lines ) ) {
			array_pop( $lines );
			--$line_count;
		}

		return implode( "\n", $lines );
	}

	/**
	 * Returns the maximum number of columns by which the current character
	 * can be pushed into the current output line.
	 *
	 * Direct port of smushamt() from figlet.c.
	 *
	 * @param string[] $output_rows Current output rows.
	 * @param string[] $curr_char   Rows of the character being added (padded to $curr_width).
	 * @param int      $curr_width  Natural width of the character being added.
	 * @param int      $out_len     Current logical output length (= strlen( $output_rows[0] )).
	 * @param int      $smushmode   Active smush mode flags.
	 * @param string   $hardblank   Hardblank character for this font.
	 * @param int      $prev_width  Width of the previously added character.
	 * @return int Number of columns to overlap.
	 */
	private static function smushamt(
		array $output_rows,
		array $curr_char,
		int $curr_width,
		int $out_len,
		int $smushmode,
		string $hardblank,
		int $prev_width
	): int {
		if ( ( $smushmode & ( self::SM_SMUSH | self::SM_KERN ) ) === 0 ) {
			return 0;
		}

		$height   = count( $output_rows );
		$maxsmush = $curr_width;

		for ( $row = 0; $row < $height; $row++ ) {
			$out_row  = $output_rows[ $row ];
			$char_row = (string) ( $curr_char[ $row ] ?? '' );

			/*
			 * Find the rightmost non-space position in the output row.
			 * $linebd = count of leading non-trailing-space chars (C: 0-based index of last non-space).
			 */
			$linebd = strlen( $out_row );
			while ( $linebd > 0 && ' ' === $out_row[ $linebd - 1 ] ) {
				--$linebd;
			}
			$ch1 = ( $linebd > 0 ) ? $out_row[ $linebd - 1 ] : '';

			// Find the leftmost non-space position in the current character row.
			$char_len = strlen( $char_row );
			$charbd   = 0;
			while ( $charbd < $char_len && ' ' === $char_row[ $charbd ] ) {
				++$charbd;
			}
			$ch2 = ( $charbd < $char_len ) ? $char_row[ $charbd ] : '';

			/*
			 * Port of: amt = charbd + outlinelen - 1 - linebd  (C uses 0-based linebd).
			 * My $linebd = C's linebd + 1 when non-zero; when zero, C's linebd is also 0.
			 */
			$c_linebd = ( $linebd > 0 ) ? $linebd - 1 : 0;
			$amt      = $charbd + $out_len - 1 - $c_linebd;

			if ( '' === $ch1 || ' ' === $ch1 ) {
				++$amt;
			} elseif ( '' !== $ch2 ) {
				if ( '' !== self::smushem( $ch1, $ch2, $smushmode, $hardblank, $prev_width, $curr_width ) ) {
					++$amt;
				}
			}

			if ( $amt < $maxsmush ) {
				$maxsmush = $amt;
			}
		}

		return max( 0, $maxsmush );
	}

	/**
	 * Attempts to smush two characters into one according to smushmode.
	 *
	 * Returns the smushed character, or '' if smushing is not possible.
	 * (Equivalent to figlet.c smushem(), which returns '\0' on failure.)
	 *
	 * Direct port of smushem() from figlet.c.
	 *
	 * @param string $lch       Left character.
	 * @param string $rch       Right character.
	 * @param int    $smushmode Active smush mode flags.
	 * @param string $hardblank Hardblank character for this font.
	 * @param int    $prev_width Width of the previous character (width < 2 disables overlap).
	 * @param int    $curr_width Width of the current character (width < 2 disables overlap).
	 * @return string Smushed character, or '' if smushing is not possible.
	 */
	private static function smushem(
		string $lch,
		string $rch,
		int $smushmode,
		string $hardblank,
		int $prev_width,
		int $curr_width
	): string {
		if ( ' ' === $lch ) {
			return $rch;
		}
		if ( ' ' === $rch ) {
			return $lch;
		}

		// Disallow overlapping if either character has width < 2.
		if ( $prev_width < 2 || $curr_width < 2 ) {
			return '';
		}

		// Kerning only — no smushing.
		if ( ( $smushmode & self::SM_SMUSH ) === 0 ) {
			return '';
		}

		if ( ( $smushmode & 63 ) === 0 ) {
			// Universal overlapping: visible character wins; right char wins ties.
			if ( $lch === $hardblank ) {
				return $rch;
			}
			if ( $rch === $hardblank ) {
				return $lch;
			}
			return $rch;
		}

		if ( $smushmode & self::SM_HARDBLANK ) {
			if ( $lch === $hardblank && $rch === $hardblank ) {
				return $lch;
			}
		}

		if ( $lch === $hardblank || $rch === $hardblank ) {
			return '';
		}

		if ( $smushmode & self::SM_EQUAL ) {
			if ( $lch === $rch ) {
				return $lch;
			}
		}

		if ( $smushmode & self::SM_LOWLINE ) {
			if ( '_' === $lch && false !== strpos( '|/\\[]{}()<>', $rch ) ) {
				return $rch;
			}
			if ( '_' === $rch && false !== strpos( '|/\\[]{}()<>', $lch ) ) {
				return $lch;
			}
		}

		if ( $smushmode & self::SM_HIERARCHY ) {
			if ( '|' === $lch && false !== strpos( '/\\[]{}()<>', $rch ) ) {
				return $rch;
			}
			if ( '|' === $rch && false !== strpos( '/\\[]{}()<>', $lch ) ) {
				return $lch;
			}
			if ( false !== strpos( '/\\', $lch ) && false !== strpos( '[]{}()<>', $rch ) ) {
				return $rch;
			}
			if ( false !== strpos( '/\\', $rch ) && false !== strpos( '[]{}()<>', $lch ) ) {
				return $lch;
			}
			if ( false !== strpos( '[]', $lch ) && false !== strpos( '{}()<>', $rch ) ) {
				return $rch;
			}
			if ( false !== strpos( '[]', $rch ) && false !== strpos( '{}()<>', $lch ) ) {
				return $lch;
			}
			if ( false !== strpos( '{}', $lch ) && false !== strpos( '()<>', $rch ) ) {
				return $rch;
			}
			if ( false !== strpos( '{}', $rch ) && false !== strpos( '()<>', $lch ) ) {
				return $lch;
			}
			if ( false !== strpos( '()', $lch ) && false !== strpos( '<>', $rch ) ) {
				return $rch;
			}
			if ( false !== strpos( '()', $rch ) && false !== strpos( '<>', $lch ) ) {
				return $lch;
			}
		}

		if ( $smushmode & self::SM_PAIR ) {
			if ( '[' === $lch && ']' === $rch ) {
				return '|';
			}
			if ( ']' === $lch && '[' === $rch ) {
				return '|';
			}
			if ( '{' === $lch && '}' === $rch ) {
				return '|';
			}
			if ( '}' === $lch && '{' === $rch ) {
				return '|';
			}
			if ( '(' === $lch && ')' === $rch ) {
				return '|';
			}
			if ( ')' === $lch && '(' === $rch ) {
				return '|';
			}
		}

		if ( $smushmode & self::SM_BIGX ) {
			if ( '/' === $lch && '\\' === $rch ) {
				return '|';
			}
			if ( '\\' === $lch && '/' === $rch ) {
				return 'Y';
			}
			if ( '>' === $lch && '<' === $rch ) {
				return 'X';
			}
		}

		return '';
	}

	/**
	 * Returns the maximum line width of a rendered ASCII art block.
	 *
	 * @param string $art Multi-line ASCII art.
	 * @return int Maximum line length in characters.
	 */
	private static function art_width( string $art ): int {
		$max = 0;
		foreach ( explode( "\n", $art ) as $line ) {
			$len = strlen( $line );
			if ( $len > $max ) {
				$max = $len;
			}
		}
		return $max;
	}

	/**
	 * -------------------------------------------------------------------------
	 * Built-in font cache
	 * -------------------------------------------------------------------------
	 */

	/**
	 * In-memory font cache.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private static array $cache = array();

	/**
	 * -------------------------------------------------------------------------
	 * Built-in font cache
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Loads a font by name from the assets/ directory, falling back to the
	 * built-in PHP font arrays when the .flf file is not available.
	 *
	 * Caches results keyed by name so the file is only parsed once.
	 *
	 * @param string $name Font name ('standard' or 'small').
	 * @return array<string,mixed>|string Font data array, or font name string if
	 *                                    the .flf file couldn't be loaded (triggers
	 *                                    built-in fallback in render()).
	 */
	private static function load_font_file( string $name ): array|string {
		$cache_key = 'file_' . $name;
		if ( isset( self::$cache[ $cache_key ] ) ) {
			return self::$cache[ $cache_key ];
		}

		/*
		 * GOPHERPRESS_DIR is defined when running under WordPress or the CLI daemon.
		 * When running in unit tests it points to the project root.
		 */
		$assets_dir = defined( 'GOPHERPRESS_DIR' ) ? GOPHERPRESS_DIR . 'assets/' : __DIR__ . '/../assets/';
		$path       = $assets_dir . $name . '.flf';
		$loaded     = self::load_flf( $path );

		$result = ( false !== $loaded ) ? $loaded : $name;

		self::$cache[ $cache_key ] = $result;
		return $result;
	}

		/**
		 * Returns a built-in font by name, loading it on first use.
		 *
		 * @param string $name Font name: 'standard' or 'small'.
		 * @return array<string,mixed> Font data array.
		 */
	private static function get_builtin_font( string $name ): array {
		if ( ! isset( self::$cache[ $name ] ) ) {
			self::$cache[ $name ] = ( 'small' === $name )
				? self::font_small()
				: self::font_standard();
		}
		return self::$cache[ $name ];
	}

	/**
	 * -------------------------------------------------------------------------
	 * Built-in Standard font (6 rows)
	 * Inspired by the Standard figlet font by Glenn Chappell & Ian Chai.
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Returns built-in Standard font data (6-row character height).
	 *
	 * @return array<string,mixed>
	 */
	private static function font_standard(): array {
		// phpcs:disable Squiz.WhiteSpace.SuperfluousWhitespace.EndLine,Squiz.Strings.DoubleQuoteUsage.NotRequired,PSR2.Methods.FunctionClosingBrace.SpacingBeforeClose
		return array(
			'height'    => 6,
			'hardblank' => '$',
			'smushmode' => self::SM_KERN,
			'chars'     => array(
				' '  => array( '     ', '     ', '     ', '     ', '     ', '     ' ),
				'A'  => array( '    _    ', '   / \\   ', '  / _ \\  ', ' / ___ \\ ', '/_/   \\_\\', '         ' ),
				'B'  => array( ' ____  ', '| __ ) ', '|  _ \\ ', '| |_) |', '|____/ ', '       ' ),
				'C'  => array( '  ____ ', ' / ___|', '| |    ', '| |___ ', ' \\____|', '       ' ),
				'D'  => array( ' ____  ', '|  _ \\ ', '| | | |', '| |_| |', '|____/ ', '       ' ),
				'E'  => array( ' _____', '| ____|', '|  _|  ', '| |___ ', '|_____|', '      ' ),
				'F'  => array( ' _____ ', '|  ___|', '| |_   ', '|  _|  ', '|_|    ', '       ' ),
				'G'  => array( '  ____ ', ' / ___|', '| |  _ ', '| |_| |', ' \\____|', '       ' ),
				'H'  => array( ' _   _ ', '| | | |', '| |_| |', '|  _  |', '|_| |_|', '       ' ),
				'I'  => array( ' ___ ', '|_ _|', ' | | ', ' | | ', '|___|', '     ' ),
				'J'  => array( '     _ ', '    | |', '    | |', ' _  | |', '| |_| |', ' \\___/ ' ),
				'K'  => array( ' _  __ ', "| |/ / ", "| ' /  ", '| . \\  ', '|_|\\_\\ ', '       ' ),
				'L'  => array( ' _     ', '| |    ', '| |    ', '| |___ ', '|_____|', '       ' ),
				'M'  => array( ' __  __ ', '|  \\/  |', '| |\\/| |', '| |  | |', '|_|  |_|', '        ' ),
				'N'  => array( ' _   _ ', '| \\ | |', '|  \\| |', '| |\\  |', '|_| \\_|', '       ' ),
				'O'  => array( '  ___  ', ' / _ \\ ', '| | | |', '| |_| |', ' \\___/ ', '       ' ),
				'P'  => array( ' ____  ', '|  _ \\ ', '| |_) |', '|  __/ ', '|_|    ', '       ' ),
				'Q'  => array( '  ___  ', ' / _ \\ ', '| | | |', '| |_| |', ' \\__\\_\\', '       ' ),
				'R'  => array( ' ____  ', '|  _ \\ ', '| |_) |', '|  _ < ', '|_| \\_\\', '       ' ),
				'S'  => array( ' ____  ', '/ ___|', '\\___ \\ ', ' ___) |', '|____/ ', '       ' ),
				'T'  => array( ' _____ ', '|_   _|', '  | |  ', '  | |  ', '  |_|  ', '       ' ),
				'U'  => array( ' _   _ ', '| | | |', '| | | |', '| |_| |', ' \\___/ ', '       ' ),
				'V'  => array( '__   __', '\\ \\ / /', ' \\ V / ', '  > <  ', ' /_/\\_\\', '       ' ),
				'W'  => array( '__        __ ', '\\ \\      / /', ' \\ \\ /\\ / / ', '  \\ V  V /  ', '   \\_/\\_/   ', '            ' ),
				'X'  => array( '__  __', '\\ \\/ /', ' \\  / ', ' /  \\ ', '/_/\\_\\', '      ' ),
				'Y'  => array( '__   __', '\\ \\ / /', ' \\ V / ', '  | |  ', '  |_|  ', '       ' ),
				'Z'  => array( ' _____', '|__  /', '  / / ', ' / /_ ', '/____|', '      ' ),
				'0'  => array( '  ___  ', ' / _ \\ ', '| | | |', '| |_| |', ' \\___/ ', '       ' ),
				'1'  => array( ' _ ', '/ |', '| |', '| |', '|_|', '   ' ),
				'2'  => array( ' ____  ', '|___ \\ ', '  __) |', ' / __/ ', '|_____|', '       ' ),
				'3'  => array( ' _____ ', '|___ / ', '  |_ \\ ', ' ___) |', '|____/ ', '       ' ),
				'4'  => array( ' _  _  ', '| || | ', '| || |_', '|__   _|', '   |_|  ', '        ' ),
				'5'  => array( ' ____  ', '| ___|', '\\___ \\ ', ' ___) |', '|____/ ', '       ' ),
				'6'  => array( '  __   ', " / /_  ", "| '_ \\ ", '| (_) |', ' \\___/ ', '       ' ),
				'7'  => array( ' _____ ', '|___  /', '   / / ', '  / /  ', ' /_/   ', '       ' ),
				'8'  => array( '  ___  ', ' ( _ ) ', ' / _ \\ ', '| (_) |', ' \\___/ ', '       ' ),
				'9'  => array( '  ___  ', ' / _ \\ ', '| (_) |', ' \\__, /', '   /_/ ', '       ' ),
				'!'  => array( ' _ ', '| |', '| |', '|_|', '(_)', '   ' ),
				'?'  => array( ' ___ ', '|__ \\', '  / /', ' |_| ', ' (_) ', '     ' ),
				'.'  => array( '   ', '   ', '   ', ' _ ', '(_)', '   ' ),
				','  => array( '   ', '   ', '   ', ' _ ', '( )', '|/ ' ),
				'-'  => array( '      ', ' ____ ', '|____|', '      ', '      ', '      ' ),
				':'  => array( '   ', ' _ ', '(_)', ' _ ', '(_)', '   ' ),
				'\'' => array( ' _ ', '( )', '|/ ', '   ', '   ', '   ' ),
				'"'  => array( ' _ _ ', '( | )', ' V  ', '    ', '    ', '    ' ),
				'/'  => array( '    /', '   / ', '  /  ', ' /   ', '/    ', '     ' ),
				'('  => array( '  _', ' / ', '| | ', '| | ', ' \\ ', '  - ' ),
				')'  => array( '_  ', ' \\ ', ' | |', ' | |', ' / ', '-   ' ),
				'&'  => array( '  ___  ', ' ( _ ) ', " / _ \\ ", '( (_) |', ' \\___/ ', '       ' ),
				'+'  => array( '   _  ', '  | | ', ' _| |_', '|_   _|', '  |_|  ', '       ' ),
				'@'  => array( '  ___ ', ' / _ \\', '| | | |', '| |_| |', ' \\__,_|', '        ' ),
				'#'  => array( ' _  _ ', '| || |', '|_  _|', '|_  _|', '  ||  ', '       ' ),
			),
		);
		// phpcs:enable Squiz.WhiteSpace.SuperfluousWhitespace.EndLine,Squiz.Strings.DoubleQuoteUsage.NotRequired,PSR2.Methods.FunctionClosingBrace.SpacingBeforeClose
	}

	/**
	 * -------------------------------------------------------------------------
	 * Built-in Small font (4 rows)
	 * A compact figlet-style font for h2–h3 subheadings.
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Returns built-in Small font data (4-row character height).
	 *
	 * @return array<string,mixed>
	 */
	private static function font_small(): array {
		// phpcs:disable Squiz.WhiteSpace.SuperfluousWhitespace.EndLine,Squiz.Strings.DoubleQuoteUsage.NotRequired,PSR2.Methods.FunctionClosingBrace.SpacingBeforeClose
		return array(
			'height'    => 4,
			'hardblank' => '$',
			'smushmode' => self::SM_KERN,
			'chars'     => array(
				' '  => array( '  ', '  ', '  ', '  ' ),
				'A'  => array( ' /\\ ', '/--\\', '/  \\', '    ' ),
				'B'  => array( '|_) ', '|_) ', '|_/ ', '    ' ),
				'C'  => array( ' _ ', '/ |', '\\_|', '   ' ),
				'D'  => array( '|\\ ', '| )', '|/ ', '   ' ),
				'E'  => array( '|_', '|_ ', '|_ ', '   ' ),
				'F'  => array( '|_', '|_ ', '|  ', '   ' ),
				'G'  => array( ' _ ', '/ _', '\\_|', '   ' ),
				'H'  => array( '| |', '|_|', '| |', '   ' ),
				'I'  => array( '|', '|', '|', ' ' ),
				'J'  => array( ' |', ' |', '_|', '  ' ),
				'K'  => array( '|\\ ', '|/ ', '|\\ ', '   ' ),
				'L'  => array( '|  ', '|  ', '|_ ', '   ' ),
				'M'  => array( '|\\/|', '|  |', '|  |', '    ' ),
				'N'  => array( '|\\ |', '| \\|', '|  |', '    ' ),
				'O'  => array( ' _ ', '| |', '|_|', '   ' ),
				'P'  => array( '|_)', '|  ', '|  ', '   ' ),
				'Q'  => array( ' _  ', '| | ', '|_\\ ', '    ' ),
				'R'  => array( '|_)', '|_\\ ', '|  \\', '    ' ),
				'S'  => array( ' _ ', '\\ _', ' _/', '   ' ),
				'T'  => array( '-|- ', ' |  ', ' |  ', '    ' ),
				'U'  => array( '| |', '| |', '|_|', '   ' ),
				'V'  => array( '\\ /', ' V ', ' V ', '   ' ),
				'W'  => array( '\\ /', '\\ /', 'W W ', '    ' ),
				'X'  => array( '\\ /', ' X ', '/ \\', '   ' ),
				'Y'  => array( '\\ /', ' V ', ' | ', '   ' ),
				'Z'  => array( '_ ', ' /', '/_ ', '   ' ),
				'0'  => array( ' _ ', '|0|', '|_|', '   ' ),
				'1'  => array( ' 1', ' |', ' |', '  ' ),
				'2'  => array( ' _', '_/', '2_', '  ' ),
				'3'  => array( ' _', '_)', '_)', '  ' ),
				'4'  => array( '|_|', '  |', '  |', '   ' ),
				'5'  => array( '5_', '\\ ', '_/', '  ' ),
				'6'  => array( ' _', '6_', '|_)', '   ' ),
				'7'  => array( '7_', ' /', ' / ', '   ' ),
				'8'  => array( ' _ ', '(_)', '(_)', '   ' ),
				'9'  => array( ' _', '(_|', ' _/', '   ' ),
				'!'  => array( '!', '|', '.', ' ' ),
				'?'  => array( '?_', ' )', ' . ', '   ' ),
				'.'  => array( ' ', ' ', '.', ' ' ),
				','  => array( ' ', ' ', ',', ' ' ),
				'-'  => array( '  ', '--', '  ', '  ' ),
				':'  => array( '.', ' ', '.', ' ' ),
				'\'' => array( "'", '/', ' ', ' ' ),
			),
		);
		// phpcs:enable Squiz.WhiteSpace.SuperfluousWhitespace.EndLine,Squiz.Strings.DoubleQuoteUsage.NotRequired,PSR2.Methods.FunctionClosingBrace.SpacingBeforeClose
	}
}
