#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "thumbnail.h"
#include "transform.h"
#include "compat.h"

/*
 * Step 1 from the bytes intern was loaded from, through vips_thumbnail_source(), so the loader can
 * shrink while it decodes (JPEG DCT scaling, WebP/HEIF/JXL scaled decode; first frame or all frames
 * as loaded). libvips sniffs the bytes again: the loader it picks must be the one fromString/fromFile
 * allowed. Lazy: nothing is decoded yet. NULL on failure: with UnsupportedFormatException thrown if
 * the loader differs, else with a libvips error set.
 */
VipsImage *php_vips_thumbnail_pristine(php_vips_image *intern, const php_vips_thumbnail_plan *p)
{
	VipsImage *out = NULL;
	VipsSource *source = NULL;
	const char *loader = NULL;
	php_vips_format actual;
	int status;
	static const char *const fail_on_options[] = {
		[PHP_VIPS_FAIL_NONE] = "fail_on=none",
		[PHP_VIPS_FAIL_TRUNCATED] = "fail_on=truncated",
		[PHP_VIPS_FAIL_ERROR] = "fail_on=error",
		[PHP_VIPS_FAIL_WARNING] = "fail_on=warning",
	};
	char load_options[64];

	/* Options for the loader, built from constants only: never anything from userland. Load every
	 * frame exactly when the Image has them (into memory where libvips' arrayjoin cannot join frames
	 * mapped from a disc temp file: see compat.h). fail_on goes here as well as to the thumbnail's
	 * own option: libvips 8.12 has no such option, 8.18 does not pass it on to the loader, and 8.19
	 * does (so its default, none, would override this one). */
	snprintf(load_options, sizeof(load_options), "%s%s", fail_on_options[intern->fail_on],
			 intern->all_frames && php_vips_frame_count(intern->image) > 1
				 ? (PHP_VIPS_ANIMATION_DISC_TEMP_UNSAFE ? ",n=-1,memory=true" : ",n=-1")
				 : "");

	/* A source of its own over the same bytes. The Image's own loader reads intern->source lazily, from
	 * where its header read stopped: moving that source under it (rewinding it for this loader) loses
	 * its place where the loader does not seek back (libvips 8.15's spng loader: "end of stream"). */
	if (intern->buffer != NULL) {
		/* libvips sniffs these bytes again, and heifload can pick another item (thumbnail=TRUE takes the
		 * embedded thumbnail): the HEIF item check runs on every path to libheif, not only the first. */
		if (php_vips_precheck_heif(ZSTR_VAL(intern->buffer), ZSTR_LEN(intern->buffer)) != SUCCESS) {
			return NULL;
		}
		source = vips_source_new_from_memory(ZSTR_VAL(intern->buffer), ZSTR_LEN(intern->buffer));
	} else if (intern->format == PHP_VIPS_AVIF) {
		/* No bytes to check (every Image loaded today keeps its buffer). */
		zend_throw_exception(php_vips_unsupported_format_exception_ce,
							 "No allowed loader recognises this data", 0);
		return NULL;
	} else if (vips_source_rewind(intern->source) == 0) {
		source = g_object_ref(intern->source);
	}
	if (source == NULL) {
		return NULL;
	}
#if PHP_VIPS_HAVE_THUMBNAIL_FAIL_ON
	status =
		vips_thumbnail_source(source, &out, (int)p->box_w, "height", (int)p->box_h, "size", p->box_size,
							  "crop", VIPS_INTERESTING_NONE, "no_rotate", TRUE, "fail_on",
							  php_vips_fail_on_to_vips(intern->fail_on), "option_string", load_options, NULL);
#else
	status = vips_thumbnail_source(source, &out, (int)p->box_w, "height", (int)p->box_h, "size", p->box_size,
								   "crop", VIPS_INTERESTING_NONE, "no_rotate", TRUE, "option_string",
								   load_options, NULL);
#endif
	g_object_unref(source);
	if (status != 0) {
		return NULL;
	}
	if (vips_image_get_typeof(out, VIPS_META_LOADER) == 0 ||
		vips_image_get_string(out, VIPS_META_LOADER, &loader) != 0 ||
		!php_vips_format_from_loader(loader, out, &actual) || actual != intern->format) {
		g_object_unref(out);
		vips_error_clear();
		zend_throw_exception(php_vips_unsupported_format_exception_ce,
							 "No allowed loader recognises this data", 0);
		return NULL;
	}
	return out;
}

typedef struct {
	int width, height;
	VipsInteresting interesting;
} php_vips_smartcrop_args;

/*
 * Cuts width x height out of every frame of in (borrowed), where vips_smartcrop() puts the window
 * for the first frame. Searching each frame on its own would give each its own window, and the
 * picture would jump about from frame to frame. A still is searched as usual. Lazy apart from the
 * search itself. NULL with a libvips error set.
 *
 * libvips does not report the window it chose (8.15 added only the attention centre), but its
 * result is a vips_extract_area() of the frame, which records the window in the output's offsets
 * (Xoffset = -left, Yoffset = -top), and vips_image_write() copies them on: so from 8.12 through
 * 8.18 at least. The window is checked to lie in the frame all the same.
 */
static int php_vips_frame_smartcrop(VipsImage *frame, VipsImage **out, void *ctx)
{
	const php_vips_smartcrop_args *a = ctx;

	return vips_smartcrop(frame, out, a->width, a->height, "interesting", a->interesting, NULL);
}

/*
 * libvips' xres and yres properties accept 0 to 1e6 pixels per mm, but loaders store whatever the
 * file claims (a PNG pHYs chunk reaches 4.3e6), and the attention search copies the value through
 * those properties: GObject rejects it with a GLib-GObject-CRITICAL on stderr, which anyone could
 * trigger with an upload. A new reference to in, or to a copy with such a resolution reset to 1
 * pixel per mm (libvips' default). NULL with a libvips error set.
 */
#define PHP_VIPS_MAX_RES 1000000.0

static double php_vips_sane_res(double res)
{
	return res >= 0 && res <= PHP_VIPS_MAX_RES ? res : 1.0;
}

static VipsImage *php_vips_sane_resolution(VipsImage *in)
{
	VipsImage *out = NULL;
	double xres = vips_image_get_xres(in);
	double yres = vips_image_get_yres(in);

	if (php_vips_sane_res(xres) == xres && php_vips_sane_res(yres) == yres) {
		return g_object_ref(in);
	}
	if (vips_copy(in, &out, "xres", php_vips_sane_res(xres), "yres", php_vips_sane_res(yres), NULL) != 0) {
		return NULL;
	}
	return out;
}

static VipsImage *php_vips_smartcrop_frames(VipsImage *in, php_vips_smartcrop_args *a)
{
	int frame_width = vips_image_get_width(in);
	int frame_height = php_vips_page_height(in);
	VipsImage *first = NULL;
	VipsImage *picked = NULL;
	php_vips_crop_area area;
	bool still = php_vips_frame_count(in) <= 1;
	VipsImage *sane = php_vips_sane_resolution(in);

	if (sane == NULL) {
		return NULL;
	}
	if (still) {
		VipsImage *out = php_vips_per_frame(sane, php_vips_frame_smartcrop, a);

		g_object_unref(sane);
		return out;
	}
	if (vips_extract_area(sane, &first, 0, 0, frame_width, frame_height, NULL) != 0) {
		g_object_unref(sane);
		return NULL;
	}
	g_object_unref(sane);
	if (php_vips_frame_smartcrop(first, &picked, a) != 0) {
		g_object_unref(first);
		return NULL;
	}
	area.x = -vips_image_get_xoffset(picked);
	area.y = -vips_image_get_yoffset(picked);
	area.width = a->width;
	area.height = a->height;
	g_object_unref(picked);
	g_object_unref(first);
	if (area.x < 0 || area.y < 0 || area.x > frame_width - area.width ||
		area.y > frame_height - area.height) {
		vips_error("thumbnail", "%s", "unable to locate the crop window");
		return NULL;
	}
	return php_vips_per_frame(in, php_vips_frame_crop, &area);
}

/*
 * Runs one step on in and returns its result as an in-memory image, evaluated now under the deadline
 * (the eval handler sees all of it: the step's own work, such as smartcrop's attention or entropy
 * search, and everything upstream of in that it pulls). Turns apply to each frame of an animation
 * on its own; a crop cuts every frame at the window chosen for the first. The copy can be read any number
 * of times, unlike a vips_thumbnail_source() result, which decodes sequentially: a second write or
 * pixelAt() would ask the loader for lines it has already passed. Releases in. NULL with a libvips error
 * set.
 */
VipsImage *php_vips_thumbnail_step(VipsImage *in, php_vips_thumbnail_step_kind kind, int crop_w, int crop_h,
								   VipsInteresting crop, php_vips_deadline *deadline)
{
	VipsImage *watched = php_vips_deadline_attach(in, deadline);
	VipsImage *done = NULL;
	VipsImage *mem = NULL;
	php_vips_smartcrop_args smartcrop = {crop_w, crop_h, crop};

	g_object_unref(in);
	if (watched != NULL) {
		switch (kind) {
		case PHP_VIPS_STEP_AUTOROT:
			done = php_vips_upright(watched);
			break;
		case PHP_VIPS_STEP_SMARTCROP:
			done = php_vips_smartcrop_frames(watched, &smartcrop);
			break;
		case PHP_VIPS_STEP_COPY:
		default:
			done = g_object_ref(watched);
			break;
		}
	}
	if (done != NULL) {
		mem = php_vips_copy_memory(done);
	}
	VIPS_UNREF(done);
	VIPS_UNREF(watched);
	php_vips_deadline_detach(deadline);
	/* In memory: no per-frame join behind it any more. */
	VIPS_G(per_frame_join_pending) = false;
	return mem;
}
