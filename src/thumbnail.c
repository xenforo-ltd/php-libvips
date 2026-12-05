#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include <math.h>

#include "thumbnail.h"
#include "transform.h"
#include "compat.h"

void php_vips_thumbnail_plan_make(const php_vips_thumbnail_args *a, double in_w, double in_h, int orientation,
								  php_vips_thumbnail_plan *p)
{
	/* Orientations 5-8 turn the image by 90 or 270 degrees: the box applies to the upright image,
	 * so the stored one is fitted to the swapped box. */
	bool swap = a->auto_orient && orientation >= 5;
	double target_w = swap ? a->height : a->width;
	double target_h = swap ? a->width : a->height;
	double hshrink = in_w / target_w;
	double vshrink = in_h / target_h;

	p->rotate = a->auto_orient && orientation != 1;
	p->swap = swap;
	p->box_size = a->size;
	if (a->size == VIPS_SIZE_FORCE) {
		/* Both axes scale on their own; a crop then has nothing left to cut. */
		p->box_w = target_w;
		p->box_h = target_h;
	} else if (a->crop != VIPS_INTERESTING_NONE) {
		/* Fill the box: the axis that needs less shrinking decides. Fitting to that axis alone gives
		 * the same shrink (whenever the result is within VIPS_MAX_COORD, which the caller checks). */
		if (hshrink <= vshrink) {
			vshrink = hshrink;
			p->box_w = target_w;
			p->box_h = VIPS_MAX_COORD;
		} else {
			hshrink = vshrink;
			p->box_w = VIPS_MAX_COORD;
			p->box_h = target_h;
		}
	} else {
		/* Fit inside the box. */
		hshrink = vshrink = fmax(hshrink, vshrink);
		p->box_w = target_w;
		p->box_h = target_h;
	}
	if (a->size == VIPS_SIZE_DOWN) {
		hshrink = fmax(1.0, hshrink);
		vshrink = fmax(1.0, vshrink);
	}
	/* libvips never shrinks an axis below one pixel. */
	hshrink = fmin(hshrink, in_w);
	vshrink = fmin(vshrink, in_h);
	p->resize_w = fmax(1.0, floor(in_w / hshrink + 0.5));
	p->resize_h = fmax(1.0, floor(in_h / vshrink + 0.5));

	double turned_w = swap ? p->resize_h : p->resize_w;
	double turned_h = swap ? p->resize_w : p->resize_h;

	if (a->crop != VIPS_INTERESTING_NONE) {
		p->out_w = fmin(turned_w, fmin(a->width, VIPS_MAX_COORD));
		p->out_h = fmin(turned_h, fmin(a->height, VIPS_MAX_COORD));
	} else {
		p->out_w = turned_w;
		p->out_h = turned_h;
	}
}

ZEND_METHOD(Vips_Image, thumbnail)
{
	zend_long width;
	zend_long height = 0;
	bool height_null = true;
	zend_object *crop_obj = NULL;
	zend_object *size_obj = NULL;
	bool auto_orient = false;
	php_vips_image *intern;
	php_vips_thumbnail_args args;
	php_vips_thumbnail_plan plan;
	double in_w, in_h;
	zend_long frames;
	bool cut = false;
	bool sequential = false;
	double crop_w = 0, crop_h = 0;
	VipsImage *out = NULL;
	php_vips_deadline deadline;

	ZEND_PARSE_PARAMETERS_START(1, 5)
	Z_PARAM_LONG(width)
	Z_PARAM_OPTIONAL
	Z_PARAM_LONG_OR_NULL(height, height_null)
	Z_PARAM_OBJ_OF_CLASS(crop_obj, php_vips_crop_ce)
	Z_PARAM_OBJ_OF_CLASS(size_obj, php_vips_size_ce)
	Z_PARAM_BOOL(auto_orient)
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
	if (!height_null && height < 1) {
		zend_argument_value_error(2, "must be greater than 0");
		RETURN_THROWS();
	}

	args.crop = VIPS_INTERESTING_NONE;
	args.size = VIPS_SIZE_DOWN;
	if (crop_obj != NULL && !php_vips_crop_from_enum(crop_obj, &args.crop)) {
		zend_argument_value_error(3, "must be a valid Vips\\Crop case");
		RETURN_THROWS();
	}
	if (size_obj != NULL && !php_vips_size_from_enum(size_obj, &args.size)) {
		zend_argument_value_error(4, "must be a valid Vips\\Size case");
		RETURN_THROWS();
	}
	if (height_null && args.size == VIPS_SIZE_FORCE) {
		zend_argument_value_error(2, "is required when $size is Size::Force");
		RETURN_THROWS();
	}
	args.width = (double)width;
	args.height = height_null ? (double)VIPS_MAX_COORD : (double)height;
	args.auto_orient = auto_orient;

	/* Check every image the steps will make before libvips allocates any of them: the result, and
	 * the resized image before it is cropped, which can be far larger (a thin strip filling a square
	 * box under Size::Both). */
	frames = php_vips_frame_count(intern->image);
	in_w = vips_image_get_width(intern->image);
	in_h = php_vips_page_height(intern->image);
	php_vips_thumbnail_plan_make(&args, in_w, in_h, php_vips_orientation(intern->image), &plan);
	if (php_vips_check_output_size(plan.out_w, plan.out_h, frames, false) != SUCCESS ||
		php_vips_check_output_size(plan.resize_w, plan.resize_h, frames, true) != SUCCESS) {
		RETURN_THROWS();
	}
	/* The box may be far larger than the result (Size::Down never enlarges): libvips only takes
	 * boxes up to VIPS_MAX_COORD, and clamping one that large does not change the result. */
	plan.box_w = fmin(plan.box_w, VIPS_MAX_COORD);
	plan.box_h = fmin(plan.box_h, VIPS_MAX_COORD);

	vips_error_clear();
	php_vips_deadline_start(&deadline);
	/* Step 1, built lazily. Shrink-on-load pays only when the result is smaller than the input; its
	 * result decodes sequentially, so it is always copied to memory (see php_vips_thumbnail_step()),
	 * never larger than the input frames the limits already allowed. Otherwise resize the loaded
	 * image, which stays lazy unless a later step needs it in memory (libvips copies it there too). */
	if (intern->pristine && intern->source != NULL && plan.resize_w * plan.resize_h < in_w * in_h) {
		out = php_vips_thumbnail_pristine(intern, &plan);
		sequential = true;
	} else if (vips_thumbnail_image(intern->image, &out, (int)plan.box_w, "height", (int)plan.box_h, "size",
									plan.box_size, "crop", VIPS_INTERESTING_NONE, "no_rotate", TRUE,
#if PHP_VIPS_HAVE_THUMBNAIL_FAIL_ON
									"fail_on", php_vips_fail_on_to_vips(intern->fail_on),
#endif
									NULL) != 0) {
		out = NULL;
	}
	if (out != NULL) {
		/* The crop is worked out from what step 1 actually built, as libvips does: min(box, size after
		 * the turn). Shrink-on-load (JPEG DCT scaling, scaled WebP/HEIF decode) recomputes the shrink
		 * on the pre-shrunk image, so a side can come out a pixel larger than the plan predicts. */
		double turned_w = plan.swap ? php_vips_page_height(out) : vips_image_get_width(out);
		double turned_h = plan.swap ? vips_image_get_width(out) : php_vips_page_height(out);

		crop_w = fmin(fmin(args.width, VIPS_MAX_COORD), turned_w);
		crop_h = fmin(fmin(args.height, VIPS_MAX_COORD), turned_h);
		/* Step 3 only when it cuts something (with Size::Force it never does). */
		cut = args.crop != VIPS_INTERESTING_NONE && (crop_w < turned_w || crop_h < turned_h);
		if (sequential || plan.rotate || cut) {
			out = php_vips_thumbnail_step(out, PHP_VIPS_STEP_COPY, 0, 0, args.crop, &deadline);
		}
	}
	/* Step 2. When it is the last step it stays lazy: its input is in memory, so the result can be read
	 * any number of times, and whatever reads it runs under its own time limit. */
	if (out != NULL && plan.rotate) {
		if (cut) {
			out = php_vips_thumbnail_step(out, PHP_VIPS_STEP_AUTOROT, 0, 0, args.crop, &deadline);
		} else {
			VipsImage *upright = php_vips_upright(out);

			g_object_unref(out);
			out = upright;
		}
	}
	/* Step 3. Every frame of an animation is cut on its own, all at the window chosen for the first
	 * (libvips' own thumbnail cuts the whole strip of frames). */
	if (out != NULL && cut) {
		out = php_vips_thumbnail_step(out, PHP_VIPS_STEP_SMARTCROP, (int)crop_w, (int)crop_h, args.crop,
									  &deadline);
	}
	if (EG(exception)) {
		VIPS_UNREF(out);
		RETURN_THROWS();
	}
	if (php_vips_deadline_passed(&deadline)) {
		VIPS_UNREF(out);
		vips_error_clear();
		zend_throw_exception(php_vips_timeout_exception_ce, "Image processing exceeded libvips.max_eval_time",
							 0);
		RETURN_THROWS();
	}
	if (out == NULL) {
		php_vips_throw_vips_error(php_vips_decode_exception_ce, "Unable to create thumbnail");
		RETURN_THROWS();
	}

	/* Turned upright, or nothing to turn (no tag, 1, or an invalid value): nothing may say to turn the
	 * result again. */
	if (auto_orient && !plan.rotate) {
		out = php_vips_drop_orientation(out);
		if (out == NULL) {
			php_vips_throw_vips_error(php_vips_exception_ce, "Unable to create thumbnail");
			RETURN_THROWS();
		}
	}

	/* The plan mirrors libvips; check what it actually built too. */
	zend_result status;
	zend_try
	{
		status = php_vips_check_output_size(vips_image_get_width(out), php_vips_page_height(out),
											php_vips_frame_count(out), false);
	}
	zend_catch
	{
		g_object_unref(out);
		zend_bailout();
	}
	zend_end_try();
	if (status != SUCCESS) {
		g_object_unref(out);
		RETURN_THROWS();
	}

	php_vips_image_return_derived(
		return_value, intern, out,
		php_vips_depth(intern->depth, PHP_VIPS_DEPTH_THUMBNAIL, intern->image, true));
}
