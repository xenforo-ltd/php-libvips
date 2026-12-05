#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "adjust.h"

typedef struct {
	VipsImage *overlay; /* float sRGB, one frame */
	VipsBlendMode mode;
	int x, y;
} php_vips_composite_args;

static int php_vips_frame_composite(VipsImage *frame, VipsImage **out, void *ctx)
{
	const php_vips_composite_args *a = ctx;

	/* libvips premultiplies both inputs itself and unpremultiplies the result, and clips the overlay to
	 * the frame. The result always has an alpha band, and the frame's size. */
	return vips_composite2(frame, a->overlay, out, a->mode, "x", a->x, "y", a->y, NULL);
}

/* The first frame of in (borrowed), as a new reference. */
static int php_vips_first_frame_area(VipsImage *in, VipsImage **out)
{
	if (php_vips_frame_count(in) <= 1) {
		*out = g_object_ref(in);
		return 0;
	}
	return vips_extract_area(in, out, 0, 0, vips_image_get_width(in), php_vips_page_height(in), NULL);
}

/* A new reference to in as float 8-bit sRGB values (0-255, still labelled sRGB), keeping any alpha.
 * libvips composites in the inputs' format and truncates to it, so uchar inputs would lose up to a
 * level: Screen of white made 254. */
static int php_vips_composite_input(VipsImage *in, VipsImage **out)
{
	VipsImage *t;
	int status;

	if (php_vips_to_8bit_rgb(in, &t) != 0) {
		return -1;
	}
	status = vips_cast_float(t, out, NULL);
	g_object_unref(t);
	return status;
}

/* base and overlay become 8-bit sRGB, and the first frame of overlay is drawn onto every frame of
 * base. The result has an alpha band when either had one. Lazy. NULL with a libvips error set. */
static VipsImage *php_vips_composite(VipsImage *base, VipsImage *overlay, VipsBlendMode mode, int x, int y)
{
	php_vips_composite_args args;
	VipsImage *frame = NULL;
	VipsImage *ready = NULL;
	VipsImage *blended = NULL;
	VipsImage *t = NULL;
	VipsImage *out = NULL;
	bool alpha = vips_image_hasalpha(base) || vips_image_hasalpha(overlay);

	args.overlay = NULL;
	args.mode = mode;
	args.x = x;
	args.y = y;
	if (php_vips_first_frame_area(overlay, &frame) != 0) {
		return NULL;
	}
	if (php_vips_composite_input(frame, &args.overlay) != 0) {
		args.overlay = NULL;
		goto done;
	}
	if (php_vips_composite_input(base, &ready) != 0) {
		ready = NULL;
		goto done;
	}
	blended = php_vips_per_frame(ready, php_vips_frame_composite, &args);
	if (blended == NULL) {
		goto done;
	}
	/* Neither had alpha: drop the opaque band libvips added. Then back to 8 bits, rounded to nearest:
	 * the uchar output of vips_linear() truncates, and every value is in 0-255, so adding 0.5 rounds
	 * (one stage, where vips_round() and a cast would be two: see PHP_VIPS_DEPTH_COMPOSITE). Pixel by
	 * pixel, so the whole strip of frames at once; the animation fields are kept. */
	if (alpha) {
		t = g_object_ref(blended);
	} else if (vips_extract_band(blended, &t, 0, "n", 3, NULL) != 0) {
		t = NULL;
		goto done;
	}
	if (vips_linear1(t, &out, 1.0, 0.5, "uchar", TRUE, NULL) != 0) {
		out = NULL;
	}

done:
	VIPS_UNREF(frame);
	VIPS_UNREF(args.overlay);
	VIPS_UNREF(ready);
	VIPS_UNREF(blended);
	VIPS_UNREF(t);
	return out;
}

ZEND_METHOD(Vips_Image, composite)
{
	zval *overlay_zv;
	zend_long x, y;
	zend_object *mode_obj = NULL;
	VipsBlendMode mode = VIPS_BLEND_MODE_OVER;
	php_vips_image *intern;
	php_vips_image *overlay;
	int max_coord;
	VipsImage *out;

	ZEND_PARSE_PARAMETERS_START(3, 4)
	Z_PARAM_OBJECT_OF_CLASS(overlay_zv, php_vips_image_ce)
	Z_PARAM_LONG(x)
	Z_PARAM_LONG(y)
	Z_PARAM_OPTIONAL
	Z_PARAM_OBJ_OF_CLASS(mode_obj, php_vips_blend_mode_ce)
	ZEND_PARSE_PARAMETERS_END();

	if (!php_vips_ensure_init()) {
		RETURN_THROWS();
	}
	intern = php_vips_image_this(ZEND_THIS);
	if (intern == NULL) {
		RETURN_THROWS();
	}
	overlay = php_vips_image_this(overlay_zv);
	if (overlay == NULL) {
		RETURN_THROWS();
	}
	/* The overlay may lie partly or wholly outside the frame: libvips clips it. Its position must still
	 * be a libvips coordinate. */
	max_coord = VIPS_MAX_COORD;
	if (x < -max_coord || x > max_coord) {
		zend_argument_value_error(2, "must be between -%d and %d", max_coord, max_coord);
		RETURN_THROWS();
	}
	if (y < -max_coord || y > max_coord) {
		zend_argument_value_error(3, "must be between -%d and %d", max_coord, max_coord);
		RETURN_THROWS();
	}
	if (mode_obj != NULL && !php_vips_blend_mode_from_enum(mode_obj, &mode)) {
		zend_argument_value_error(4, "must be a valid Vips\\BlendMode case");
		RETURN_THROWS();
	}

	/* The size is the base's: nothing to check against the limits. Only the overlay's first frame is
	 * drawn, but extracting it from a per-frame join costs as much as any other operation on it. */
	if (php_vips_image_unnest(overlay) != SUCCESS || php_vips_image_unnest(intern) != SUCCESS) {
		RETURN_THROWS();
	}
	vips_error_clear();
	out = php_vips_composite(intern->image, overlay->image, mode, (int)x, (int)y);
	/* The pipeline is as deep as the deeper input's, plus the composite's own stages. */
	if (php_vips_return_or_throw(
			return_value, intern, out,
			php_vips_depth(MAX(intern->depth, overlay->depth), PHP_VIPS_DEPTH_COMPOSITE, intern->image, true),
			"Unable to composite images") == SUCCESS) {
		/* The result may read the overlay's pixels lazily too (unless the depth limit made it evaluate
		 * them already). */
		zend_try
		{
			php_vips_image_keep_inputs(php_vips_image_from_obj(Z_OBJ_P(return_value)), overlay);
		}
		zend_catch
		{
			zval_ptr_dtor(return_value);
			ZVAL_UNDEF(return_value);
			zend_bailout();
		}
		zend_end_try();
	}
}
