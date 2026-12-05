#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include <math.h>

#include "transform.h"

int php_vips_frame_rot(VipsImage *frame, VipsImage **out, void *ctx)
{
	const VipsAngle *angle = ctx;

	return vips_rot(frame, out, *angle, NULL);
}

typedef struct {
	double degrees;
	VipsArrayDouble *background;
	bool premultiplied; /* the image and the background have premultiplied alpha */
} php_vips_rotate_args;

static int php_vips_frame_rotate(VipsImage *frame, VipsImage **out, void *ctx)
{
	const php_vips_rotate_args *a = ctx;
	double rad = VIPS_RAD(a->degrees);

	/* vips_rotate()'s own matrix (vips_similarity: [cos -sin; sin cos] with y down), which turns
	 * clockwise for positive angles (8.12 documents it as anticlockwise, but turns the same way).
	 * Called directly because vips_rotate() cannot say the input is premultiplied: vips_affine()
	 * would premultiply it itself, but paints its background ink unchanged into the premultiplied
	 * pixels, so a translucent background came out scaled by 255 / alpha. Bilinear, as vips_rotate(). */
	return vips_affine(frame, out, cos(rad), -sin(rad), sin(rad), cos(rad), "background", a->background,
					   "premultiplied", a->premultiplied ? TRUE : FALSE, NULL);
}

/*
 * in made ready for a turn by an angle that uncovers corners, and the background they take, one
 * value per band. The image becomes 8-bit sRGB or b-w (the colour is 8-bit sRGB); b-w becomes sRGB
 * unless the colour is grey; an alpha band is added unless the colour is opaque. With an alpha band,
 * the image (as float) and the background are premultiplied, and *premultiplied is set: the caller
 * unpremultiplies the result. Borrows in. NULL with a libvips error set.
 */
static VipsImage *php_vips_rotate_prepare(VipsImage *in, const double rgba[4], VipsArrayDouble **background,
										  bool *premultiplied)
{
	VipsImage *t = NULL;
	VipsImage *next = NULL;
	double values[16];
	int bands;
	int colour_bands;
	bool alpha;

	if (php_vips_to_8bit_srgb(in, &t) != 0) {
		return NULL;
	}
	if (vips_image_get_bands(t) < 3 && (rgba[0] != rgba[1] || rgba[1] != rgba[2])) {
		if (vips_colourspace(t, &next, VIPS_INTERPRETATION_sRGB, NULL) != 0) {
			g_object_unref(t);
			return NULL;
		}
		g_object_unref(t);
		t = next;
	}
	if (rgba[3] < 255.0 && !vips_image_hasalpha(t)) {
		if (vips_addalpha(t, &next, NULL) != 0) {
			g_object_unref(t);
			return NULL;
		}
		g_object_unref(t);
		t = next;
	}

	bands = vips_image_get_bands(t);
	if (bands > (int)G_N_ELEMENTS(values)) {
		vips_error("rotate", "%s", "too many bands");
		g_object_unref(t);
		return NULL;
	}
	alpha = vips_image_hasalpha(t);
	colour_bands = alpha ? bands - 1 : bands;
	for (int i = 0; i < bands; i++) {
		double value;

		if (alpha && i == bands - 1) {
			value = rgba[3];
		} else if (colour_bands < 3) {
			value = rgba[0]; /* grey */
		} else {
			value = i < 3 ? rgba[i] : 0.0;
		}
		/* Premultiplied, as the image will be (alpha 255 is 1.0). */
		values[i] = alpha && i != bands - 1 ? value * rgba[3] / 255.0 : value;
	}
	*premultiplied = alpha;
	if (alpha) {
		if (vips_premultiply(t, &next, NULL) != 0) {
			g_object_unref(t);
			return NULL;
		}
		g_object_unref(t);
		t = next;
	}
	*background = vips_array_double_new(values, bands);
	return t;
}

ZEND_METHOD(Vips_Image, rotate)
{
	double degrees;
	HashTable *colour_ht = NULL;
	zend_string *colour_str = NULL;
	zval colour;
	zend_string *default_colour = NULL;
	zend_result status;
	double rgba[4];
	bool has_alpha;
	php_vips_image *intern;
	double width, frame_height;
	int frames;
	bool right_angle;
	VipsImage *out = NULL;

	ZEND_PARSE_PARAMETERS_START(1, 2)
	Z_PARAM_DOUBLE(degrees)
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
	if (!zend_finite(degrees)) {
		zend_argument_value_error(1, "must be a finite number");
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
	 * whatever the angle, so a bad colour never depends on it. */
	status = php_vips_parse_colour(&colour, rgba, &has_alpha, 2);
	if (default_colour != NULL) {
		zend_string_release(default_colour);
	}
	if (status != SUCCESS) {
		RETURN_THROWS();
	}

	/* [0, 360). fmod() is exact; adding 360 to a tiny negative remainder can round up to 360. */
	degrees = fmod(degrees, 360.0);
	if (degrees < 0) {
		degrees += 360.0;
	}
	if (degrees >= 360.0) {
		degrees = 0.0;
	}

	width = vips_image_get_width(intern->image);
	frame_height = php_vips_page_height(intern->image);
	frames = php_vips_frame_count(intern->image);

	/* No turn. Images are immutable, so the new Image can share this one's. */
	if (degrees == 0.0) {
		g_object_ref(intern->image);
		php_vips_image_return_derived(return_value, intern, intern->image, intern->depth);
		return;
	}

	if (php_vips_image_unnest(intern) != SUCCESS) {
		RETURN_THROWS();
	}
	vips_error_clear();
	right_angle = degrees == 90.0 || degrees == 180.0 || degrees == 270.0;
	if (right_angle) {
		/* Right angles move pixels without resampling and uncover nothing: the background is not
		 * used. libvips' D90 is clockwise. */
		VipsAngle angle = degrees == 90.0	 ? VIPS_ANGLE_D90
						  : degrees == 180.0 ? VIPS_ANGLE_D180
											 : VIPS_ANGLE_D270;

		if (degrees != 180.0 && php_vips_check_output_size(frame_height, width, frames, false) != SUCCESS) {
			RETURN_THROWS();
		}
		out = php_vips_per_frame(intern->image, php_vips_frame_rot, &angle);
	} else {
		/* The turned frame's bounding box, as libvips works it out (vips__transform_set_area():
		 * corners mapped, rounded to nearest), but rounded up so it can only overestimate. Doubles:
		 * nothing can overflow before the check. */
		double rad = VIPS_RAD(degrees);
		double c = fabs(cos(rad));
		double s = fabs(sin(rad));
		php_vips_rotate_args args;
		VipsImage *ready;

		if (php_vips_check_output_size(ceil(width * c + frame_height * s), ceil(width * s + frame_height * c),
									   frames, false) != SUCCESS) {
			RETURN_THROWS();
		}
		args.degrees = degrees;
		args.background = NULL;
		args.premultiplied = false;
		ready = php_vips_rotate_prepare(intern->image, rgba, &args.background, &args.premultiplied);
		if (ready != NULL) {
			out = php_vips_per_frame(ready, php_vips_frame_rotate, &args);
			g_object_unref(ready);
			vips_area_unref(VIPS_AREA(args.background));
		}
		/* Back to straight alpha, and to 8 bits (premultiplying made it float). Pixel by pixel, so
		 * the whole strip of frames at once; both keep the animation fields. */
		if (out != NULL && args.premultiplied) {
			VipsImage *straight = NULL;
			VipsImage *cast = NULL;

			if (vips_unpremultiply(out, &straight, NULL) == 0) {
				if (vips_cast_uchar(straight, &cast, NULL) != 0) {
					cast = NULL;
				}
				g_object_unref(straight);
			}
			g_object_unref(out);
			out = cast;
		}
	}
	if (out == NULL) {
		php_vips_throw_vips_error(php_vips_exception_ce, "Unable to rotate image");
		RETURN_THROWS();
	}
	/* The prediction mirrors libvips; check what it actually built too (nothing is evaluated yet). */
	if (php_vips_check_output_size(vips_image_get_width(out), php_vips_page_height(out),
								   php_vips_frame_count(out), false) != SUCCESS) {
		g_object_unref(out);
		RETURN_THROWS();
	}

	php_vips_image_return_derived(return_value, intern, out,
								  php_vips_depth(intern->depth,
												 right_angle ? PHP_VIPS_DEPTH_ROT : PHP_VIPS_DEPTH_ROTATE,
												 intern->image, true));
}
