#ifndef PHP_VIPS_TRANSFORM_H
#define PHP_VIPS_TRANSFORM_H

#include "php_libvips.h"

typedef struct {
	int x, y, width, height;
} php_vips_crop_area;

int php_vips_frame_crop(VipsImage *frame, VipsImage **out, void *ctx);

zend_result php_vips_check_output_size(double w, double h, zend_long frames, bool pixels_only);

VipsImage *php_vips_drop_orientation(VipsImage *in);

VipsImage *php_vips_upright(VipsImage *in);

int php_vips_frame_rot(VipsImage *frame, VipsImage **out, void *ctx);

#endif
