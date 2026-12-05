#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "adjust.h"

/* in with its alpha band multiplied by factor (an opaque one added first when it has none), in the
 * alpha band's own format. Pixel by pixel, so the whole strip of frames at once. NULL with a libvips
 * error set. */
static VipsImage *php_vips_multiply_alpha(VipsImage *in, double factor)
{
	VipsImage *t = NULL;
	VipsImage *colour = NULL;
	VipsImage *alpha = NULL;
	VipsImage *scaled = NULL;
	VipsImage *rounded = NULL;
	VipsImage *cast = NULL;
	VipsImage *out = NULL;
	VipsBandFormat format;
	int bands;

	if (vips_image_hasalpha(in)) {
		t = g_object_ref(in);
	} else if (vips_addalpha(in, &t, NULL) != 0) {
		return NULL;
	}
	bands = vips_image_get_bands(t);
	format = vips_image_get_format(t);
	if (vips_extract_band(t, &colour, 0, "n", bands - 1, NULL) != 0 ||
		vips_extract_band(t, &alpha, bands - 1, NULL) != 0 ||
		vips_linear1(alpha, &scaled, factor, 0.0, NULL) != 0) {
		goto done;
	}
	/* Integer alpha (0-255, 0-65535) is rounded to nearest before the cast, which truncates. Float
	 * alpha (scRGB's 0-1) is kept as it is: rounding would make it 0 or 1. */
	if (vips_band_format_isint(format)) {
		if (vips_round(scaled, &rounded, VIPS_OPERATION_ROUND_RINT, NULL) != 0) {
			rounded = NULL;
			goto done;
		}
	} else {
		rounded = g_object_ref(scaled);
	}
	if (vips_cast(rounded, &cast, format, NULL) != 0) {
		cast = NULL;
		goto done;
	}
	if (vips_bandjoin2(colour, cast, &out, NULL) != 0) {
		out = NULL;
	}

done:
	VIPS_UNREF(t);
	VIPS_UNREF(colour);
	VIPS_UNREF(alpha);
	VIPS_UNREF(scaled);
	VIPS_UNREF(rounded);
	VIPS_UNREF(cast);
	return out;
}

ZEND_METHOD(Vips_Image, multiplyAlpha)
{
	double factor;
	php_vips_image *intern;

	ZEND_PARSE_PARAMETERS_START(1, 1)
	Z_PARAM_DOUBLE(factor)
	ZEND_PARSE_PARAMETERS_END();

	if (!php_vips_ensure_init()) {
		RETURN_THROWS();
	}
	intern = php_vips_image_this(ZEND_THIS);
	if (intern == NULL) {
		RETURN_THROWS();
	}
	/* Written so NaN fails too. */
	if (!(factor >= 0.0 && factor <= 1.0)) {
		zend_argument_value_error(1, "must be between 0 and 1");
		RETURN_THROWS();
	}

	vips_error_clear();
	php_vips_return_or_throw(
		return_value, intern, php_vips_multiply_alpha(intern->image, factor),
		php_vips_depth(intern->depth, PHP_VIPS_DEPTH_MULTIPLY_ALPHA, intern->image, false),
		"Unable to multiply alpha");
}

/* in composited onto rgb (opaque, 8-bit sRGB) without its alpha band, as 8-bit sRGB, or b-w when in
 * is grey and so is rgb. Pixel by pixel, so the whole strip of frames at once. NULL with a libvips
 * error set. */
static VipsImage *php_vips_flatten(VipsImage *in, const double rgba[4])
{
	bool grey = rgba[0] == rgba[1] && rgba[1] == rgba[2];
	VipsImage *t = NULL;
	VipsImage *out = NULL;
	VipsArrayDouble *background;
	int status;

	status = grey ? php_vips_to_8bit_srgb(in, &t) : php_vips_to_8bit_rgb(in, &t);
	if (status != 0) {
		return NULL;
	}
	/* One value per colour band. */
	background = vips_image_get_bands(t) < 3 ? vips_array_double_newv(1, rgba[0])
											 : vips_array_double_newv(3, rgba[0], rgba[1], rgba[2]);
	status = vips_flatten(t, &out, "background", background, NULL);
	vips_area_unref(VIPS_AREA(background));
	g_object_unref(t);
	if (status != 0) {
		return NULL;
	}
	if (vips_image_get_format(out) != VIPS_FORMAT_UCHAR) {
		VipsImage *cast;

		if (vips_cast_uchar(out, &cast, NULL) != 0) {
			cast = NULL;
		}
		g_object_unref(out);
		out = cast;
	}
	return out;
}

ZEND_METHOD(Vips_Image, flatten)
{
	HashTable *colour_ht = NULL;
	zend_string *colour_str = NULL;
	zval colour;
	zend_string *default_colour = NULL;
	zend_result status;
	double rgba[4];
	bool has_alpha;
	php_vips_image *intern;

	ZEND_PARSE_PARAMETERS_START(0, 1)
	Z_PARAM_OPTIONAL
	Z_PARAM_ARRAY_HT_OR_STR(colour_ht, colour_str)
	ZEND_PARSE_PARAMETERS_END();

	if (!php_vips_ensure_init()) {
		RETURN_THROWS();
	}
	intern = php_vips_image_this(ZEND_THIS);
	if (intern == NULL) {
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
	/* colour borrows the argument (or default_colour): nothing to destroy but default_colour. Checked
	 * whether or not the image has alpha, so a bad colour never depends on it. */
	status = php_vips_parse_colour(&colour, rgba, &has_alpha, 1);
	if (default_colour != NULL) {
		zend_string_release(default_colour);
	}
	if (status != SUCCESS) {
		RETURN_THROWS();
	}
	if (rgba[3] < 255.0) {
		zend_argument_value_error(1, "must be an opaque colour");
		RETURN_THROWS();
	}

	/* Nothing to flatten. Images are immutable, so the new Image can share this one's. */
	if (!vips_image_hasalpha(intern->image)) {
		g_object_ref(intern->image);
		php_vips_image_return_derived(return_value, intern, intern->image, intern->depth);
		return;
	}

	vips_error_clear();
	php_vips_return_or_throw(return_value, intern, php_vips_flatten(intern->image, rgba),
							 php_vips_depth(intern->depth, PHP_VIPS_DEPTH_FLATTEN, intern->image, false),
							 "Unable to flatten image");
}

ZEND_METHOD(Vips_Image, addAlpha)
{
	php_vips_image *intern;
	VipsImage *out;

	ZEND_PARSE_PARAMETERS_NONE();

	if (!php_vips_ensure_init()) {
		RETURN_THROWS();
	}
	intern = php_vips_image_this(ZEND_THIS);
	if (intern == NULL) {
		RETURN_THROWS();
	}

	/* Already there. Images are immutable, so the new Image can share this one's. */
	if (vips_image_hasalpha(intern->image)) {
		g_object_ref(intern->image);
		php_vips_image_return_derived(return_value, intern, intern->image, intern->depth);
		return;
	}

	vips_error_clear();
	/* Opaque for the interpretation (255, or 65535 for 16-bit). Pixel by pixel, so the whole strip. */
	if (vips_addalpha(intern->image, &out, NULL) != 0) {
		out = NULL;
	}
	php_vips_return_or_throw(return_value, intern, out,
							 php_vips_depth(intern->depth, PHP_VIPS_DEPTH_ADD_ALPHA, intern->image, false),
							 "Unable to add alpha");
}
