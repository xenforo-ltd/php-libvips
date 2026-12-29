#ifndef PHP_VIPS_ADJUST_H
#define PHP_VIPS_ADJUST_H

#include "php_libvips.h"

int php_vips_to_8bit_rgb(VipsImage *in, VipsImage **out);

/* The most bands an image that takes a background may have. */
#define PHP_VIPS_BACKGROUND_BANDS 16

int php_vips_match_background(VipsImage *in, const double rgba[4], VipsImage **out,
							  double values[PHP_VIPS_BACKGROUND_BANDS]);

zend_result php_vips_return_or_throw(zval *return_value, php_vips_image *intern, VipsImage *out,
									 uint32_t depth, const char *context);

#endif
