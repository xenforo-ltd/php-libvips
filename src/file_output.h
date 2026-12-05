#ifndef PHP_VIPS_FILE_OUTPUT_H
#define PHP_VIPS_FILE_OUTPUT_H

#include "php_libvips.h"

void php_vips_throw_path_error(const char *verb, const char *path, size_t path_len, const char *reason);
zend_result php_vips_write_plain(VipsImage *img, const char *shown, size_t shown_len, const char *fs_path,
								 php_vips_format f, const php_vips_save_options *o);

#endif
