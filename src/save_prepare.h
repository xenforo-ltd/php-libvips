#ifndef PHP_VIPS_SAVE_PREPARE_H
#define PHP_VIPS_SAVE_PREPARE_H

#include "php_libvips.h"

VipsImage *php_vips_save_prepare(VipsImage *in, php_vips_format f, const php_vips_save_options *o);

#endif
