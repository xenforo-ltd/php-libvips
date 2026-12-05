#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "adjust.h"

/* A new reference to in as 8-bit sRGB (never b-w), keeping any alpha. 0, or -1 with a libvips
 * error set. */
int php_vips_to_8bit_rgb(VipsImage *in, VipsImage **out)
{
	VipsImage *t;
	VipsImage *rgb;

	if (php_vips_to_8bit_srgb(in, &t) != 0) {
		return -1;
	}
	if (vips_image_get_bands(t) >= 3) {
		*out = t;
		return 0;
	}
	/* Grey, with or without alpha: three colour bands, the alpha kept. */
	if (vips_colourspace(t, &rgb, VIPS_INTERPRETATION_sRGB, "source_space", VIPS_INTERPRETATION_B_W, NULL) !=
		0) {
		g_object_unref(t);
		return -1;
	}
	g_object_unref(t);
	*out = rgb;
	return 0;
}

/* Puts out (a new reference, or NULL after a failure) into a new Image derived from intern at pipeline
 * depth depth, or throws "<context>: <libvips error>" when it is NULL. FAILURE with an exception
 * thrown. */
zend_result php_vips_return_or_throw(zval *return_value, php_vips_image *intern, VipsImage *out,
									 uint32_t depth, const char *context)
{
	if (out == NULL) {
		php_vips_throw_vips_error(php_vips_exception_ce, context);
		return FAILURE;
	}
	return php_vips_image_return_derived(return_value, intern, out, depth);
}

/* ---- toColourspace ---------------------------------------------------------------------- */

static const struct {
	const char *name;
	VipsInterpretation space;
} php_vips_colourspaces[] = {
	{"srgb", VIPS_INTERPRETATION_sRGB},		{"b-w", VIPS_INTERPRETATION_B_W},
	{"cmyk", VIPS_INTERPRETATION_CMYK},		{"lab", VIPS_INTERPRETATION_LAB},
	{"scrgb", VIPS_INTERPRETATION_scRGB},	{"rgb16", VIPS_INTERPRETATION_RGB16},
	{"grey16", VIPS_INTERPRETATION_GREY16},
};

/* Whether in carries an ICC profile whose colour space (header bytes 16-19) is not space ("GRAY" or
 * "RGB "). An unreadable or truncated profile counts as a mismatch. */
static bool php_vips_icc_mismatch(VipsImage *in, const char *space)
{
	const void *data = NULL;
	size_t len = 0;

	if (vips_image_get_typeof(in, VIPS_META_ICC_NAME) == 0) {
		return false;
	}
	if (vips_image_get_blob(in, VIPS_META_ICC_NAME, &data, &len) != 0) {
		vips_error_clear();
		return true;
	}
	return len < 20 || memcmp((const char *)data + 16, space, 4) != 0;
}

/* *im without its ICC profile when the profile is not for space: a grey image keeps only a grey
 * profile, a colour one only an RGB one, so savers never embed a profile that does not describe the
 * pixels. Replaces *im. -1 with a libvips error set (and *im released). */
static int php_vips_drop_mismatched_icc(VipsImage **im, const char *space)
{
	VipsImage *copy;

	if (!php_vips_icc_mismatch(*im, space)) {
		return 0;
	}
	/* Metadata may only be changed on a private copy (the copy shares the pixels). */
	if (vips_copy(*im, &copy, NULL) != 0) {
		g_object_unref(*im);
		*im = NULL;
		return -1;
	}
	g_object_unref(*im);
	vips_image_remove(copy, VIPS_META_ICC_NAME);
	*im = copy;
	return 0;
}

/* in converted to space. Pixel by pixel, so the whole strip of frames at once; any alpha is kept.
 * NULL with a libvips error set. */
static VipsImage *php_vips_to_colourspace(VipsImage *in, VipsInterpretation space)
{
	VipsImage *t = NULL;
	VipsImage *out = NULL;
	int status;

	if (space == VIPS_INTERPRETATION_CMYK) {
		if (vips_image_get_interpretation(in) == VIPS_INTERPRETATION_CMYK) {
			return g_object_ref(in);
		}
		/* Through ICC: from the embedded profile when there is a usable one, else from sRGB, to
		 * libvips' built-in CMYK profile, which the result carries. vips_colourspace() would ignore
		 * the embedded profile. A grey image made RGB first must not offer its grey profile. */
		if (php_vips_to_8bit_rgb(in, &t) != 0 || php_vips_drop_mismatched_icc(&t, "RGB ") != 0) {
			return NULL;
		}
		status = vips_icc_transform(t, &out, "cmyk", "embedded", TRUE, "input_profile", "srgb", NULL);
		g_object_unref(t);
		return status == 0 ? out : NULL;
	}

	/* CMYK goes through its embedded profile when it has one (vips_colourspace() would not), and
	 * 16-bit labelled as sRGB or b-w is scaled down properly: both become 8-bit sRGB or b-w first. */
	if (vips_image_get_interpretation(in) == VIPS_INTERPRETATION_CMYK || space == VIPS_INTERPRETATION_sRGB ||
		space == VIPS_INTERPRETATION_B_W) {
		if (php_vips_to_8bit_srgb(in, &t) != 0) {
			return NULL;
		}
	} else {
		t = g_object_ref(in);
	}
	status = vips_colourspace(t, &out, space, NULL);
	g_object_unref(t);
	if (status != 0) {
		return NULL;
	}
	/* vips_colourspace() keeps the profile whatever the new space. Lab describes its own colours. */
	if (space == VIPS_INTERPRETATION_B_W || space == VIPS_INTERPRETATION_GREY16) {
		status = php_vips_drop_mismatched_icc(&out, "GRAY");
	} else if (space != VIPS_INTERPRETATION_LAB) {
		status = php_vips_drop_mismatched_icc(&out, "RGB ");
	}
	return status == 0 ? out : NULL;
}

ZEND_METHOD(Vips_Image, toColourspace)
{
	zend_string *name;
	php_vips_image *intern;
	VipsInterpretation space = VIPS_INTERPRETATION_sRGB;
	bool found = false;

	ZEND_PARSE_PARAMETERS_START(1, 1)
	Z_PARAM_STR(name)
	ZEND_PARSE_PARAMETERS_END();

	if (!php_vips_ensure_init()) {
		RETURN_THROWS();
	}
	intern = php_vips_image_this(ZEND_THIS);
	if (intern == NULL) {
		RETURN_THROWS();
	}
	/* Exact bytes: a name with a NUL inside does not match (zend_string_equals_cstr() is 8.2+). */
	for (size_t i = 0; i < G_N_ELEMENTS(php_vips_colourspaces); i++) {
		size_t len = strlen(php_vips_colourspaces[i].name);

		if (ZSTR_LEN(name) == len && memcmp(ZSTR_VAL(name), php_vips_colourspaces[i].name, len) == 0) {
			space = php_vips_colourspaces[i].space;
			found = true;
			break;
		}
	}
	if (!found) {
		zend_argument_value_error(1, "must be one of srgb, b-w, cmyk, lab, scrgb, rgb16, grey16");
		RETURN_THROWS();
	}

	vips_error_clear();
	php_vips_return_or_throw(return_value, intern, php_vips_to_colourspace(intern->image, space),
							 php_vips_depth(intern->depth, PHP_VIPS_DEPTH_COLOURSPACE, intern->image, false),
							 "Unable to convert colour space");
}

/* ---- sharpen ---------------------------------------------------------------------------- */

/* libvips' own ranges (sharpen.c). sigma's maximum is 10000 in 8.12 and 10 in later releases: the
 * smaller, so no release rejects a value at build time. */
#define PHP_VIPS_SHARPEN_SIGMA_MIN 0.000001
#define PHP_VIPS_SHARPEN_SIGMA_MAX 10.0
#define PHP_VIPS_SHARPEN_PARAM_MAX 1000000.0

typedef struct {
	double sigma, x1, m1, m2;
} php_vips_sharpen_args;

static int php_vips_frame_sharpen(VipsImage *frame, VipsImage **out, void *ctx)
{
	const php_vips_sharpen_args *a = ctx;

	return vips_sharpen(frame, out, "sigma", a->sigma, "x1", a->x1, "m1", a->m1, "m2", a->m2, NULL);
}

ZEND_METHOD(Vips_Image, sharpen)
{
	php_vips_sharpen_args args = {0.5, 2.0, 0.0, 3.0};
	double *params[] = {&args.x1, &args.m1, &args.m2};
	php_vips_image *intern;

	ZEND_PARSE_PARAMETERS_START(0, 4)
	Z_PARAM_OPTIONAL
	Z_PARAM_DOUBLE(args.sigma)
	Z_PARAM_DOUBLE(args.x1)
	Z_PARAM_DOUBLE(args.m1)
	Z_PARAM_DOUBLE(args.m2)
	ZEND_PARSE_PARAMETERS_END();

	if (!php_vips_ensure_init()) {
		RETURN_THROWS();
	}
	intern = php_vips_image_this(ZEND_THIS);
	if (intern == NULL) {
		RETURN_THROWS();
	}
	/* Written so NaN fails too. */
	if (!(args.sigma >= PHP_VIPS_SHARPEN_SIGMA_MIN && args.sigma <= PHP_VIPS_SHARPEN_SIGMA_MAX)) {
		zend_argument_value_error(1, "must be between 0.000001 and 10");
		RETURN_THROWS();
	}
	for (uint32_t i = 0; i < G_N_ELEMENTS(params); i++) {
		if (!(*params[i] >= 0.0 && *params[i] <= PHP_VIPS_SHARPEN_PARAM_MAX)) {
			zend_argument_value_error(i + 2, "must be between 0 and 1000000");
			RETURN_THROWS();
		}
	}

	if (php_vips_image_unnest(intern) != SUCCESS) {
		RETURN_THROWS();
	}
	vips_error_clear();
	/* A convolution: one frame at a time, so frames do not bleed into each other. Lazy. */
	php_vips_return_or_throw(return_value, intern,
							 php_vips_per_frame(intern->image, php_vips_frame_sharpen, &args),
							 php_vips_depth(intern->depth, PHP_VIPS_DEPTH_SHARPEN, intern->image, true),
							 "Unable to sharpen image");
}

/* ---- stripMetadata ---------------------------------------------------------------------- */

ZEND_METHOD(Vips_Image, stripMetadata)
{
	bool keep_icc = true;
	php_vips_image *intern;

	ZEND_PARSE_PARAMETERS_START(0, 1)
	Z_PARAM_OPTIONAL
	Z_PARAM_BOOL(keep_icc)
	ZEND_PARSE_PARAMETERS_END();

	if (!php_vips_ensure_init()) {
		RETURN_THROWS();
	}
	intern = php_vips_image_this(ZEND_THIS);
	if (intern == NULL) {
		RETURN_THROWS();
	}

	vips_error_clear();
	/* The same strip the savers do: everything but the ICC profile (if keep_icc) and the animation
	 * fields. The pixels are shared. */
	php_vips_return_or_throw(return_value, intern, php_vips_strip_metadata(intern->image, keep_icc),
							 php_vips_depth(intern->depth, PHP_VIPS_DEPTH_STRIP, intern->image, false),
							 "Unable to strip metadata");
}
