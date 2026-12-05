#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"
#include "zend_exceptions.h"

#include "php_libvips.h"

#define PHP_VIPS_IMAGE_GETTER_START(intern)                                                                  \
	ZEND_PARSE_PARAMETERS_NONE();                                                                            \
	if (!php_vips_check_process()) {                                                                         \
		RETURN_THROWS();                                                                                     \
	}                                                                                                        \
	(intern) = php_vips_image_this(ZEND_THIS);                                                               \
	if ((intern) == NULL) {                                                                                  \
		RETURN_THROWS();                                                                                     \
	}

/* An int field, or def when it is missing or unreadable. */
static int php_vips_image_get_int(VipsImage *image, const char *name, int def)
{
	int value;

	if (vips_image_get_typeof(image, name) == 0) {
		return def;
	}
	if (vips_image_get_int(image, name, &value) != 0) {
		vips_error_clear();
		return def;
	}
	return value;
}

/* The EXIF orientation, or 1 when it is missing or invalid. */
int php_vips_orientation(VipsImage *image)
{
	int orientation = php_vips_image_get_int(image, VIPS_META_ORIENTATION, 1);

	return orientation >= 1 && orientation <= 8 ? orientation : 1;
}

ZEND_METHOD(Vips_Image, width)
{
	php_vips_image *intern;
	PHP_VIPS_IMAGE_GETTER_START(intern);
	RETURN_LONG(vips_image_get_width(intern->image));
}

/* The height of one frame. */
ZEND_METHOD(Vips_Image, height)
{
	php_vips_image *intern;
	PHP_VIPS_IMAGE_GETTER_START(intern);
	RETURN_LONG(php_vips_page_height(intern->image));
}

ZEND_METHOD(Vips_Image, frames)
{
	php_vips_image *intern;
	PHP_VIPS_IMAGE_GETTER_START(intern);
	RETURN_LONG(php_vips_frame_count(intern->image));
}

ZEND_METHOD(Vips_Image, format)
{
	php_vips_image *intern;
	PHP_VIPS_IMAGE_GETTER_START(intern);
	if (!intern->has_format) {
		RETURN_NULL();
	}
	RETURN_OBJ(php_vips_format_to_enum(intern->format));
}

ZEND_METHOD(Vips_Image, hasAlpha)
{
	php_vips_image *intern;
	PHP_VIPS_IMAGE_GETTER_START(intern);
	RETURN_BOOL(vips_image_hasalpha(intern->image));
}

ZEND_METHOD(Vips_Image, bands)
{
	php_vips_image *intern;
	PHP_VIPS_IMAGE_GETTER_START(intern);
	RETURN_LONG(vips_image_get_bands(intern->image));
}

ZEND_METHOD(Vips_Image, orientation)
{
	php_vips_image *intern;

	PHP_VIPS_IMAGE_GETTER_START(intern);
	RETURN_LONG(php_vips_orientation(intern->image));
}

/* Per-frame delays in milliseconds; empty unless the image has more than one frame. */
ZEND_METHOD(Vips_Image, frameDelays)
{
	php_vips_image *intern;
	zend_long frames;
	int *delays = NULL;
	int n = 0;

	PHP_VIPS_IMAGE_GETTER_START(intern);
	array_init(return_value);

	frames = php_vips_frame_count(intern->image);
	if (frames <= 1 || vips_image_get_typeof(intern->image, "delay") == 0) {
		return;
	}
	if (vips_image_get_array_int(intern->image, "delay", &delays, &n) != 0) {
		vips_error_clear();
		return;
	}
	if (n < frames) {
		return;
	}
	for (zend_long i = 0; i < frames; i++) {
		add_next_index_long(return_value, delays[i]);
	}
}

/* 0 = forever; 0 for stills. */
ZEND_METHOD(Vips_Image, loopCount)
{
	php_vips_image *intern;
	int loop;

	PHP_VIPS_IMAGE_GETTER_START(intern);
	/* Stills have no loop count (a GIF without a NETSCAPE block reads as loop=1). */
	if (php_vips_frame_count(intern->image) <= 1) {
		RETURN_LONG(0);
	}
	loop = php_vips_image_get_int(intern->image, "loop", 0);
	RETURN_LONG(loop > 0 ? loop : 0);
}

ZEND_METHOD(Vips_Image, hasIccProfile)
{
	php_vips_image *intern;
	PHP_VIPS_IMAGE_GETTER_START(intern);
	RETURN_BOOL(vips_image_get_typeof(intern->image, VIPS_META_ICC_NAME) != 0);
}

ZEND_METHOD(Vips_Image, colourspace)
{
	php_vips_image *intern;
	const char *nick;

	PHP_VIPS_IMAGE_GETTER_START(intern);
	nick = vips_enum_nick(VIPS_TYPE_INTERPRETATION, vips_image_get_interpretation(intern->image));
	RETURN_STRING(nick != NULL ? nick : "");
}
