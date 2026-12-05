#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"

#include "php_libvips.h"
#include "compat.h"

zend_class_entry *php_vips_exception_ce;
zend_class_entry *php_vips_unsupported_format_exception_ce;
zend_class_entry *php_vips_limit_exceeded_exception_ce;
zend_class_entry *php_vips_decode_exception_ce;
zend_class_entry *php_vips_encode_exception_ce;
zend_class_entry *php_vips_timeout_exception_ce;

static bool php_vips_error_text_timed_out(const char *text)
{
	static const char prefix[] = PHP_VIPS_TIMEOUT_DOMAIN ": ";

	for (const char *line = text; line != NULL && *line != '\0';) {
		const char *newline = strchr(line, '\n');

		if (strncmp(line, prefix, sizeof(prefix) - 1) == 0) {
			return true;
		}
		line = newline != NULL ? newline + 1 : NULL;
	}
	return false;
}

void php_vips_throw_error_text(zend_class_entry *ce, const char *context, const char *text)
{
	size_t len = text != NULL ? strlen(text) : 0;

	if (php_vips_error_text_timed_out(text)) {
		zend_throw_exception(php_vips_timeout_exception_ce, "Image processing exceeded libvips.max_eval_time",
							 0);
		return;
	}

	while (len > 0 && (text[len - 1] == '\n' || text[len - 1] == '\r')) {
		len--;
	}

	if (len == 0) {
		zend_throw_exception(ce, context, 0);
	} else {
		zend_throw_exception_ex(ce, 0, "%s: %.*s", context, (int)len, text);
	}
}

void php_vips_throw_owned_error_text(zend_class_entry *ce, const char *context, char *text)
{
	zend_try
	{
		php_vips_throw_error_text(ce, context, text);
	}
	zend_catch
	{
		g_free(text);
		zend_bailout();
	}
	zend_end_try();
	g_free(text);
}

void php_vips_throw_vips_error(zend_class_entry *ce, const char *context)
{
	/* vips_error_buffer() is not thread-safe to read; take a locked copy (which also clears it). */
	char *buf = vips_error_buffer_copy();

	php_vips_throw_owned_error_text(ce, context, buf);
}

/*
 * libvips error domains of the loaders (libvips 8.18). Operation nicknames ("jpegload_source")
 * are matched by prefix and are loader-only. The others are the library glue's own domains,
 * matched exactly; libvips uses most of them for both reading and writing that format.
 */
static const struct {
	const char *domain;
	php_vips_format format;
	bool shared; /* also used when saving */
} error_domains[] = {
	{"VipsJpeg", PHP_VIPS_JPEG, true},	 /* libjpeg errors, jpeg2vips.c and vips2jpeg.c */
	{"vipspng", PHP_VIPS_PNG, true},	 /* libpng errors, vipspng.c (read and write) */
	{"webp", PHP_VIPS_WEBP, true},		 /* webp2vips.c */
	{"webp2vips", PHP_VIPS_WEBP, false}, /* webp2vips.c: a frame that cannot be decoded */
	{"heif", PHP_VIPS_AVIF, true},		 /* libheif errors, heifload.c and heifsave.c */
};

bool php_vips_format_from_error_domain(const char *domain, size_t len, php_vips_format *out, bool *shared)
{
	for (size_t i = 0; i < sizeof(error_domains) / sizeof(error_domains[0]); i++) {
		if (strlen(error_domains[i].domain) == len && memcmp(error_domains[i].domain, domain, len) == 0) {
			*out = error_domains[i].format;
			*shared = error_domains[i].shared;
			return true;
		}
	}
	for (int i = 0; i < PHP_VIPS_FORMAT_COUNT; i++) {
		const char *load_op = php_vips_format_load_operation((php_vips_format)i);
		size_t prefix = strlen(load_op);
		if (len >= prefix && memcmp(domain, load_op, prefix) == 0) {
			*out = (php_vips_format)i;
			*shared = false;
			return true;
		}
	}
	return false;
}
