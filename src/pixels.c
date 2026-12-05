#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php_libvips.h"

/* A lazily generated width x height sRGB image filled with rgba (bands 3, or 4 with alpha). */
static VipsImage *php_vips_blank_image(zend_long width, zend_long height, const double rgba[4],
									   bool has_alpha)
{
	int bands = has_alpha ? 4 : 3;
	double zero[4] = {0.0, 0.0, 0.0, 0.0};
	VipsImage *black;
	VipsImage *filled;
	VipsImage *out;

	if (vips_black(&black, (int)width, (int)height, "bands", bands, NULL) != 0) {
		return NULL;
	}
	/* Black is generated on demand, so is the fill: nothing is allocated until the image is used. */
	if (vips_linear(black, &filled, zero, rgba, bands, "uchar", TRUE, NULL) != 0) {
		g_object_unref(black);
		return NULL;
	}
	g_object_unref(black);
	/* vips_linear() takes one constant per band: rgba[0..bands-1]. */
	if (vips_copy(filled, &out, "interpretation", VIPS_INTERPRETATION_sRGB, NULL) != 0) {
		g_object_unref(filled);
		return NULL;
	}
	g_object_unref(filled);
	return out;
}

ZEND_METHOD(Vips_Image, blank)
{
	zend_long width, height;
	HashTable *colour_ht = NULL;
	zend_string *colour_str = NULL;
	zval colour;
	zend_string *default_colour = NULL;
	zend_result status;
	double rgba[4];
	bool has_alpha;
	php_vips_limits limits;
	VipsImage *image;
	php_vips_image *intern;

	ZEND_PARSE_PARAMETERS_START(2, 3)
	Z_PARAM_LONG(width)
	Z_PARAM_LONG(height)
	Z_PARAM_OPTIONAL
	Z_PARAM_ARRAY_HT_OR_STR(colour_ht, colour_str)
	ZEND_PARSE_PARAMETERS_END();

	if (!php_vips_ensure_init()) {
		RETURN_THROWS();
	}
	if (width < 1) {
		zend_argument_value_error(1, "must be greater than 0");
		RETURN_THROWS();
	}
	if (height < 1) {
		zend_argument_value_error(2, "must be greater than 0");
		RETURN_THROWS();
	}

	if (colour_ht != NULL) {
		ZVAL_ARR(&colour, colour_ht);
	} else if (colour_str != NULL) {
		ZVAL_STR(&colour, colour_str);
	} else {
		default_colour = zend_string_init("white", sizeof("white") - 1, 0);
		ZVAL_STR(&colour, default_colour);
	}
	/* colour borrows the argument (or default_colour): nothing to destroy but default_colour. */
	status = php_vips_parse_colour(&colour, rgba, &has_alpha, 3);
	if (default_colour != NULL) {
		zend_string_release(default_colour);
	}
	if (status != SUCCESS) {
		RETURN_THROWS();
	}

	php_vips_limits_from_ini(&limits);
	if (php_vips_limits_check(&limits, width, height, 1) != SUCCESS) {
		RETURN_THROWS();
	}
	/* Whatever the limits say (0 is unlimited), libvips images cannot exceed this. */
	if (width > VIPS_MAX_COORD || height > VIPS_MAX_COORD) {
		zend_throw_exception_ex(php_vips_limit_exceeded_exception_ce, 0,
								"Image size exceeds the largest size libvips supports");
		RETURN_THROWS();
	}

	vips_error_clear();
	image = php_vips_blank_image(width, height, rgba, has_alpha);
	if (image == NULL) {
		php_vips_throw_vips_error(php_vips_exception_ce, "Unable to create image");
		RETURN_THROWS();
	}

	/* No source, buffer or format: it was not loaded from anything. */
	intern = php_vips_image_result(return_value, image);
	intern->has_format = false;
	intern->pristine = false;
	intern->fail_on = PHP_VIPS_FAIL_NONE;
	intern->all_frames = false;
	intern->depth = PHP_VIPS_DEPTH_BLANK;
}

/* ---- pixelAt ---------------------------------------------------------------------------- */

/* Reads the 1x1 image (8-bit sRGB or b-w) into rgba. */
static zend_result php_vips_read_pixel(VipsImage *px, zend_long out[4])
{
	size_t size = 0;
	int bands = vips_image_get_bands(px);
	guchar *data = vips_image_write_to_memory(px, &size);

	if (data == NULL) {
		return FAILURE;
	}
	if (size < (size_t)bands) {
		g_free(data);
		vips_error("pixelAt", "%s", "short pixel read");
		return FAILURE;
	}
	switch (bands) {
	case 1:
	case 2:
		/* Grey, with alpha as the second band. */
		out[0] = out[1] = out[2] = data[0];
		out[3] = bands == 2 ? data[1] : 255;
		break;
	case 3:
		out[0] = data[0];
		out[1] = data[1];
		out[2] = data[2];
		out[3] = 255;
		break;
	default:
		out[0] = data[0];
		out[1] = data[1];
		out[2] = data[2];
		out[3] = data[3];
		break;
	}
	g_free(data);
	return SUCCESS;
}

ZEND_METHOD(Vips_Image, pixelAt)
{
	zend_long x, y;
	php_vips_image *intern;
	VipsImage *cell = NULL;
	VipsImage *ready = NULL;
	VipsImage *watched;
	php_vips_deadline deadline;
	zend_long px[4] = {0, 0, 0, 0};
	zend_long frame_height;
	int status;

	ZEND_PARSE_PARAMETERS_START(2, 2)
	Z_PARAM_LONG(x)
	Z_PARAM_LONG(y)
	ZEND_PARSE_PARAMETERS_END();

	if (!php_vips_ensure_init()) {
		RETURN_THROWS();
	}
	intern = php_vips_image_this(ZEND_THIS);
	if (intern == NULL) {
		RETURN_THROWS();
	}

	/* Coordinates are within one frame: an animation reads its first. */
	frame_height = php_vips_page_height(intern->image);
	if (x < 0 || x >= vips_image_get_width(intern->image)) {
		zend_argument_value_error(1, "must be between 0 and %d", vips_image_get_width(intern->image) - 1);
		RETURN_THROWS();
	}
	if (y < 0 || y >= frame_height) {
		zend_argument_value_error(2, "must be between 0 and " ZEND_LONG_FMT, frame_height - 1);
		RETURN_THROWS();
	}

	vips_error_clear();
	php_vips_deadline_start(&deadline);
	/* Not vips_getpoint(): it hides progress, so the time limit could never fire. */
	status = vips_extract_area(intern->image, &cell, (int)x, (int)y, 1, 1, NULL);
	if (status == 0) {
		status = php_vips_to_8bit_srgb(cell, &ready);
		g_object_unref(cell);
	}
	if (status == 0) {
		watched = php_vips_deadline_attach(ready, &deadline);
		g_object_unref(ready);
		if (watched == NULL) {
			status = -1;
		} else {
			status = php_vips_read_pixel(watched, px) == SUCCESS ? 0 : -1;
			g_object_unref(watched);
		}
		php_vips_deadline_detach(&deadline);
	}

	if (php_vips_deadline_passed(&deadline)) {
		vips_error_clear();
		zend_throw_exception(php_vips_timeout_exception_ce, "Image processing exceeded libvips.max_eval_time",
							 0);
		RETURN_THROWS();
	}
	if (status != 0) {
		php_vips_throw_vips_error(php_vips_decode_exception_ce, "Unable to read pixel");
		RETURN_THROWS();
	}

	array_init_size(return_value, 4);
	add_assoc_long_ex(return_value, "red", sizeof("red") - 1, px[0]);
	add_assoc_long_ex(return_value, "green", sizeof("green") - 1, px[1]);
	add_assoc_long_ex(return_value, "blue", sizeof("blue") - 1, px[2]);
	add_assoc_long_ex(return_value, "alpha", sizeof("alpha") - 1, px[3]);
}
