#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "transform.h"
#include "thumbnail.h"

/* Throws LimitExceededException unless a frames-long animation of w x h frames is allowed. With
 * pixels_only, only the pixel limits apply (an intermediate image, not turned upright yet). Doubles,
 * so a size from userland is checked before anything converts it to int. */
zend_result php_vips_check_output_size(double w, double h, zend_long frames, bool pixels_only)
{
	php_vips_limits limits;

	/* Whatever the limits say (0 is unlimited), libvips images cannot exceed this. */
	if (w > VIPS_MAX_COORD || h > VIPS_MAX_COORD || (double)frames * h > VIPS_MAX_COORD) {
		zend_throw_exception_ex(php_vips_limit_exceeded_exception_ce, 0,
								"Image size exceeds the largest size libvips supports");
		return FAILURE;
	}
	php_vips_limits_from_ini(&limits);
	if (pixels_only) {
		limits.max_width = 0;
		limits.max_height = 0;
	}
	return php_vips_limits_check(&limits, (zend_long)w, (zend_long)h, frames);
}

int php_vips_frame_crop(VipsImage *frame, VipsImage **out, void *ctx)
{
	const php_vips_crop_area *a = ctx;

	return vips_extract_area(frame, out, a->x, a->y, a->width, a->height, NULL);
}

/* ---- resize ----------------------------------------------------------------------------- */

typedef struct {
	int width, height;
} php_vips_resize_args;

static int php_vips_frame_resize(VipsImage *frame, VipsImage **out, void *ctx)
{
	const php_vips_resize_args *args = ctx;

	return vips_thumbnail_image(frame, out, args->width, "height", args->height, "size", VIPS_SIZE_FORCE,
								"no_rotate", TRUE, NULL);
}

ZEND_METHOD(Vips_Image, resize)
{
	zend_long width, height;
	php_vips_image *intern;
	int frames;
	int in_w, in_h;
	VipsImage *out = NULL;

	ZEND_PARSE_PARAMETERS_START(2, 2)
	Z_PARAM_LONG(width)
	Z_PARAM_LONG(height)
	ZEND_PARSE_PARAMETERS_END();

	if (!php_vips_ensure_init()) {
		RETURN_THROWS();
	}
	intern = php_vips_image_this(ZEND_THIS);
	if (intern == NULL) {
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
	/* Sizes are per frame. Enlarging is allowed, so the requested size is what must fit the limits:
	 * check it before libvips allocates anything. */
	frames = php_vips_frame_count(intern->image);
	if (php_vips_check_output_size((double)width, (double)height, frames, false) != SUCCESS) {
		RETURN_THROWS();
	}

	vips_error_clear();
	in_w = vips_image_get_width(intern->image);
	in_h = php_vips_page_height(intern->image);
	/* Decoder scaling needs at least a 2x shrink on both axes. */
	if (intern->pristine && intern->source != NULL && frames == 1 && width <= in_w / 2 &&
		height <= in_h / 2 && width <= PHP_VIPS_RESIZE_SHRINK_MAX_PIXELS / height) {
		const php_vips_thumbnail_args args = {(double)width, (double)height, VIPS_INTERESTING_NONE,
											  VIPS_SIZE_FORCE, false};
		php_vips_thumbnail_plan plan;
		php_vips_deadline deadline;
		int orientation = php_vips_orientation(intern->image);

		/* Force has the same checked size for the intermediate and the result. */
		php_vips_thumbnail_plan_make(&args, in_w, in_h, orientation, &plan);
		php_vips_deadline_start(&deadline);
		out = php_vips_thumbnail_pristine(intern, &plan);
		if (EG(exception)) {
			RETURN_THROWS();
		}
		/* A scaled loader can round its dimensions. Keep the original path if the result differs,
		 * before copying the sequential image to memory. */
		bool fallback =
			out != NULL && (vips_image_get_width(out) != width || php_vips_page_height(out) != height ||
							php_vips_frame_count(out) != frames || php_vips_orientation(out) != orientation);
		if (fallback) {
			VIPS_UNREF(out);
			vips_error_clear();
		} else if (out != NULL) {
			out = php_vips_thumbnail_step(out, PHP_VIPS_STEP_COPY, 0, 0, VIPS_INTERESTING_NONE, &deadline);
		}
		if (php_vips_deadline_passed(&deadline)) {
			VIPS_UNREF(out);
			vips_error_clear();
			zend_throw_exception(php_vips_timeout_exception_ce,
								 "Image processing exceeded libvips.max_eval_time", 0);
			RETURN_THROWS();
		}
		if (out == NULL && !fallback) {
			php_vips_throw_vips_error(php_vips_decode_exception_ce, "Unable to decode image");
			RETURN_THROWS();
		}
	}
	if (out == NULL) {
		php_vips_resize_args args = {(int)width, (int)height};

		/* Split before resampling so the filter cannot sample across frame boundaries. */
		if (frames > 1) {
			if (php_vips_image_unnest(intern) != SUCCESS) {
				RETURN_THROWS();
			}
			out = php_vips_per_frame(intern->image, php_vips_frame_resize, &args);
		} else if (php_vips_frame_resize(intern->image, &out, &args) != 0) {
			VIPS_UNREF(out);
		}
		if (out == NULL) {
			php_vips_throw_vips_error(php_vips_exception_ce, "Unable to resize image");
			RETURN_THROWS();
		}
	}
	if (vips_image_get_width(out) != width || php_vips_page_height(out) != height ||
		php_vips_frame_count(out) != frames) {
		int actual_width = vips_image_get_width(out);
		int actual_height = php_vips_page_height(out);

		g_object_unref(out);
		zend_throw_exception_ex(php_vips_exception_ce, 0, "Unable to resize image: libvips made %dx%d",
								actual_width, actual_height);
		RETURN_THROWS();
	}

	php_vips_image_return_derived(return_value, intern, out,
								  php_vips_depth(intern->depth, PHP_VIPS_DEPTH_RESIZE, intern->image, true));
}

/* ---- crop ------------------------------------------------------------------------------- */

/* The rectangle is within one frame; an animation has the same rectangle cut from every frame. */
ZEND_METHOD(Vips_Image, crop)
{
	zend_long x, y, width, height;
	php_vips_image *intern;
	zend_long image_width, frame_height;
	php_vips_crop_area area;
	VipsImage *out;

	ZEND_PARSE_PARAMETERS_START(4, 4)
	Z_PARAM_LONG(x)
	Z_PARAM_LONG(y)
	Z_PARAM_LONG(width)
	Z_PARAM_LONG(height)
	ZEND_PARSE_PARAMETERS_END();

	if (!php_vips_ensure_init()) {
		RETURN_THROWS();
	}
	intern = php_vips_image_this(ZEND_THIS);
	if (intern == NULL) {
		RETURN_THROWS();
	}

	image_width = vips_image_get_width(intern->image);
	frame_height = php_vips_page_height(intern->image);
	/* Each bound is checked against what is left of the frame, so nothing can overflow. */
	if (x < 0 || x >= image_width) {
		zend_argument_value_error(1, "must be between 0 and " ZEND_LONG_FMT, image_width - 1);
		RETURN_THROWS();
	}
	if (y < 0 || y >= frame_height) {
		zend_argument_value_error(2, "must be between 0 and " ZEND_LONG_FMT, frame_height - 1);
		RETURN_THROWS();
	}
	if (width < 1 || width > image_width - x) {
		zend_argument_value_error(3, "must be between 1 and " ZEND_LONG_FMT, image_width - x);
		RETURN_THROWS();
	}
	if (height < 1 || height > frame_height - y) {
		zend_argument_value_error(4, "must be between 1 and " ZEND_LONG_FMT, frame_height - y);
		RETURN_THROWS();
	}
	if (php_vips_check_output_size((double)width, (double)height, php_vips_frame_count(intern->image),
								   false) != SUCCESS) {
		RETURN_THROWS();
	}

	/* The whole frame: nothing to cut. Images are immutable, so the new Image can share this one's. */
	if (x == 0 && y == 0 && width == image_width && height == frame_height) {
		g_object_ref(intern->image);
		php_vips_image_return_derived(return_value, intern, intern->image, intern->depth);
		return;
	}

	area.x = (int)x;
	area.y = (int)y;
	area.width = (int)width;
	area.height = (int)height;
	if (php_vips_image_unnest(intern) != SUCCESS) {
		RETURN_THROWS();
	}
	vips_error_clear();
	/* Lazy: nothing is read until the result is used. */
	out = php_vips_per_frame(intern->image, php_vips_frame_crop, &area);
	if (out == NULL) {
		php_vips_throw_vips_error(php_vips_exception_ce, "Unable to crop image");
		RETURN_THROWS();
	}

	php_vips_image_return_derived(return_value, intern, out,
								  php_vips_depth(intern->depth, PHP_VIPS_DEPTH_CROP, intern->image, true));
}
