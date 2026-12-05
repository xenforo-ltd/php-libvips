#ifndef PHP_VIPS_FORMAT_TABLE_H
#define PHP_VIPS_FORMAT_TABLE_H

#include "php_libvips.h"

typedef struct {
	const char *name;		/* lower-case INI / Format value */
	const char *case_name;	/* PHP enum case */
	const char *load_op;	/* loader operation and nickname prefix */
	const char *load_class; /* "VipsForeignLoad..." (class name prefix for the matching loader) */
	const char *save_op;	/* operation probed for availability */
	const char *unblock[4]; /* classes to unblock, NULL terminated */
	bool animate;
} php_vips_format_info;

extern const php_vips_format_info php_vips_formats[PHP_VIPS_FORMAT_COUNT];

#endif
