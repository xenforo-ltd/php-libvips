#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "adjust.h"
#include "transform.h"

typedef struct {
	int x, y, width, height;
	VipsArrayDouble *background; /* one value per band */
} php_vips_embed_args;

/* A canvas of nothing but the background, with the metadata of frame: one of its pixels, painted
 * over and repeated. */
static int php_vips_frame_background(VipsImage *frame, VipsImage **out, const php_vips_embed_args *a)
{
	const double zero[PHP_VIPS_BACKGROUND_BANDS] = {0.0};
	int bands;
	double *values = vips_array_double_get(a->background, &bands);
	VipsImage *cell;
	VipsImage *painted;
	int status;

	if (vips_extract_area(frame, &cell, 0, 0, 1, 1, NULL) != 0) {
		return -1;
	}
	status = vips_linear(cell, &painted, zero, values, bands, "uchar", TRUE, NULL);
	g_object_unref(cell);
	if (status != 0) {
		return -1;
	}
	status = vips_embed(painted, out, 0, 0, a->width, a->height, "extend", VIPS_EXTEND_COPY, NULL);
	g_object_unref(painted);
	return status;
}

static int php_vips_frame_embed(VipsImage *frame, VipsImage **out, void *ctx)
{
	const php_vips_embed_args *a = ctx;

	/* libvips refuses an image wholly off the canvas. */
	if (a->x <= -vips_image_get_width(frame) || a->x >= a->width || a->y <= -vips_image_get_height(frame) ||
		a->y >= a->height) {
		return php_vips_frame_background(frame, out, a);
	}
	return vips_embed(frame, out, a->x, a->y, a->width, a->height, "extend", VIPS_EXTEND_BACKGROUND,
					  "background", a->background, NULL);
}

ZEND_METHOD(Vips_Image, embed)
{
	zend_long x, y, width, height;
	HashTable *colour_ht = NULL;
	zend_string *colour_str = NULL;
	zval colour;
	zend_string *default_colour = NULL;
	zend_result status;
	double rgba[4];
	double values[PHP_VIPS_BACKGROUND_BANDS];
	bool has_alpha;
	php_vips_image *intern;
	zend_long image_width, frame_height;
	php_vips_embed_args args;
	VipsImage *ready;
	VipsImage *out = NULL;

	ZEND_PARSE_PARAMETERS_START(4, 5)
	Z_PARAM_LONG(x)
	Z_PARAM_LONG(y)
	Z_PARAM_LONG(width)
	Z_PARAM_LONG(height)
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
	if (width < 1) {
		zend_argument_value_error(3, "must be greater than 0");
		RETURN_THROWS();
	}
	if (height < 1) {
		zend_argument_value_error(4, "must be greater than 0");
		RETURN_THROWS();
	}
	if (colour_ht != NULL) {
		ZVAL_ARR(&colour, colour_ht);
	} else if (colour_str != NULL) {
		ZVAL_STR(&colour, colour_str);
	} else {
		default_colour = zend_string_init("transparent", sizeof("transparent") - 1, 0);
		ZVAL_STR(&colour, default_colour);
	}
	/* colour borrows the argument (or default_colour): nothing to destroy but default_colour. Checked
	 * whatever the canvas, so a bad colour never depends on it. */
	status = php_vips_parse_colour(&colour, rgba, &has_alpha, 5);
	if (default_colour != NULL) {
		zend_string_release(default_colour);
	}
	if (status != SUCCESS) {
		RETURN_THROWS();
	}
	if (php_vips_check_output_size((double)width, (double)height, php_vips_frame_count(intern->image),
								   false) != SUCCESS) {
		RETURN_THROWS();
	}

	image_width = vips_image_get_width(intern->image);
	frame_height = php_vips_page_height(intern->image);
	/* The canvas is the image. Images are immutable, so the new Image can share this one's. */
	if (x == 0 && y == 0 && width == image_width && height == frame_height) {
		g_object_ref(intern->image);
		php_vips_image_return_derived(return_value, intern, intern->image, intern->depth);
		return;
	}

	/* Any position is allowed. One wholly off the canvas looks the same however far off it is, so
	 * bring it to the edge, where it fits an int. */
	args.x = (int)CLAMP(x, -image_width, width);
	args.y = (int)CLAMP(y, -frame_height, height);
	args.width = (int)width;
	args.height = (int)height;
	if (php_vips_image_unnest(intern) != SUCCESS) {
		RETURN_THROWS();
	}
	vips_error_clear();
	if (php_vips_match_background(intern->image, rgba, &ready, values) == 0) {
		args.background = vips_array_double_new(values, vips_image_get_bands(ready));
		/* Lazy: nothing is read until the result is used. */
		out = php_vips_per_frame(ready, php_vips_frame_embed, &args);
		vips_area_unref(VIPS_AREA(args.background));
		g_object_unref(ready);
	}
	php_vips_return_or_throw(return_value, intern, out,
							 php_vips_depth(intern->depth, PHP_VIPS_DEPTH_EMBED, intern->image, true),
							 "Unable to embed image");
}
