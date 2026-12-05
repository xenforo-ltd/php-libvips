#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"
#include "zend_exceptions.h"

#include "php_libvips.h"
#include "compat.h"

/* Load and save options are argument #2 of every method that takes them. */
#define PHP_VIPS_OPTIONS_ARG 2

static zend_result parse_limit(const zval *value, const char *name, const char *ini_name, zend_long *limit)
{
	zend_long v;

	if (Z_TYPE_P(value) != IS_LONG) {
		zend_argument_type_error(PHP_VIPS_OPTIONS_ARG, "option \"%s\" must be of type int, %s given", name,
								 zend_zval_type_name(value));
		return FAILURE;
	}
	v = Z_LVAL_P(value);
	if (v < 1) {
		zend_argument_value_error(PHP_VIPS_OPTIONS_ARG, "option \"%s\" must be greater than 0", name);
		return FAILURE;
	}
	/* *limit holds the INI value; 0 there means unlimited. */
	if (*limit > 0 && v > *limit) {
		zend_argument_value_error(PHP_VIPS_OPTIONS_ARG,
								  "option \"%s\" must not exceed %s (" ZEND_LONG_FMT ")", name, ini_name,
								  *limit);
		return FAILURE;
	}
	*limit = v;
	return SUCCESS;
}

static zend_result parse_fail_on(const zval *value, php_vips_fail_on *fail_on)
{
	php_vips_fail_on level;

	if (Z_TYPE_P(value) != IS_STRING) {
		zend_argument_type_error(PHP_VIPS_OPTIONS_ARG, "option \"failOn\" must be of type string, %s given",
								 zend_zval_type_name(value));
		return FAILURE;
	}
	if (strlen(Z_STRVAL_P(value)) != Z_STRLEN_P(value) ||
		php_vips_fail_on_parse(Z_STRVAL_P(value), &level) != SUCCESS) {
		zend_argument_value_error(
			PHP_VIPS_OPTIONS_ARG,
			"option \"failOn\" must be one of \"none\", \"truncated\", \"error\", \"warning\"");
		return FAILURE;
	}
	/* *fail_on holds the INI level, which a call may only make stricter. */
	if (level < *fail_on) {
		zend_argument_value_error(PHP_VIPS_OPTIONS_ARG,
								  "option \"failOn\" must not be less strict than libvips.fail_on (\"%s\")",
								  VIPS_G(fail_on));
		return FAILURE;
	}
	*fail_on = level;
	return SUCCESS;
}

zend_result php_vips_load_options_parse(HashTable *options, php_vips_limits *limits,
										php_vips_fail_on *fail_on, bool *all_frames)
{
	zend_string *key;
	zval *value;

	php_vips_limits_from_ini(limits);
	/* OnUpdateFailOn only accepts valid values, so this cannot fail; stay strict if it ever does. */
	if (php_vips_fail_on_parse(VIPS_G(fail_on), fail_on) != SUCCESS) {
		*fail_on = PHP_VIPS_FAIL_WARNING;
	}
	*all_frames = true;

	if (options == NULL) {
		return SUCCESS;
	}

	/* The analyzer follows the macro's packed-array branch and misreads the Bucket/zval layout. */
	ZEND_HASH_FOREACH_STR_KEY_VAL(options, key, value) // NOLINT(clang-analyzer-security.ArrayBound)
	{
		zend_result r;

		if (key == NULL) {
			zend_argument_value_error(PHP_VIPS_OPTIONS_ARG, "must only have string keys");
			return FAILURE;
		}
		ZVAL_DEREF(value);

		if (zend_string_equals_literal(key, "maxWidth")) {
			r = parse_limit(value, "maxWidth", "libvips.max_width", &limits->max_width);
		} else if (zend_string_equals_literal(key, "maxHeight")) {
			r = parse_limit(value, "maxHeight", "libvips.max_height", &limits->max_height);
		} else if (zend_string_equals_literal(key, "maxPixels")) {
			r = parse_limit(value, "maxPixels", "libvips.max_pixels", &limits->max_pixels);
		} else if (zend_string_equals_literal(key, "maxFrames")) {
			r = parse_limit(value, "maxFrames", "libvips.max_frames", &limits->max_frames);
		} else if (zend_string_equals_literal(key, "maxTotalPixels")) {
			r = parse_limit(value, "maxTotalPixels", "libvips.max_total_pixels", &limits->max_total_pixels);
		} else if (zend_string_equals_literal(key, "failOn")) {
			r = parse_fail_on(value, fail_on);
		} else if (zend_string_equals_literal(key, "allFrames")) {
			if (Z_TYPE_P(value) != IS_TRUE && Z_TYPE_P(value) != IS_FALSE) {
				zend_argument_type_error(PHP_VIPS_OPTIONS_ARG,
										 "option \"allFrames\" must be of type bool, %s given",
										 zend_zval_type_name(value));
				return FAILURE;
			}
			*all_frames = Z_TYPE_P(value) == IS_TRUE;
			r = SUCCESS;
		} else {
			zend_argument_value_error(PHP_VIPS_OPTIONS_ARG, "contains unknown option \"%s\"", ZSTR_VAL(key));
			return FAILURE;
		}
		if (r != SUCCESS) {
			return FAILURE;
		}
	}
	ZEND_HASH_FOREACH_END();

	return SUCCESS;
}

/* ---- save options ----------------------------------------------------------------------- */

/* Save options are the last parameter of every method that takes them ($options), whose position
 * differs between writeToString() and writeToFile(). */
static uint32_t php_vips_save_options_arg(void)
{
	zend_execute_data *ex = EG(current_execute_data);

	if (ex != NULL && ex->func != NULL && ex->func->common.num_args > 0) {
		return ex->func->common.num_args;
	}
	return PHP_VIPS_OPTIONS_ARG;
}

static zend_result save_int(const zval *value, const char *name, zend_long min, zend_long max, int *out,
							uint32_t arg)
{
	if (Z_TYPE_P(value) != IS_LONG) {
		zend_argument_type_error(arg, "option \"%s\" must be of type int, %s given", name,
								 zend_zval_type_name(value));
		return FAILURE;
	}
	if (Z_LVAL_P(value) < min || Z_LVAL_P(value) > max) {
		zend_argument_value_error(arg, "option \"%s\" must be between " ZEND_LONG_FMT " and " ZEND_LONG_FMT,
								  name, min, max);
		return FAILURE;
	}
	*out = (int)Z_LVAL_P(value);
	return SUCCESS;
}

/* Accepts int or float, like a float parameter in non-strict mode, but never a string. */
static zend_result save_float(const zval *value, const char *name, double min, double max, double *out,
							  uint32_t arg)
{
	double v;

	if (Z_TYPE_P(value) == IS_LONG) {
		v = (double)Z_LVAL_P(value);
	} else if (Z_TYPE_P(value) == IS_DOUBLE) {
		v = Z_DVAL_P(value);
	} else {
		zend_argument_type_error(arg, "option \"%s\" must be of type float, %s given", name,
								 zend_zval_type_name(value));
		return FAILURE;
	}
	/* Written so that NAN fails too. */
	if (!(v >= min && v <= max)) {
		zend_argument_value_error(arg, "option \"%s\" must be between %g and %g", name, min, max);
		return FAILURE;
	}
	*out = v;
	return SUCCESS;
}

static zend_result save_bool(const zval *value, const char *name, bool *out, uint32_t arg)
{
	if (Z_TYPE_P(value) != IS_TRUE && Z_TYPE_P(value) != IS_FALSE) {
		zend_argument_type_error(arg, "option \"%s\" must be of type bool, %s given", name,
								 zend_zval_type_name(value));
		return FAILURE;
	}
	*out = Z_TYPE_P(value) == IS_TRUE;
	return SUCCESS;
}

#define PHP_VIPS_FMT(f) (1u << (f))

/* Formats that take each format-specific key. */
#define PHP_VIPS_HAS_QUALITY                                                                                 \
	(PHP_VIPS_FMT(PHP_VIPS_JPEG) | PHP_VIPS_FMT(PHP_VIPS_WEBP) | PHP_VIPS_FMT(PHP_VIPS_AVIF) |               \
	 PHP_VIPS_FMT(PHP_VIPS_JXL))
#define PHP_VIPS_HAS_LOSSLESS                                                                                \
	(PHP_VIPS_FMT(PHP_VIPS_WEBP) | PHP_VIPS_FMT(PHP_VIPS_AVIF) | PHP_VIPS_FMT(PHP_VIPS_JXL))
#define PHP_VIPS_HAS_EFFORT                                                                                  \
	(PHP_VIPS_FMT(PHP_VIPS_GIF) | PHP_VIPS_FMT(PHP_VIPS_WEBP) | PHP_VIPS_FMT(PHP_VIPS_AVIF) |                \
	 PHP_VIPS_FMT(PHP_VIPS_JXL))

static zend_result save_effort(const zval *value, php_vips_format f, int *out, uint32_t arg)
{
	switch (f) {
	case PHP_VIPS_GIF:
		return save_int(value, "effort", 1, 10, out, arg);
	case PHP_VIPS_WEBP:
		return save_int(value, "effort", 0, 6, out, arg);
	case PHP_VIPS_AVIF:
		return save_int(value, "effort", 0, 9, out, arg);
	case PHP_VIPS_JXL:
	default:
		return save_int(value, "effort", 1, 9, out, arg);
	}
}

zend_result php_vips_save_options_parse(php_vips_format f, HashTable *opts, php_vips_save_options *out)
{
	uint32_t arg = php_vips_save_options_arg();
	unsigned fmt = PHP_VIPS_FMT(f);
	zend_string *key;
	zval *value;

	*out = (php_vips_save_options){
		.compression = 9,
		.keep_icc = true,
		.strip_metadata = true,
	};

	if (opts == NULL) {
		return SUCCESS;
	}

	/* The analyzer follows the macro's packed-array branch and misreads the Bucket/zval layout. */
	ZEND_HASH_FOREACH_STR_KEY_VAL(opts, key, value) // NOLINT(clang-analyzer-security.ArrayBound)
	{
		zend_result r;

		if (key == NULL) {
			zend_argument_value_error(arg, "must only have string keys");
			return FAILURE;
		}
		ZVAL_DEREF(value);

		if (zend_string_equals_literal(key, "keepIcc")) {
			r = save_bool(value, "keepIcc", &out->keep_icc, arg);
		} else if (zend_string_equals_literal(key, "stripMetadata")) {
			r = save_bool(value, "stripMetadata", &out->strip_metadata, arg);
		} else if (zend_string_equals_literal(key, "quality") && (fmt & PHP_VIPS_HAS_QUALITY)) {
			r = save_int(value, "quality", 1, 100, &out->quality, arg);
			out->has_quality = true;
		} else if (zend_string_equals_literal(key, "progressive") && f == PHP_VIPS_JPEG) {
			r = save_bool(value, "progressive", &out->progressive, arg);
		} else if (zend_string_equals_literal(key, "optimizeCoding") && f == PHP_VIPS_JPEG) {
			r = save_bool(value, "optimizeCoding", &out->optimize_coding, arg);
		} else if (zend_string_equals_literal(key, "compression") && f == PHP_VIPS_PNG) {
			r = save_int(value, "compression", 0, 9, &out->compression, arg);
		} else if (zend_string_equals_literal(key, "palette") && f == PHP_VIPS_PNG) {
			r = save_bool(value, "palette", &out->palette, arg);
		} else if (zend_string_equals_literal(key, "effort") && (fmt & PHP_VIPS_HAS_EFFORT)) {
			r = save_effort(value, f, &out->effort, arg);
			out->has_effort = true;
		} else if (zend_string_equals_literal(key, "dither") && f == PHP_VIPS_GIF) {
			r = save_float(value, "dither", 0, 1, &out->dither, arg);
			out->has_dither = true;
		} else if (zend_string_equals_literal(key, "bitdepth") && f == PHP_VIPS_GIF) {
			r = save_int(value, "bitdepth", 1, 8, &out->bitdepth, arg);
			out->has_bitdepth = true;
		} else if (zend_string_equals_literal(key, "lossless") && (fmt & PHP_VIPS_HAS_LOSSLESS)) {
			r = save_bool(value, "lossless", &out->lossless, arg);
		} else if (zend_string_equals_literal(key, "distance") && f == PHP_VIPS_JXL) {
			/* 15 is the top of the range every supported libvips accepts. */
			r = save_float(value, "distance", 0, 15, &out->distance, arg);
			out->has_distance = true;
		} else {
			zend_argument_value_error(arg, "contains unknown option \"%s\" for format %s", ZSTR_VAL(key),
									  php_vips_format_name(f));
			return FAILURE;
		}
		if (r != SUCCESS) {
			return FAILURE;
		}
	}
	ZEND_HASH_FOREACH_END();

	if (out->has_quality && out->has_distance) {
		zend_argument_value_error(arg, "options \"quality\" and \"distance\" cannot be used together");
		return FAILURE;
	}
	return SUCCESS;
}
