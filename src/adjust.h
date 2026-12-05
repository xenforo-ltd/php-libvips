#ifndef PHP_VIPS_ADJUST_H
#define PHP_VIPS_ADJUST_H

#include "php_libvips.h"

int php_vips_to_8bit_rgb(VipsImage *in, VipsImage **out);

zend_result php_vips_return_or_throw(zval *return_value, php_vips_image *intern, VipsImage *out,
									 uint32_t depth, const char *context);

#endif
