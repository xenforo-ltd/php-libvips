#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"
#include "zend_exceptions.h"

#include "php_libvips.h"
#include "compat.h"

VipsFailOn php_vips_fail_on_to_vips(php_vips_fail_on level)
{
	switch (level) {
	case PHP_VIPS_FAIL_TRUNCATED:
		return VIPS_FAIL_ON_TRUNCATED;
	case PHP_VIPS_FAIL_ERROR:
		return VIPS_FAIL_ON_ERROR;
	case PHP_VIPS_FAIL_WARNING:
		return VIPS_FAIL_ON_WARNING;
	case PHP_VIPS_FAIL_NONE:
	default:
		return VIPS_FAIL_ON_NONE;
	}
}

static void php_vips_throw_unsupported(void)
{
	/* One message whether libvips found no loader or found one we refuse: the caller learns
	 * nothing about which other formats this libvips could parse. */
	vips_error_clear();
	zend_throw_exception(php_vips_unsupported_format_exception_ce, "No allowed loader recognises this data",
						 0);
}

/*
 * Reads the header of source (pixels are decoded lazily, on first use) and checks that the loader
 * libvips used belongs to format. all_pages loads every page/frame (only for formats that can
 * animate). NULL with an exception thrown on failure.
 */
static VipsImage *php_vips_image_open(VipsSource *source, php_vips_format format, php_vips_fail_on fail_on,
									  bool all_pages)
{
	VipsImage *image;
	const char *loader = NULL;
	php_vips_format actual;

	if (vips_source_rewind(source) != 0) {
		php_vips_throw_vips_error(php_vips_decode_exception_ce, "Unable to read image header");
		return NULL;
	}
	if (all_pages) {
		/* Every frame feeds vips_arrayjoin() in per-frame operations: see compat.h. */
		image = vips_image_new_from_source(source, "", "access", VIPS_ACCESS_RANDOM, "fail_on",
										   php_vips_fail_on_to_vips(fail_on), "n", -1, "memory",
										   (gboolean)PHP_VIPS_ANIMATION_DISC_TEMP_UNSAFE, NULL);
	} else {
		image = vips_image_new_from_source(source, "", "access", VIPS_ACCESS_RANDOM, "fail_on",
										   php_vips_fail_on_to_vips(fail_on), NULL);
	}
	if (image == NULL) {
		php_vips_throw_vips_error(php_vips_decode_exception_ce, "Unable to read image header");
		return NULL;
	}

	/* vips_image_new_from_source() picks the loader again: make sure it is the one we allowed. */
	if (vips_image_get_typeof(image, VIPS_META_LOADER) == 0 ||
		vips_image_get_string(image, VIPS_META_LOADER, &loader) != 0 ||
		!php_vips_format_from_loader(loader, image, &actual) || actual != format) {
		g_object_unref(image);
		php_vips_throw_unsupported();
		return NULL;
	}
	return image;
}

/* Keeps image on success and releases it on every failed limit check. */
static zend_result php_vips_loaded_limits_check(const php_vips_limits *limits, VipsImage *image,
												zend_long height, zend_long frames)
{
	zend_result status;

	zend_try
	{
		status = php_vips_limits_check(limits, vips_image_get_width(image), height, frames);
	}
	zend_catch
	{
		g_object_unref(image);
		zend_bailout();
	}
	zend_end_try();
	if (status != SUCCESS) {
		g_object_unref(image);
	}
	return status;
}

/* Shared by fromString and fromFile. Borrows source and buffer; the new Image takes its own
 * references. limits, fail_on and all_frames are the parsed load options. */
static void php_vips_image_load(zval *return_value, VipsSource *source, zend_string *buffer,
								const php_vips_limits *limits, php_vips_fail_on fail_on, bool all_frames)
{
	const char *loader;
	php_vips_format format;
	VipsImage *image;
	zend_long frames = 1;
	php_vips_image *intern;

	/* Sniff with every loader libvips still allows, then apply our own allowlist before any
	 * header is parsed. heif needs the header to tell AVIF from HEIC: php_vips_image_open()
	 * checks that once the header is read. */
	loader = vips_foreign_find_load_source(source);
	if (loader == NULL) {
		/* libvips 8.15.1 and later skip blocked loaders. A format this request allows, but the process
		 * blocked when libvips started, is refused with its own message, not a generic one. */
		if (php_vips_format_find_blocked_load(source, &format)) {
			php_vips_format_refuse_blocked(format, false);
			RETURN_THROWS();
		}
		php_vips_throw_unsupported();
		RETURN_THROWS();
	}
	if (!php_vips_format_from_loader_name(loader, &format) || !php_vips_format_request_allows_load(format)) {
		php_vips_throw_unsupported();
		RETURN_THROWS();
	}
	/* Earlier releases also ask blocked loaders, and may name one. */
	if (!php_vips_format_unblocked_load(format)) {
		php_vips_format_refuse_blocked(format, false);
		RETURN_THROWS();
	}
	if (!php_vips_format_available_load(format)) {
		php_vips_throw_unsupported();
		RETURN_THROWS();
	}

	image = php_vips_image_open(source, format, fail_on, false);
	if (image == NULL) {
		RETURN_THROWS();
	}

	/* Only the first page is open, so height is the page height. n-pages counts them all. */
	if (all_frames && php_vips_format_can_animate(format) &&
		vips_image_get_typeof(image, VIPS_META_N_PAGES) != 0) {
		int n_pages = 1;
		if (vips_image_get_int(image, VIPS_META_N_PAGES, &n_pages) != 0) {
			vips_error_clear();
			n_pages = 1;
		}
		frames = n_pages > 1 ? n_pages : 1;
	}
	if (php_vips_loaded_limits_check(limits, image, vips_image_get_height(image), frames) != SUCCESS) {
		RETURN_THROWS();
	}

	if (frames > 1) {
		g_object_unref(image);
		image = php_vips_image_open(source, format, fail_on, true);
		if (image == NULL) {
			RETURN_THROWS();
		}
		/* Check what was actually opened, not what the first header claimed. */
		if (php_vips_loaded_limits_check(limits, image, php_vips_page_height(image),
										 php_vips_frame_count(image)) != SUCCESS) {
			RETURN_THROWS();
		}
	}

	intern = php_vips_image_result(return_value, image);
	intern->source = g_object_ref(source);
	intern->buffer = buffer != NULL ? zend_string_copy(buffer) : NULL;
	intern->format = format;
	intern->has_format = true;
	intern->pristine = true;
	intern->depth = PHP_VIPS_DEPTH_LOAD;
	intern->fail_on = fail_on;
	intern->all_frames = all_frames;
}

/* Borrows buffer; a successful image owns references to both source and buffer. */
static void php_vips_image_load_buffer(zval *return_value, zend_string *buffer, HashTable *options)
{
	php_vips_limits limits;
	php_vips_fail_on fail_on;
	bool all_frames;
	VipsSource *source;

	if (php_vips_load_options_parse(options, &limits, &fail_on, &all_frames) != SUCCESS) {
		return;
	}
	/* A canvas the header declares too large is refused before libvips reads it: its WebP loader
	 * allocates the whole canvas of every WebP while still reading the header. */
	if (php_vips_precheck_canvas(ZSTR_VAL(buffer), ZSTR_LEN(buffer), &limits) != SUCCESS) {
		return;
	}
	/* HEIF input reaches libheif only if every item is AV1: libvips reports AV1 from the ftyp brand,
	 * which says nothing of what libheif will decode. */
	if (php_vips_precheck_heif(ZSTR_VAL(buffer), ZSTR_LEN(buffer)) != SUCCESS) {
		return;
	}

	source = vips_source_new_from_memory(ZSTR_VAL(buffer), ZSTR_LEN(buffer));
	if (source == NULL) {
		php_vips_throw_vips_error(php_vips_exception_ce, "Unable to read input");
		return;
	}
	zend_try
	{
		php_vips_image_load(return_value, source, buffer, &limits, fail_on, all_frames);
	}
	zend_catch
	{
		g_object_unref(source);
		zend_bailout();
	}
	zend_end_try();
	g_object_unref(source);
}

/* Consumes the buffer read from the file, including if a check or load bails out. */
static void php_vips_image_load_file_buffer(zval *return_value, zend_string *buffer, HashTable *options)
{
	/* Reading and closing a PHP stream can run wrapper and filter callbacks. Check again
	 * before even creating the memory source, which borrows the PHP string's bytes. */
	zend_try
	{
		if (php_vips_before_libvips_runs()) {
			php_vips_image_load_buffer(return_value, buffer, options);
		}
	}
	zend_catch
	{
		zend_string_release(buffer);
		zend_bailout();
	}
	zend_end_try();
	zend_string_release(buffer);
}

ZEND_METHOD(Vips_Image, fromFile)
{
	char *path;
	size_t path_len;
	HashTable *options = NULL;
	zend_string *buffer;

	ZEND_PARSE_PARAMETERS_START(1, 2)
	Z_PARAM_PATH(path, path_len)
	Z_PARAM_OPTIONAL
	Z_PARAM_ARRAY_HT(options)
	ZEND_PARSE_PARAMETERS_END();

	if (!php_vips_ensure_init()) {
		RETURN_THROWS();
	}

	buffer = php_vips_read_path(path, path_len);
	if (buffer == NULL) {
		RETURN_THROWS();
	}
	php_vips_image_load_file_buffer(return_value, buffer, options);
}

ZEND_METHOD(Vips_Image, fromString)
{
	zend_string *data;
	HashTable *options = NULL;

	ZEND_PARSE_PARAMETERS_START(1, 2)
	Z_PARAM_STR(data)
	Z_PARAM_OPTIONAL
	Z_PARAM_ARRAY_HT(options)
	ZEND_PARSE_PARAMETERS_END();

	if (!php_vips_ensure_init()) {
		RETURN_THROWS();
	}

	if (VIPS_G(max_input_bytes) > 0 && ZSTR_LEN(data) > (size_t)VIPS_G(max_input_bytes)) {
		zend_throw_exception_ex(php_vips_limit_exceeded_exception_ce, 0,
								"Input size %zu bytes exceeds the limit of " ZEND_LONG_FMT " bytes",
								ZSTR_LEN(data), VIPS_G(max_input_bytes));
		RETURN_THROWS();
	}

	php_vips_image_load_buffer(return_value, data, options);
}
