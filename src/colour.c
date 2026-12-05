#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"
#include "zend_exceptions.h"

#include "php_libvips.h"
#include "compat.h"

static zend_result php_vips_parse_colour_string(const zend_string *str, double rgba[4], bool *has_alpha,
												uint32_t arg_num)
{
	const char *s = ZSTR_VAL(str);
	size_t len = ZSTR_LEN(str);

	rgba[3] = 255;
	*has_alpha = false;
	if (zend_string_equals_literal(str, "white")) {
		rgba[0] = rgba[1] = rgba[2] = 255;
		return SUCCESS;
	}
	if (zend_string_equals_literal(str, "black")) {
		rgba[0] = rgba[1] = rgba[2] = 0;
		return SUCCESS;
	}
	if (zend_string_equals_literal(str, "transparent")) {
		rgba[0] = rgba[1] = rgba[2] = rgba[3] = 0;
		*has_alpha = true;
		return SUCCESS;
	}

	if ((len == 4 || len == 7 || len == 9) && s[0] == '#') {
		size_t per = len == 4 ? 1 : 2;
		size_t n = (len - 1) / per;

		for (size_t i = 0; i < n; i++) {
			int hi = g_ascii_xdigit_value(s[1 + i * per]);
			int lo = per == 1 ? hi : g_ascii_xdigit_value(s[2 + i * per]);

			if (hi < 0 || lo < 0) {
				goto invalid;
			}
			rgba[i] = (double)(hi * 16 + lo);
		}
		*has_alpha = n == 4;
		return SUCCESS;
	}

invalid:
	zend_argument_value_error(
		arg_num, "must be white, black, transparent, #rgb, #rrggbb, #rrggbbaa, or a list of 3 or 4 integers "
				 "between 0 and 255");
	return FAILURE;
}

static zend_result php_vips_parse_colour_array(HashTable *ht, double rgba[4], bool *has_alpha,
											   uint32_t arg_num)
{
	uint32_t count = zend_hash_num_elements(ht);
	zend_long i = 0;
	zval *entry;

	if (count != 3 && count != 4) {
		zend_argument_value_error(arg_num, "must have 3 or 4 elements, %u given", count);
		return FAILURE;
	}
	if (!zend_array_is_list(ht)) {
		zend_argument_value_error(arg_num, "must be a list");
		return FAILURE;
	}
	rgba[3] = 255;
	ZEND_HASH_FOREACH_VAL(ht, entry)
	{
		ZVAL_DEREF(entry);
		if (Z_TYPE_P(entry) != IS_LONG) {
			zend_argument_type_error(arg_num, "must contain only integers, %s given at index " ZEND_LONG_FMT,
									 zend_zval_type_name(entry), i);
			return FAILURE;
		}
		if (Z_LVAL_P(entry) < 0 || Z_LVAL_P(entry) > 255) {
			zend_argument_value_error(arg_num,
									  "must contain integers between 0 and 255, " ZEND_LONG_FMT
									  " given at index " ZEND_LONG_FMT,
									  Z_LVAL_P(entry), i);
			return FAILURE;
		}
		rgba[i++] = (double)Z_LVAL_P(entry);
	}
	ZEND_HASH_FOREACH_END();
	*has_alpha = count == 4;
	return SUCCESS;
}

zend_result php_vips_parse_colour(zval *value, double rgba[4], bool *has_alpha, uint32_t arg_num)
{
	ZVAL_DEREF(value);
	switch (Z_TYPE_P(value)) {
	case IS_STRING:
		return php_vips_parse_colour_string(Z_STR_P(value), rgba, has_alpha, arg_num);
	case IS_ARRAY:
		return php_vips_parse_colour_array(Z_ARRVAL_P(value), rgba, has_alpha, arg_num);
	default:
		zend_argument_type_error(arg_num, "must be of type array|string, %s given",
								 zend_zval_type_name(value));
		return FAILURE;
	}
}
