#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"
#include "php_ini.h"
#include <ctype.h>

#include "php_libvips.h"

/*
 * Tighten-only settings. STARTUP, ACTIVATE (admin config such as FPM php_admin_value) and
 * DEACTIVATE (restore) set the master value. RUNTIME (ini_set) and HTACCESS (.user.ini,
 * .htaccess: tenant-controlled) may only tighten it.
 */
static bool php_vips_ini_is_master_stage(int stage)
{
	return stage != ZEND_INI_STAGE_RUNTIME && stage != ZEND_INI_STAGE_HTACCESS;
}

/* An invalid value at startup falls back to the default; say so instead of doing it silently. */
static void php_vips_ini_warn_invalid(const zend_ini_entry *entry, const zend_string *value, int stage)
{
	if (stage == ZEND_INI_STAGE_STARTUP) {
		php_error_docref(NULL, E_WARNING, "%s: invalid value \"%s\" ignored, using the default",
						 ZSTR_VAL(entry->name), ZSTR_VAL(value));
	}
}

/*
 * A non-negative decimal integer with an optional K, M or G suffix (PHP's quantity syntax), inside
 * optional whitespace. Parsed here, not with zend_ini_parse_quantity(), whose handling of junk
 * differs between PHP versions: text that is not a number must never become 0 (unlimited).
 */
static bool php_vips_ini_parse_quantity(const zend_string *str, zend_long *out)
{
	const char *p = ZSTR_VAL(str);
	const char *end = p + ZSTR_LEN(str);
	zend_ulong value = 0;
	zend_ulong factor = 1;
	bool digits = false;

	while (p < end && isspace((unsigned char)*p)) {
		p++;
	}
	while (p < end && *p >= '0' && *p <= '9') {
		zend_ulong digit = (zend_ulong)(*p - '0');

		if (value > ((zend_ulong)ZEND_LONG_MAX - digit) / 10) {
			return false;
		}
		value = value * 10 + digit;
		digits = true;
		p++;
	}
	if (!digits) {
		return false;
	}
	if (p < end) {
		switch (*p) {
		case 'g':
		case 'G':
			factor = 1024UL * 1024UL * 1024UL;
			break;
		case 'm':
		case 'M':
			factor = 1024UL * 1024UL;
			break;
		case 'k':
		case 'K':
			factor = 1024UL;
			break;
		default:
			return false;
		}
		p++;
	}
	while (p < end && isspace((unsigned char)*p)) {
		p++;
	}
	if (p != end || value > (zend_ulong)ZEND_LONG_MAX / factor) {
		return false;
	}
	*out = (zend_long)(value * factor);
	return true;
}

static ZEND_INI_MH(OnUpdateNonNegativeLong)
{
	zend_long value;

	if (!php_vips_ini_parse_quantity(new_value, &value)) {
		php_vips_ini_warn_invalid(entry, new_value, stage);
		return FAILURE;
	}
	*(zend_long *)ZEND_INI_GET_ADDR() = value;
	return SUCCESS;
}

/*
 * A non-negative decimal number of seconds: digits with an optional fraction ("30", "0.5", ".5",
 * "5."), inside optional whitespace. No sign, exponent, hex float, "nan" or "inf", whatever the C
 * library's or zend_strtod()'s idea of a number is: NaN compares false with everything, so it would
 * pass the tighten-only check, and an exponent can reach infinity (1e999) or round a tiny time to 0
 * (1e-400), which is no limit. Digits that still overflow to infinity, or round to 0 although one is
 * not 0, are rejected too.
 */
static bool php_vips_ini_parse_seconds(const zend_string *str, double *out)
{
	const char *p = ZSTR_VAL(str);
	const char *end = p + ZSTR_LEN(str);
	const char *start;
	const char *stop = NULL;
	bool digits = false;
	bool nonzero = false;
	double value;

	while (p < end && isspace((unsigned char)*p)) {
		p++;
	}
	start = p;
	while (p < end && *p >= '0' && *p <= '9') {
		digits = true;
		nonzero = nonzero || *p != '0';
		p++;
	}
	if (p < end && *p == '.') {
		p++;
		while (p < end && *p >= '0' && *p <= '9') {
			digits = true;
			nonzero = nonzero || *p != '0';
			p++;
		}
	}
	if (!digits) {
		return false;
	}
	/* What zend_strtod() reads must be exactly the text checked above. */
	value = zend_strtod(start, &stop);
	if (stop != p) {
		return false;
	}
	while (p < end && isspace((unsigned char)*p)) {
		p++;
	}
	if (p != end || !zend_finite(value) || value < 0 || (value == 0 && nonzero)) {
		return false;
	}
	*out = value;
	return true;
}

static ZEND_INI_MH(OnUpdateMaxEvalTime)
{
	double value;

	if (!php_vips_ini_parse_seconds(new_value, &value)) {
		php_vips_ini_warn_invalid(entry, new_value, stage);
		return FAILURE;
	}
	if (php_vips_ini_is_master_stage(stage)) {
		VIPS_G(max_eval_time_master) = value;
	} else {
		double master = VIPS_G(max_eval_time_master);
		if (master > 0 && (value == 0 || value > master)) {
			return FAILURE;
		}
	}
	VIPS_G(max_eval_time) = value;
	return SUCCESS;
}

static ZEND_INI_MH(OnUpdateFailOn)
{
	php_vips_fail_on level;

	if (memchr(ZSTR_VAL(new_value), '\0', ZSTR_LEN(new_value)) != NULL ||
		php_vips_fail_on_parse(ZSTR_VAL(new_value), &level) != SUCCESS) {
		php_vips_ini_warn_invalid(entry, new_value, stage);
		return FAILURE;
	}
	if (php_vips_ini_is_master_stage(stage)) {
		VIPS_G(fail_on_master) = (int)level;
	} else if ((int)level < VIPS_G(fail_on_master)) {
		return FAILURE;
	}
	VIPS_G(fail_on) = ZSTR_VAL(new_value);
	return SUCCESS;
}

static ZEND_INI_MH(OnUpdateFormatMask)
{
	*(uint32_t *)ZEND_INI_GET_ADDR() =
		php_vips_parse_format_list(ZSTR_VAL(entry->name), new_value != NULL ? ZSTR_VAL(new_value) : NULL);
	return SUCCESS;
}

PHP_INI_BEGIN()
STD_PHP_INI_ENTRY("libvips.loaders", "jpeg,png,gif,webp", PHP_INI_SYSTEM, OnUpdateFormatMask,
				  allowed_load_mask, zend_vips_globals, vips_globals)
STD_PHP_INI_ENTRY("libvips.savers", "jpeg,png,gif,webp,avif,jxl", PHP_INI_SYSTEM, OnUpdateFormatMask,
				  allowed_save_mask, zend_vips_globals, vips_globals)
STD_PHP_INI_ENTRY("libvips.allow_untrusted_loaders", "", PHP_INI_SYSTEM, OnUpdateFormatMask,
				  untrusted_allowed_mask, zend_vips_globals, vips_globals)
STD_PHP_INI_ENTRY("libvips.max_width", "16384", PHP_INI_SYSTEM, OnUpdateNonNegativeLong, max_width,
				  zend_vips_globals, vips_globals)
STD_PHP_INI_ENTRY("libvips.max_height", "16384", PHP_INI_SYSTEM, OnUpdateNonNegativeLong, max_height,
				  zend_vips_globals, vips_globals)
STD_PHP_INI_ENTRY("libvips.max_pixels", "50000000", PHP_INI_SYSTEM, OnUpdateNonNegativeLong, max_pixels,
				  zend_vips_globals, vips_globals)
STD_PHP_INI_ENTRY("libvips.max_frames", "1000", PHP_INI_SYSTEM, OnUpdateNonNegativeLong, max_frames,
				  zend_vips_globals, vips_globals)
STD_PHP_INI_ENTRY("libvips.max_total_pixels", "50000000", PHP_INI_SYSTEM, OnUpdateNonNegativeLong,
				  max_total_pixels, zend_vips_globals, vips_globals)
STD_PHP_INI_ENTRY("libvips.max_input_bytes", "0", PHP_INI_SYSTEM, OnUpdateNonNegativeLong, max_input_bytes,
				  zend_vips_globals, vips_globals)
STD_PHP_INI_ENTRY("libvips.concurrency", "0", PHP_INI_SYSTEM, OnUpdateNonNegativeLong, concurrency,
				  zend_vips_globals, vips_globals)
STD_PHP_INI_ENTRY("libvips.cache_max_ops", "0", PHP_INI_SYSTEM, OnUpdateNonNegativeLong, cache_max_ops,
				  zend_vips_globals, vips_globals)
STD_PHP_INI_ENTRY("libvips.cache_max_mem", "0", PHP_INI_SYSTEM, OnUpdateNonNegativeLong, cache_max_mem,
				  zend_vips_globals, vips_globals)
STD_PHP_INI_ENTRY("libvips.cache_max_files", "0", PHP_INI_SYSTEM, OnUpdateNonNegativeLong, cache_max_files,
				  zend_vips_globals, vips_globals)
STD_PHP_INI_ENTRY("libvips.max_eval_time", "60", PHP_INI_ALL, OnUpdateMaxEvalTime, max_eval_time,
				  zend_vips_globals, vips_globals)
STD_PHP_INI_ENTRY("libvips.fail_on", "none", PHP_INI_ALL, OnUpdateFailOn, fail_on, zend_vips_globals,
				  vips_globals)
PHP_INI_END()

void php_vips_register_ini(int module_number, int type)
{
	REGISTER_INI_ENTRIES();
}
