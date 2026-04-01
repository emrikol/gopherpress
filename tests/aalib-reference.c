/**
 * aalib-reference.c
 *
 * Reference renderer: drives the real aalib library with known test patterns
 * and dumps character output to stdout. The PHP port (aalib-compare.php) runs
 * identical patterns and its output is diffed against this program's output to
 * validate correctness.
 *
 * Usage:
 *   ./aalib-reference [--dither=none|floyd|errordistrib]
 *
 * Output format (one block per test pattern):
 *   === pattern_name gamma=G bright=B contrast=C dither=D ===
 *   <scr_width characters per line, scr_height lines>
 *
 * Build:
 *   cc -o tests/aalib-reference tests/aalib-reference.c \
 *     -I/opt/homebrew/Cellar/aalib/1.4rc5_2/include \
 *     -L/opt/homebrew/Cellar/aalib/1.4rc5_2/lib -laa -lm
 */

#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <aalib.h>

/* ── Helpers ─────────────────────────────────────────────────────────────── */

/**
 * Fill a 2D region of the aalib image buffer so that every cell (cx, cy)
 * has a uniform luminance value.  cell_w/cell_h must evenly divide imgw/imgh.
 */
static void fill_cell(
    unsigned char *buf,
    int imgw, int /* imgh unused */,
    int cell_w, int cell_h,
    int cx, int cy,
    unsigned char lum
) {
    for (int dy = 0; dy < cell_h; dy++) {
        for (int dx = 0; dx < cell_w; dx++) {
            buf[(cy * cell_h + dy) * imgw + (cx * cell_w + dx)] = lum;
        }
    }
}

/** Print the rendered character grid to stdout. */
static void dump_text(aa_context *c) {
    int scrw = aa_scrwidth(c);
    int scrh = aa_scrheight(c);
    char *text = aa_text(c);
    for (int y = 0; y < scrh; y++) {
        for (int x = 0; x < scrw; x++) {
            putchar((unsigned char)text[y * scrw + x]);
        }
        putchar('\n');
    }
}

/* ── Test patterns ───────────────────────────────────────────────────────── */

/** Horizontal gradient: cell (cx,*) → lum = cx*255/(scrw-1). */
static void pattern_gradient(
    unsigned char *buf, int imgw, int imgh,
    int scrw, int scrh, int cell_w, int cell_h
) {
    (void)imgh;
    for (int cy = 0; cy < scrh; cy++) {
        for (int cx = 0; cx < scrw; cx++) {
            int lum = (scrw > 1) ? (cx * 255 / (scrw - 1)) : 127;
            fill_cell(buf, imgw, imgh, cell_w, cell_h, cx, cy, (unsigned char)lum);
        }
    }
}

/** Alternating black/white columns: cell (cx,*) → 0 if cx even, 255 if odd. */
static void pattern_stripes(
    unsigned char *buf, int imgw, int imgh,
    int scrw, int scrh, int cell_w, int cell_h
) {
    (void)imgh;
    for (int cy = 0; cy < scrh; cy++) {
        for (int cx = 0; cx < scrw; cx++) {
            unsigned char lum = (cx % 2 == 0) ? 0 : 255;
            fill_cell(buf, imgw, imgh, cell_w, cell_h, cx, cy, lum);
        }
    }
}

/** Solid uniform grey: all cells = lum. */
static void pattern_solid(
    unsigned char *buf, int imgw, int imgh,
    int scrw, int scrh, int cell_w, int cell_h,
    unsigned char lum
) {
    (void)imgh; (void)scrw; (void)scrh;
    memset(buf, lum, (size_t)(imgw * imgh));
    /* Silence unused-parameter warnings */
    (void)cell_w; (void)cell_h;
}

/**
 * Ramp: 20 specific luminance values repeated across the width.
 * Column cx gets ramp[cx % 20].
 */
static void pattern_ramp(
    unsigned char *buf, int imgw, int imgh,
    int scrw, int scrh, int cell_w, int cell_h
) {
    static const unsigned char ramp[20] = {
        0, 13, 27, 40, 54, 67, 80, 94, 107, 120,
        134, 147, 161, 174, 188, 201, 214, 228, 241, 255
    };
    (void)imgh;
    for (int cy = 0; cy < scrh; cy++) {
        for (int cx = 0; cx < scrw; cx++) {
            fill_cell(buf, imgw, imgh, cell_w, cell_h, cx, cy, ramp[cx % 20]);
        }
    }
}

/* ── Main ────────────────────────────────────────────────────────────────── */

int main(int argc, char *argv[]) {
    /* Parse --dither=none|floyd|errordistrib */
    enum aa_dithering_mode dither_mode = AA_FLOYD_S;
    for (int i = 1; i < argc; i++) {
        if (strncmp(argv[i], "--dither=", 9) == 0) {
            const char *d = argv[i] + 9;
            if (strcmp(d, "none") == 0)         dither_mode = AA_NONE;
            else if (strcmp(d, "floyd") == 0)   dither_mode = AA_FLOYD_S;
            else if (strcmp(d, "errordistrib") == 0) dither_mode = AA_ERRORDISTRIB;
        }
    }

    /* Initialise: use maxwidth=80 → guaranteed scr=80×25, img=160×50, cell=2×2 */
    struct aa_hardware_params hwp;
    memcpy(&hwp, &aa_defparams, sizeof(hwp));
    hwp.maxwidth = 80;

    aa_context *c = aa_init(&mem_d, &hwp, NULL);
    if (!c) {
        fprintf(stderr, "aa_init failed\n");
        return 1;
    }

    int imgw   = aa_imgwidth(c);
    int imgh   = aa_imgheight(c);
    int scrw   = aa_scrwidth(c);
    int scrh   = aa_scrheight(c);
    int cell_w = imgw / scrw;
    int cell_h = imgh / scrh;

    fprintf(stderr, "aalib: scr=%dx%d  img=%dx%d  cell=%dx%d\n",
            scrw, scrh, imgw, imgh, cell_w, cell_h);
    fprintf(stderr, "defrenderparams: gamma=%.4f bright=%d contrast=%d dither=%d\n",
            aa_defrenderparams.gamma,
            aa_defrenderparams.bright,
            aa_defrenderparams.contrast,
            (int)aa_defrenderparams.dither);

    unsigned char *img = (unsigned char *)aa_image(c);

    /* Build render params: use aalib defaults but override dither mode */
    aa_renderparams rp;
    memcpy(&rp, &aa_defrenderparams, sizeof(rp));
    rp.dither = dither_mode;

    const char *dither_name =
        (dither_mode == AA_NONE)        ? "none" :
        (dither_mode == AA_FLOYD_S)     ? "floyd" : "errordistrib";

    /* ── gradient ── */
    memset(img, 0, (size_t)(imgw * imgh));
    pattern_gradient(img, imgw, imgh, scrw, scrh, cell_w, cell_h);
    aa_render(c, &rp, 0, 0, scrw, scrh);
    printf("=== gradient gamma=%.4f bright=%d contrast=%d dither=%s ===\n",
           rp.gamma, rp.bright, rp.contrast, dither_name);
    dump_text(c);

    /* ── stripes ── */
    memset(img, 0, (size_t)(imgw * imgh));
    pattern_stripes(img, imgw, imgh, scrw, scrh, cell_w, cell_h);
    aa_render(c, &rp, 0, 0, scrw, scrh);
    printf("=== stripes gamma=%.4f bright=%d contrast=%d dither=%s ===\n",
           rp.gamma, rp.bright, rp.contrast, dither_name);
    dump_text(c);

    /* ── solid black ── */
    pattern_solid(img, imgw, imgh, scrw, scrh, cell_w, cell_h, 0);
    aa_render(c, &rp, 0, 0, scrw, scrh);
    printf("=== solid_black gamma=%.4f bright=%d contrast=%d dither=%s ===\n",
           rp.gamma, rp.bright, rp.contrast, dither_name);
    dump_text(c);

    /* ── solid white ── */
    pattern_solid(img, imgw, imgh, scrw, scrh, cell_w, cell_h, 255);
    aa_render(c, &rp, 0, 0, scrw, scrh);
    printf("=== solid_white gamma=%.4f bright=%d contrast=%d dither=%s ===\n",
           rp.gamma, rp.bright, rp.contrast, dither_name);
    dump_text(c);

    /* ── solid mid-grey ── */
    pattern_solid(img, imgw, imgh, scrw, scrh, cell_w, cell_h, 128);
    aa_render(c, &rp, 0, 0, scrw, scrh);
    printf("=== solid_mid gamma=%.4f bright=%d contrast=%d dither=%s ===\n",
           rp.gamma, rp.bright, rp.contrast, dither_name);
    dump_text(c);

    /* ── ramp ── */
    memset(img, 0, (size_t)(imgw * imgh));
    pattern_ramp(img, imgw, imgh, scrw, scrh, cell_w, cell_h);
    aa_render(c, &rp, 0, 0, scrw, scrh);
    printf("=== ramp gamma=%.4f bright=%d contrast=%d dither=%s ===\n",
           rp.gamma, rp.bright, rp.contrast, dither_name);
    dump_text(c);

    aa_close(c);
    return 0;
}
