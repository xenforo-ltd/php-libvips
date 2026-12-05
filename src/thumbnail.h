#ifndef PHP_VIPS_THUMBNAIL_H
#define PHP_VIPS_THUMBNAIL_H

#include "php_libvips.h"

/* resize() materialises the shrink-on-load result. 4096 x 4096 caps the RGBA8 copy at 64 MiB. */
#define PHP_VIPS_RESIZE_SHRINK_MAX_PIXELS 16777216

/*
 * How a thumbnail is made, in the steps libvips' own vips_thumbnail() takes (resample/thumbnail.c:
 * vips_thumbnail_calculate_shrink(), then autorot, then smartcrop), but run one at a time so that
 * each is watched by libvips.max_eval_time and every intermediate is checked against the limits first.
 * libvips would copy the resized image (and the turned one) to memory inside the call, unwatched.
 *
 *   1. resize (vips_thumbnail_source or vips_thumbnail_image, crop none, no turn) to resize_w x
 *      resize_h, using a fit box (box_w x box_h, box_size) that gives exactly the shrink libvips
 *      would choose: for a crop, the shrink that fills the box;
 *   2. turn upright (vips_autorot) if autoOrient and the image is tagged;
 *   3. crop (vips_smartcrop) to out_w x out_h.
 *
 * Sizes are per frame. Doubles, so a huge box cannot overflow; the caller checks the range.
 */
typedef struct {
	bool rotate; /* step 2 */
	bool swap;	 /* step 2 turns by 90 or 270 degrees */
	double box_w, box_h;
	VipsSize box_size;
	double resize_w, resize_h; /* stored orientation */
	double out_w, out_h;	   /* after step 3 */
} php_vips_thumbnail_plan;

typedef struct {
	double width, height; /* the box; height is VIPS_MAX_COORD when the caller gave none */
	VipsInteresting crop;
	VipsSize size;
	bool auto_orient;
} php_vips_thumbnail_args;

typedef enum {
	PHP_VIPS_STEP_COPY,
	PHP_VIPS_STEP_AUTOROT,
	PHP_VIPS_STEP_SMARTCROP,
} php_vips_thumbnail_step_kind;

VipsImage *php_vips_thumbnail_pristine(php_vips_image *intern, const php_vips_thumbnail_plan *p);

void php_vips_thumbnail_plan_make(const php_vips_thumbnail_args *a, double in_w, double in_h, int orientation,
								  php_vips_thumbnail_plan *p);

VipsImage *php_vips_thumbnail_step(VipsImage *in, php_vips_thumbnail_step_kind kind, int crop_w, int crop_h,
								   VipsInteresting crop, php_vips_deadline *deadline);

#endif
