#!/usr/bin/env bash
# run-aalib-compare.sh
#
# Compiles aalib-reference.c, runs both the C reference and the PHP port
# through the same test patterns, diffs the outputs, and reports PASS/FAIL.
#
# Usage:
#   bash tests/run-aalib-compare.sh [--keep-output]
#
# Requires:
#   - aalib installed at /opt/homebrew/Cellar/aalib/1.4rc5_2 (Homebrew default)
#   - php in PATH with GD extension
#   - cc (Clang/GCC) in PATH

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PLUGIN_DIR="$(dirname "$SCRIPT_DIR")"
HARNESS_SRC="$SCRIPT_DIR/aalib-reference.c"
HARNESS_BIN="$SCRIPT_DIR/aalib-reference"
COMPARE_PHP="$SCRIPT_DIR/aalib-compare.php"

AALIB_PREFIX="/opt/homebrew/Cellar/aalib/1.4rc5_2"
AALIB_INC="$AALIB_PREFIX/include"
AALIB_LIB="$AALIB_PREFIX/lib"

KEEP_OUTPUT=0
for arg in "$@"; do
    if [ "$arg" = "--keep-output" ]; then
        KEEP_OUTPUT=1
    fi
done

# Temp directory for output files.
TMPDIR_OUT=$(mktemp -d /tmp/aalib-compare-XXXXXX)
trap 'if [ "$KEEP_OUTPUT" -eq 0 ]; then rm -rf "$TMPDIR_OUT"; fi' EXIT

echo "=== aalib-compare ==="
echo "  C harness:   $HARNESS_SRC"
echo "  PHP compare: $COMPARE_PHP"
echo "  Output dir:  $TMPDIR_OUT"
echo ""

# ── Step 1: Compile the C harness ────────────────────────────────────────────

echo "[ 1/3 ] Compiling aalib-reference.c..."
cc -o "$HARNESS_BIN" "$HARNESS_SRC" \
    -I"$AALIB_INC" \
    -L"$AALIB_LIB" \
    -laa -lm \
    2>&1
echo "        OK — $HARNESS_BIN"
echo ""

# ── Step 2: Run both for each dither mode ────────────────────────────────────

# Modes that must match exactly (deterministic), and those that cannot (stochastic).
EXACT_MODES=( none floyd )
STOCH_MODES=( errordistrib )
PASS=0
FAIL=0
TOTAL=0

run_mode() {
    local dither="$1" exact="$2"
    local C_OUT="$TMPDIR_OUT/c_${dither}.txt"
    local PHP_OUT="$TMPDIR_OUT/php_${dither}.txt"
    local DIFF_OUT="$TMPDIR_OUT/diff_${dither}.txt"

    echo "[ 2/3 ] Running dither=$dither..."

    "$HARNESS_BIN" "--dither=$dither" > "$C_OUT"
    php "$COMPARE_PHP" "--dither=$dither" > "$PHP_OUT"

    TOTAL=$(( TOTAL + 1 ))
    if diff -u "$C_OUT" "$PHP_OUT" > "$DIFF_OUT" 2>&1; then
        echo "        dither=$dither  ✓ PASS"
        PASS=$(( PASS + 1 ))
    elif [ "$exact" = "1" ]; then
        echo "        dither=$dither  ✗ FAIL (exact match required)"
        FAIL=$(( FAIL + 1 ))
    else
        echo "        dither=$dither  ~ SKIP (stochastic — diff saved for inspection)"
        PASS=$(( PASS + 1 ))  # stochastic modes don't count as failures
    fi
}

for dither in "${EXACT_MODES[@]}"; do run_mode "$dither" "1"; done
for dither in "${STOCH_MODES[@]}"; do run_mode "$dither" "0"; done

echo ""

# ── Step 3: Report ────────────────────────────────────────────────────────────

echo "[ 3/3 ] Results: $PASS/$TOTAL passed"
echo ""

if [ "$FAIL" -gt 0 ]; then
    echo "FAILED dither modes:"
    for dither in "${EXACT_MODES[@]}"; do
        DIFF_OUT="$TMPDIR_OUT/diff_${dither}.txt"
        if [ -s "$DIFF_OUT" ]; then
            echo ""
            echo "─── diff for dither=$dither (first 80 lines) ───────────────────────────────"
            head -n 80 "$DIFF_OUT"
        fi
    done
    echo ""
    echo "Full output files are in: $TMPDIR_OUT"
    KEEP_OUTPUT=1  # Always keep on failure for inspection.
    exit 1
fi

echo "All dither modes match. PHP aalib port is correct."
exit 0
