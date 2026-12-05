#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"

#include "php_libvips.h"
#include "compat.h"

/*
 * Animations are held the way libvips loads them: every frame stacked top to bottom in one tall
 * image, with page-height telling where one frame ends. libvips operations know nothing of frames:
 * a crop or a turn of the whole strip mixes frames together. Operations that must see one frame at
 * a time run through php_vips_per_frame(), which splits the strip, applies the operation to each
 * frame and stacks the results again.
 */

int php_vips_page_height(VipsImage *in)
{
	int height = vips_image_get_height(in);
	/* The savers (and libvips' own frame-aware operations) read page-height through this call, so
	 * agree with it: it already ignores a page-height that is not a whole fraction of the height.
	 * The same rule is checked again here, so a libvips release that relaxed it could not hand the
	 * per-frame code a frame that runs off the end of the strip. */
	int page_height = vips_image_get_page_height(in);

	if (page_height <= 0 || page_height > height || height % page_height != 0) {
		return height;
	}
	return page_height;
}

/* height / page height, not n-pages: libvips copies n-pages unchanged through operations that
 * change the height (and the savers ignore it), while page-height always describes the pixels. */
int php_vips_frame_count(VipsImage *in)
{
	return vips_image_get_height(in) / php_vips_page_height(in);
}

/* A single frame keeps nothing that could make it read as an animation later: a page-height that
 * did not divide its old height could divide the new one. Takes over out. */
static VipsImage *php_vips_per_frame_still(VipsImage *out)
{
	int page_height = 0;
	VipsImage *copy;

	if (vips_image_get_typeof(out, VIPS_META_PAGE_HEIGHT) == 0) {
		return out;
	}
	if (vips_image_get_int(out, VIPS_META_PAGE_HEIGHT, &page_height) == 0 &&
		page_height == vips_image_get_height(out)) {
		return out;
	}
	vips_error_clear();
	/* Metadata may only be changed on a private copy (the copy shares the pixels). */
	if (vips_copy(out, &copy, NULL) != 0) {
		g_object_unref(out);
		return NULL;
	}
	g_object_unref(out);
	vips_image_remove(copy, VIPS_META_PAGE_HEIGHT);
	vips_image_remove(copy, VIPS_META_N_PAGES);
	return copy;
}

/* Gives out the animation fields of in, with n frames of frame_height. out must be private. */
static void php_vips_per_frame_restore(VipsImage *out, VipsImage *in, int n, int frame_height)
{
	vips_image_set_int(out, VIPS_META_PAGE_HEIGHT, frame_height);
	vips_image_set_int(out, VIPS_META_N_PAGES, n);
	vips_image_remove(out, "delay");
	if (vips_image_get_typeof(in, "delay") != 0) {
		int *delays = NULL;
		int count = 0;

		if (vips_image_get_array_int(in, "delay", &delays, &count) == 0) {
			vips_image_set_array_int(out, "delay", delays, count);
		} else {
			vips_error_clear();
		}
	}
	vips_image_remove(out, "loop");
	if (vips_image_get_typeof(in, "loop") != 0) {
		int loop = 0;

		if (vips_image_get_int(in, "loop", &loop) == 0) {
			vips_image_set_int(out, "loop", loop);
		} else {
			vips_error_clear();
		}
	}
}

VipsImage *php_vips_per_frame(VipsImage *in, php_vips_frame_fn fn, void *ctx)
{
	int n = php_vips_frame_count(in);
	int width = vips_image_get_width(in);
	int page_height = php_vips_page_height(in);
	VipsImage **outs;
	VipsImage *joined = NULL;
	VipsImage *out = NULL;
	php_vips_deadline deadline;

	if (n <= 1) {
		if (fn(in, &out, ctx) != 0) {
			VIPS_UNREF(out);
			return NULL;
		}
		return php_vips_per_frame_still(out);
	}

	/* Building one operation per frame is itself work proportional to the frames (and to what each
	 * frame's pipeline already holds), done here on the PHP thread where no eval handler can see it:
	 * check the time limit between frames. */
	php_vips_deadline_start(&deadline);
	/* Every slot starts NULL, so cleanup can unref the slots filled so far whatever failed. */
	outs = g_new0(VipsImage *, n);
	for (int i = 0; i < n; i++) {
		VipsImage *frame = NULL;
		int status;

		if (php_vips_deadline_passed(&deadline)) {
			vips_error(PHP_VIPS_TIMEOUT_DOMAIN, "%s", "time limit passed while building the frames");
			goto cleanup;
		}
		if (vips_extract_area(in, &frame, 0, i * page_height, width, page_height, NULL) != 0) {
			goto cleanup;
		}
		status = fn(frame, &outs[i], ctx);
		g_object_unref(frame);
		if (status != 0) {
			goto cleanup;
		}
		/* A strip of frames of different sizes cannot be an animation. */
		if (vips_image_get_width(outs[i]) != vips_image_get_width(outs[0]) ||
			vips_image_get_height(outs[i]) != vips_image_get_height(outs[0])) {
			vips_error("php_vips_per_frame", "%s", "frames differ in size");
			goto cleanup;
		}
	}
	if (vips_arrayjoin(outs, &joined, n, "across", 1, NULL) != 0) {
		goto cleanup;
	}
	/* vips_arrayjoin() takes its metadata from the first frame, whose page-height still describes the
	 * input. Set the animation fields on a private copy. */
	if (vips_copy(joined, &out, NULL) != 0) {
		out = NULL;
		goto cleanup;
	}
	php_vips_per_frame_restore(out, in, n, vips_image_get_height(outs[0]));
	VIPS_G(per_frame_join_pending) = true;

cleanup:
	for (int i = 0; i < n; i++) {
		VIPS_UNREF(outs[i]);
	}
	g_free((void *)outs);
	VIPS_UNREF(joined);
	return out;
}
