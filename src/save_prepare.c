#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "save_prepare.h"

static bool php_vips_strip_keeps(const char *name, bool keep_icc)
{
	/* The animation fields are structure, not metadata: savers need them to write the frames. */
	return strcmp(name, VIPS_META_PAGE_HEIGHT) == 0 || strcmp(name, VIPS_META_N_PAGES) == 0 ||
		   strcmp(name, "delay") == 0 || strcmp(name, "loop") == 0 ||
		   (keep_icc && strcmp(name, VIPS_META_ICC_NAME) == 0);
}

typedef struct {
	GPtrArray *names;
	bool keep_icc;
} php_vips_strip_fields;

static void *php_vips_collect_strip_field(VipsImage *image, const char *name, GValue *value, void *data)
{
	php_vips_strip_fields *fields = data;

	if (!php_vips_strip_keeps(name, fields->keep_icc)) {
		g_ptr_array_add(fields->names, g_strdup(name));
	}
	return NULL;
}

VipsImage *php_vips_strip_metadata(VipsImage *in, bool keep_icc)
{
	VipsImage *out;

	/* Metadata may only be changed on a private copy (the copy shares the pixels). */
	if (vips_copy(in, &out, NULL) != 0) {
		return NULL;
	}

	/* Collect candidates before modifying the metadata. Removal ignores built-in header fields. */
	php_vips_strip_fields fields = {g_ptr_array_new_with_free_func(g_free), keep_icc};
	vips_image_map(out, php_vips_collect_strip_field, &fields);
	for (guint i = 0; i < fields.names->len; i++) {
		vips_image_remove(out, g_ptr_array_index(fields.names, i));
	}
	g_ptr_array_unref(fields.names);
	return out;
}

/* ---- normalisation ---------------------------------------------------------------------- */

/* Drops the reference to *cur and makes next the current image. */
static void php_vips_replace(VipsImage **cur, VipsImage *next)
{
	g_object_unref(*cur);
	*cur = next;
}

/* The first frame of an animation, as a still. */
static int php_vips_first_frame(VipsImage *in, VipsImage **out)
{
	VipsImage *frame;

	if (vips_crop(in, &frame, 0, 0, vips_image_get_width(in), php_vips_page_height(in), NULL) != 0) {
		return -1;
	}
	if (vips_copy(frame, out, NULL) != 0) {
		g_object_unref(frame);
		return -1;
	}
	g_object_unref(frame);
	vips_image_remove(*out, VIPS_META_PAGE_HEIGHT);
	vips_image_remove(*out, VIPS_META_N_PAGES);
	vips_image_remove(*out, "delay");
	vips_image_remove(*out, "loop");
	return 0;
}

/* 8-bit sRGB or b-w, keeping any alpha. */
int php_vips_to_8bit_srgb(VipsImage *in, VipsImage **out)
{
	VipsInterpretation interp = vips_image_get_interpretation(in);
	VipsBandFormat format = vips_image_get_format(in);
	VipsImage *t = NULL;
	int status;

	if (interp == VIPS_INTERPRETATION_CMYK) {
		/* An embedded profile describes these inks; libvips' generic CMYK conversion does not. The
		 * result of the transform carries the sRGB profile. input_profile is the fallback when the
		 * embedded profile is unusable (corrupt, or for another colour space): libvips releases
		 * that do not pick a default themselves would fail the save instead. */
		if (vips_image_get_typeof(in, VIPS_META_ICC_NAME) != 0) {
			status = vips_icc_transform(in, &t, "srgb", "embedded", TRUE, "input_profile", "cmyk", NULL);
		} else {
			status = vips_colourspace(in, &t, VIPS_INTERPRETATION_sRGB, NULL);
		}
	} else if (interp == VIPS_INTERPRETATION_RGB16 || interp == VIPS_INTERPRETATION_GREY16 ||
			   (format == VIPS_FORMAT_USHORT &&
				(interp == VIPS_INTERPRETATION_sRGB || interp == VIPS_INTERPRETATION_B_W))) {
		/* Scales 16-bit to 8-bit. Also catches 16-bit pixels labelled sRGB/b-w, which a plain cast
		 * would clip. */
		bool grey = interp == VIPS_INTERPRETATION_GREY16 || interp == VIPS_INTERPRETATION_B_W;
		status = vips_colourspace(in, &t, grey ? VIPS_INTERPRETATION_B_W : VIPS_INTERPRETATION_sRGB,
								  "source_space",
								  grey ? VIPS_INTERPRETATION_GREY16 : VIPS_INTERPRETATION_RGB16, NULL);
	} else if (interp != VIPS_INTERPRETATION_sRGB && interp != VIPS_INTERPRETATION_B_W) {
		status = vips_colourspace(in, &t, VIPS_INTERPRETATION_sRGB, NULL);
	} else {
		g_object_ref(in);
		t = in;
		status = 0;
	}
	if (status != 0) {
		return -1;
	}

	if (vips_image_get_format(t) != VIPS_FORMAT_UCHAR) {
		VipsImage *cast;
		if (vips_cast_uchar(t, &cast, NULL) != 0) {
			g_object_unref(t);
			return -1;
		}
		g_object_unref(t);
		t = cast;
	}
	*out = t;
	return 0;
}

static int php_vips_flatten_white(VipsImage *in, VipsImage **out)
{
	VipsArrayDouble *white = vips_array_double_newv(1, 255.0);
	int status = vips_flatten(in, out, "background", white, NULL);

	vips_area_unref(VIPS_AREA(white));
	return status;
}

/* A new reference to the image the saver gets, or NULL with a libvips error set. */
VipsImage *php_vips_save_prepare(VipsImage *in, php_vips_format f, const php_vips_save_options *o)
{
	VipsImage *cur = in;
	VipsImage *next;

	g_object_ref(cur);

	/* php_vips_page_height() falls back to the full height when page-height is unusable. */
	if (php_vips_page_height(cur) < vips_image_get_height(cur) && !php_vips_format_can_animate(f)) {
		if (php_vips_first_frame(cur, &next) != 0) {
			goto fail;
		}
		php_vips_replace(&cur, next);
	}

	if (php_vips_to_8bit_srgb(cur, &next) != 0) {
		goto fail;
	}
	php_vips_replace(&cur, next);

	/* libvips would flatten onto black. */
	if (f == PHP_VIPS_JPEG && vips_image_hasalpha(cur)) {
		if (php_vips_flatten_white(cur, &next) != 0) {
			goto fail;
		}
		php_vips_replace(&cur, next);
	}

	if (o->strip_metadata) {
		next = php_vips_strip_metadata(cur, o->keep_icc);
		if (next == NULL) {
			goto fail;
		}
		php_vips_replace(&cur, next);
	} else if (!o->keep_icc && vips_image_get_typeof(cur, VIPS_META_ICC_NAME) != 0) {
		if (vips_copy(cur, &next, NULL) != 0) {
			goto fail;
		}
		vips_image_remove(next, VIPS_META_ICC_NAME);
		php_vips_replace(&cur, next);
	}
	return cur;

fail:
	g_object_unref(cur);
	return NULL;
}
