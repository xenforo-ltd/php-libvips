#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include <inttypes.h>

#include "php.h"
#include "zend_operators.h"

#include "php_libvips.h"
#include "compat.h"

uint32_t php_vips_parse_format_list(const char *ini_name, const char *list)
{
	uint32_t mask = 0;
	const char *p = list ? list : "";

	while (*p != '\0') {
		const char *end = strchr(p, ',');
		size_t len = end ? (size_t)(end - p) : strlen(p);
		const char *start = p;
		php_vips_format f;

		p += len + (end ? 1 : 0);

		while (len > 0 && isspace((unsigned char)*start)) {
			start++;
			len--;
		}
		while (len > 0 && isspace((unsigned char)start[len - 1])) {
			len--;
		}
		if (len == 0) {
			continue;
		}

		if (!php_vips_format_from_name(start, len, &f)) {
			php_error_docref(NULL, E_WARNING, "%s: unknown format \"%.*s\" ignored", ini_name, (int)len,
							 start);
		} else if (strcmp(ini_name, "libvips.allow_untrusted_loaders") == 0 && f != PHP_VIPS_AVIF &&
				   f != PHP_VIPS_JXL) {
			php_error_docref(NULL, E_WARNING, "%s: \"%s\" ignored, only avif and jxl can be listed", ini_name,
							 php_vips_format_name(f));
		} else {
			mask |= 1u << f;
		}
	}
	return mask;
}

bool php_vips_format_untrusted_allowed(php_vips_format f)
{
	return (VIPS_G(untrusted_allowed_mask) & (1u << f)) != 0;
}

bool php_vips_format_allowed_load(php_vips_format f)
{
	return (VIPS_G(allowed_load_mask) & (1u << f)) != 0;
}

bool php_vips_format_allowed_save(php_vips_format f)
{
	return (VIPS_G(allowed_save_mask) & (1u << f)) != 0;
}

void php_vips_limits_from_ini(php_vips_limits *out)
{
	out->max_width = VIPS_G(max_width);
	out->max_height = VIPS_G(max_height);
	out->max_pixels = VIPS_G(max_pixels);
	out->max_frames = VIPS_G(max_frames);
	out->max_total_pixels = VIPS_G(max_total_pixels);
}

zend_result php_vips_limits_check(const php_vips_limits *l, zend_long w, zend_long h, zend_long frames)
{
	zend_long pixels, total;
	bool pixels_overflow;

	if (l->max_width > 0 && w > l->max_width) {
		zend_throw_exception_ex(php_vips_limit_exceeded_exception_ce, 0,
								"Image width " ZEND_LONG_FMT " exceeds the limit of " ZEND_LONG_FMT, w,
								l->max_width);
		return FAILURE;
	}
	if (l->max_height > 0 && h > l->max_height) {
		zend_throw_exception_ex(php_vips_limit_exceeded_exception_ce, 0,
								"Image height " ZEND_LONG_FMT " exceeds the limit of " ZEND_LONG_FMT, h,
								l->max_height);
		return FAILURE;
	}
	if (l->max_frames > 0 && frames > l->max_frames) {
		zend_throw_exception_ex(php_vips_limit_exceeded_exception_ce, 0,
								"Image frame count " ZEND_LONG_FMT " exceeds the limit of " ZEND_LONG_FMT,
								frames, l->max_frames);
		return FAILURE;
	}

	pixels_overflow = __builtin_mul_overflow(w, h, &pixels);
	if (l->max_pixels > 0 && (pixels_overflow || pixels > l->max_pixels)) {
		zend_throw_exception_ex(php_vips_limit_exceeded_exception_ce, 0,
								"Image size " ZEND_LONG_FMT "x" ZEND_LONG_FMT
								" exceeds the limit of " ZEND_LONG_FMT " pixels",
								w, h, l->max_pixels);
		return FAILURE;
	}
	if (l->max_total_pixels > 0) {
		bool total_overflow = pixels_overflow || __builtin_mul_overflow(pixels, frames, &total);

		if (total_overflow || total > l->max_total_pixels) {
			zend_throw_exception_ex(
				php_vips_limit_exceeded_exception_ce, 0,
				"Image total pixel count (all frames) exceeds the limit of " ZEND_LONG_FMT,
				l->max_total_pixels);
			return FAILURE;
		}
	}
	return SUCCESS;
}

static uint32_t php_vips_le16(const unsigned char *p)
{
	return (uint32_t)p[0] | (uint32_t)p[1] << 8;
}

static uint32_t php_vips_le24(const unsigned char *p)
{
	return (uint32_t)p[0] | (uint32_t)p[1] << 8 | (uint32_t)p[2] << 16;
}

static uint32_t php_vips_le32(const unsigned char *p)
{
	return php_vips_le24(p) | (uint32_t)p[3] << 24;
}

/*
 * libnsgif, libvips' GIF loader, ignores a logical screen of 0 or over 2048 on either side, or of one of
 * these monitor sizes that broken encoders write, and sizes the image from its frames instead. The list
 * and the 2048 bound are libnsgif's (vendored in libvips as libvips/foreign/libnsgif/gif.c, libnsgif.c in
 * older releases such as 8.12: "Some broken GIFs report the size as the screen size they were created
 * in"); test 103c checks them
 * against the libvips it runs on. Only a screen libnsgif keeps is a lower bound of the size libvips
 * reports, so only that one may be refused early.
 */
static bool php_vips_gif_screen_used(uint32_t w, uint32_t h)
{
	static const uint32_t ignored[][2] = {{640, 480},  {640, 512},	 {800, 600},
										  {1024, 768}, {1280, 1024}, {1600, 1200}};
	size_t i;

	if (w == 0 || h == 0 || w > 2048 || h > 2048) {
		return false;
	}
	for (i = 0; i < sizeof(ignored) / sizeof(ignored[0]); i++) {
		if (w == ignored[i][0] && h == ignored[i][1]) {
			return false;
		}
	}
	return true;
}

/*
 * The canvas a WebP declares in its first chunk, at byte 12 after "RIFF" size "WEBP". libvips' WebP
 * loader allocates a canvas-sized RGBA frame (4 bytes a pixel) while it reads the header of every WebP,
 * animated or not. false when the header is too short or not one of these:
 * - "VP8X" (extended format), chunk size >= 10 (libwebp's demuxer accepts more): 4 bytes of flags and
 *   reserved, then canvas width - 1 and height - 1, 24-bit little-endian, ending at byte 30.
 * - "VP8L" (lossless): signature 0x2f at byte 20, then 32 bits little-endian holding width - 1 (14 bits)
 *   and height - 1 (14 bits), ending at byte 25.
 * - "VP8 " (lossy): a 3-byte frame tag, the start code 9d 01 2a at byte 23, then width and height,
 *   16-bit little-endian of which the low 14 bits are the size (the top 2 are a scale), ending at byte 30.
 */
static bool php_vips_webp_canvas(const unsigned char *p, size_t len, uint32_t *w, uint32_t *h)
{
	uint32_t bits;

	if (len < 16 || memcmp(p, "RIFF", 4) != 0 || memcmp(p + 8, "WEBP", 4) != 0) {
		return false;
	}
	if (memcmp(p + 12, "VP8X", 4) == 0) {
		if (len < 30 || php_vips_le32(p + 16) < 10) {
			return false;
		}
		*w = php_vips_le24(p + 24) + 1;
		*h = php_vips_le24(p + 27) + 1;
		return true;
	}
	if (memcmp(p + 12, "VP8L", 4) == 0) {
		if (len < 25 || p[20] != 0x2f) {
			return false;
		}
		bits = php_vips_le32(p + 21);
		*w = (bits & 0x3fff) + 1;
		*h = ((bits >> 14) & 0x3fff) + 1;
		return true;
	}
	if (memcmp(p + 12, "VP8 ", 4) == 0) {
		if (len < 30 || p[23] != 0x9d || p[24] != 0x01 || p[25] != 0x2a) {
			return false;
		}
		*w = php_vips_le16(p + 26) & 0x3fff;
		*h = php_vips_le16(p + 28) & 0x3fff;
		return true;
	}
	return false;
}

/* The logical screen of a GIF ("GIF87a" or "GIF89a", then width and height, 16-bit little-endian, at
 * byte 6), when libnsgif uses it. */
static bool php_vips_gif_canvas(const unsigned char *p, size_t len, uint32_t *w, uint32_t *h)
{
	if (len < 10 || (memcmp(p, "GIF87a", 6) != 0 && memcmp(p, "GIF89a", 6) != 0)) {
		return false;
	}
	*w = php_vips_le16(p + 6);
	*h = php_vips_le16(p + 8);
	return php_vips_gif_screen_used(*w, *h);
}

/* A format the allowlist refuses or this libvips cannot load keeps its UnsupportedFormatException. */
static bool php_vips_precheck_applies(php_vips_format f)
{
	return php_vips_format_allowed_load(f) && php_vips_format_available_load(f);
}

zend_result php_vips_precheck_canvas(const char *bytes, size_t len, const php_vips_limits *limits)
{
	const unsigned char *p = (const unsigned char *)bytes;
	uint32_t w, h;

	if (p == NULL) {
		return SUCCESS;
	}
	if (php_vips_webp_canvas(p, len, &w, &h)) {
		if (!php_vips_precheck_applies(PHP_VIPS_WEBP)) {
			return SUCCESS;
		}
	} else if (php_vips_gif_canvas(p, len, &w, &h)) {
		if (!php_vips_precheck_applies(PHP_VIPS_GIF)) {
			return SUCCESS;
		}
	} else {
		return SUCCESS;
	}
	/* Both sides are at most 2^24, so they fit a zend_long; the check multiplies with overflow care. */
	return php_vips_limits_check(limits, (zend_long)w, (zend_long)h, 1);
}

zend_result php_vips_fail_on_parse(const char *s, php_vips_fail_on *out)
{
	if (s == NULL) {
		return FAILURE;
	}
	if (strcmp(s, "none") == 0) {
		*out = PHP_VIPS_FAIL_NONE;
	} else if (strcmp(s, "truncated") == 0) {
		*out = PHP_VIPS_FAIL_TRUNCATED;
	} else if (strcmp(s, "error") == 0) {
		*out = PHP_VIPS_FAIL_ERROR;
	} else if (strcmp(s, "warning") == 0) {
		*out = PHP_VIPS_FAIL_WARNING;
	} else {
		return FAILURE;
	}
	return SUCCESS;
}
