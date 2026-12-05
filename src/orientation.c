#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "transform.h"

static int php_vips_frame_autorot(VipsImage *frame, VipsImage **out, void *ctx)
{
	(void)ctx;
	return vips_autorot(frame, out, NULL);
}

/* in without an orientation tag: in itself when it has none, else a private copy (sharing the
 * pixels) with the tag removed. Takes over in. NULL with a libvips error set. */
VipsImage *php_vips_drop_orientation(VipsImage *in)
{
	VipsImage *copy;

	if (vips_image_get_typeof(in, VIPS_META_ORIENTATION) == 0) {
		return in;
	}
	/* Metadata may only be changed on a private copy. */
	if (vips_copy(in, &copy, NULL) != 0) {
		g_object_unref(in);
		return NULL;
	}
	g_object_unref(in);
	vips_image_remove(copy, VIPS_META_ORIENTATION);
	return copy;
}

/*
 * Every frame turned upright as the EXIF orientation says, and the tag removed, for autoOrient() and
 * thumbnail(autoOrient: true) alike. A missing or invalid tag turns nothing. Each frame of an animation
 * is turned on its own (a turn of the whole strip would mix them). Lazy. Borrows in. NULL with a
 * libvips error set.
 */
VipsImage *php_vips_upright(VipsImage *in)
{
	VipsImage *out = php_vips_per_frame(in, php_vips_frame_autorot, NULL);

	return out != NULL ? php_vips_drop_orientation(out) : NULL;
}

static int php_vips_frame_flip_vertical(VipsImage *frame, VipsImage **out, void *ctx)
{
	(void)ctx;
	return vips_flip(frame, out, VIPS_DIRECTION_VERTICAL, NULL);
}

ZEND_METHOD(Vips_Image, flip)
{
	zend_object *direction_obj;
	php_vips_flip direction;
	php_vips_image *intern;
	VipsImage *out = NULL;

	ZEND_PARSE_PARAMETERS_START(1, 1)
	Z_PARAM_OBJ_OF_CLASS(direction_obj, php_vips_direction_ce)
	ZEND_PARSE_PARAMETERS_END();

	if (!php_vips_ensure_init()) {
		RETURN_THROWS();
	}
	intern = php_vips_image_this(ZEND_THIS);
	if (intern == NULL) {
		RETURN_THROWS();
	}
	if (!php_vips_direction_from_enum(direction_obj, &direction)) {
		zend_argument_value_error(1, "must be a valid Vips\\Direction case");
		RETURN_THROWS();
	}

	/* The size does not change: nothing to check against the limits. Lazy. */
	if (direction != PHP_VIPS_FLIP_HORIZONTAL && php_vips_image_unnest(intern) != SUCCESS) {
		RETURN_THROWS();
	}
	vips_error_clear();
	switch (direction) {
	case PHP_VIPS_FLIP_HORIZONTAL:
		/* Rows stay where they are, so the whole strip of frames can be mirrored at once. */
		if (vips_flip(intern->image, &out, VIPS_DIRECTION_HORIZONTAL, NULL) != 0) {
			out = NULL;
		}
		break;
	case PHP_VIPS_FLIP_VERTICAL:
		out = php_vips_per_frame(intern->image, php_vips_frame_flip_vertical, NULL);
		break;
	case PHP_VIPS_FLIP_BOTH:
	default: {
		VipsAngle angle = VIPS_ANGLE_D180;

		out = php_vips_per_frame(intern->image, php_vips_frame_rot, &angle);
		break;
	}
	}
	if (out == NULL) {
		php_vips_throw_vips_error(php_vips_exception_ce, "Unable to flip image");
		RETURN_THROWS();
	}

	php_vips_image_return_derived(return_value, intern, out,
								  php_vips_depth(intern->depth, PHP_VIPS_DEPTH_FLIP, intern->image,
												 direction != PHP_VIPS_FLIP_HORIZONTAL));
}

ZEND_METHOD(Vips_Image, autoOrient)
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

	/* No tag: already upright. Images are immutable, so the new Image can share this one's. */
	if (vips_image_get_typeof(intern->image, VIPS_META_ORIENTATION) == 0) {
		g_object_ref(intern->image);
		php_vips_image_return_derived(return_value, intern, intern->image, intern->depth);
		return;
	}
	/* Orientations 5-8 swap width and height. */
	if (php_vips_orientation(intern->image) >= 5 &&
		php_vips_check_output_size(php_vips_page_height(intern->image), vips_image_get_width(intern->image),
								   php_vips_frame_count(intern->image), false) != SUCCESS) {
		RETURN_THROWS();
	}

	if (php_vips_image_unnest(intern) != SUCCESS) {
		RETURN_THROWS();
	}
	vips_error_clear();
	/* Lazy. A tag of 1 (or an invalid one) turns nothing, but is still removed. */
	out = php_vips_upright(intern->image);
	if (out == NULL) {
		php_vips_throw_vips_error(php_vips_exception_ce, "Unable to orient image");
		RETURN_THROWS();
	}

	php_vips_image_return_derived(return_value, intern, out,
								  php_vips_depth(intern->depth, PHP_VIPS_DEPTH_AUTOROT, intern->image, true));
}
