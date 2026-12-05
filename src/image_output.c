#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"
#include "zend_exceptions.h"

#include "php_libvips.h"

#ifdef PHP_VIPS_TEST_SAVE_COPY_FAILURE
static int php_vips_test_free_blob(void *data, void *unused)
{
	(void)unused;
	vips_tracked_free(data);
	return 0;
}
#endif

zend_string *php_vips_save_to_string(VipsImage *in, php_vips_format f, const php_vips_save_options *o)
{
	VipsTarget *target = vips_target_new_to_memory();
	VipsBlob *blob = NULL;
	const void *data;
	size_t len = 0;
	zend_string *out;
	zend_result status;

	if (target == NULL) {
		php_vips_throw_vips_error(php_vips_encode_exception_ce, "Unable to create output buffer");
		return NULL;
	}
	zend_try
	{
		status = php_vips_save(in, target, f, o);
	}
	zend_catch
	{
		g_object_unref(target);
		zend_bailout();
	}
	zend_end_try();
	if (status != SUCCESS) {
		g_object_unref(target);
		return NULL;
	}

	/* The saver finished the target, which then holds the whole output as one blob. */
	g_object_get(target, "blob", &blob, NULL);
	g_object_unref(target);
	if (blob == NULL) {
		zend_throw_exception_ex(php_vips_encode_exception_ce, 0, "Unable to save image as %s: no output",
								php_vips_format_name(f));
		return NULL;
	}
#ifdef PHP_VIPS_TEST_SAVE_COPY_FAILURE
	/* Only test 119 requests a bailout. Its tracked sentinel makes cleanup observable. */
	const bool fail_copy = g_strcmp0(getenv("PHP_VIPS_TEST_SAVE_COPY_BAILOUT"), "1") == 0;
	if (fail_copy) {
		vips_area_unref(VIPS_AREA(blob));
		blob = vips_blob_new(php_vips_test_free_blob, vips_tracked_malloc(1), 1);
	}
#endif
	data = vips_blob_get(blob, &len);
	zend_try
	{
#ifdef PHP_VIPS_TEST_SAVE_COPY_FAILURE
		if (fail_copy) {
			zend_bailout();
		}
#endif
		out = data != NULL && len > 0 ? zend_string_init(data, len, 0) : ZSTR_EMPTY_ALLOC();
	}
	zend_catch
	{
		vips_area_unref(VIPS_AREA(blob));
		zend_bailout();
	}
	zend_end_try();
	vips_area_unref(VIPS_AREA(blob));
	return out;
}

ZEND_METHOD(Vips_Image, writeToFile)
{
	zend_string *path;
	zend_object *format_obj = NULL;
	HashTable *options = NULL;
	php_vips_image *intern;
	php_vips_format format;
	php_vips_save_options save_options;

	ZEND_PARSE_PARAMETERS_START(1, 3)
	Z_PARAM_PATH_STR(path)
	Z_PARAM_OPTIONAL
	Z_PARAM_OBJ_OF_CLASS_OR_NULL(format_obj, php_vips_format_ce)
	Z_PARAM_ARRAY_HT(options)
	ZEND_PARSE_PARAMETERS_END();

	if (!php_vips_ensure_init()) {
		RETURN_THROWS();
	}
	intern = php_vips_image_this(ZEND_THIS);
	if (intern == NULL) {
		RETURN_THROWS();
	}
	if (format_obj != NULL) {
		if (!php_vips_format_from_enum(format_obj, &format)) {
			zend_argument_value_error(2, "must be a valid Vips\\Format case");
			RETURN_THROWS();
		}
	} else if (intern->has_format) {
		/* The format the image was loaded from; the path's extension plays no part. */
		format = intern->format;
	} else {
		zend_argument_value_error(2, "cannot be null for an image that was not loaded from a file or string");
		RETURN_THROWS();
	}
	if (php_vips_save_options_parse(format, options, &save_options) != SUCCESS) {
		RETURN_THROWS();
	}
	if (php_vips_write_path(intern->image, ZSTR_VAL(path), ZSTR_LEN(path), format, &save_options) !=
		SUCCESS) {
		RETURN_THROWS();
	}
}

ZEND_METHOD(Vips_Image, writeToString)
{
	zend_object *format_obj;
	HashTable *options = NULL;
	php_vips_image *intern;
	php_vips_format format;
	php_vips_save_options save_options;
	zend_string *out;

	ZEND_PARSE_PARAMETERS_START(1, 2)
	Z_PARAM_OBJ_OF_CLASS(format_obj, php_vips_format_ce)
	Z_PARAM_OPTIONAL
	Z_PARAM_ARRAY_HT(options)
	ZEND_PARSE_PARAMETERS_END();

	if (!php_vips_ensure_init()) {
		RETURN_THROWS();
	}
	intern = php_vips_image_this(ZEND_THIS);
	if (intern == NULL) {
		RETURN_THROWS();
	}
	if (!php_vips_format_from_enum(format_obj, &format)) {
		zend_argument_value_error(1, "must be a valid Vips\\Format case");
		RETURN_THROWS();
	}
	if (php_vips_save_options_parse(format, options, &save_options) != SUCCESS) {
		RETURN_THROWS();
	}
	out = php_vips_save_to_string(intern->image, format, &save_options);
	if (out == NULL) {
		RETURN_THROWS();
	}
	RETURN_STR(out);
}
