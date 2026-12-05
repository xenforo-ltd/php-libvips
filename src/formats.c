#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include <ctype.h>

#include "php.h"
#include "zend_enum.h"

#include "format_table.h"

zend_class_entry *php_vips_format_ce;
zend_class_entry *php_vips_crop_ce;
zend_class_entry *php_vips_size_ce;
zend_class_entry *php_vips_direction_ce;
zend_class_entry *php_vips_blend_mode_ce;

/*
 * Class names come from `vips -l foreign` (libvips 8.18). Blocking or unblocking a class also
 * covers its subclasses (File/Buffer/Source/Target variants), so one name per direction is enough.
 * Where the class was renamed between releases, both names are listed; operation_block_set() on
 * a name that does not exist is a harmless no-op.
 *
 *   jpeg  VipsForeignLoadJpeg   VipsForeignSaveJpeg
 *   png   VipsForeignLoadPng    VipsForeignSavePng    (libvips built with libspng: VipsForeignSaveSpng)
 *   gif   VipsForeignLoadNsgif  VipsForeignSaveCgif   (libvips < 8.12.? : VipsForeignLoadGif)
 *   webp  VipsForeignLoadWebp   VipsForeignSaveWebp
 *   avif  VipsForeignLoadHeif   VipsForeignSaveHeif   (the extension rejects non-AV1 HEIF itself)
 *   jxl   VipsForeignLoadJxl    VipsForeignSaveJxl    (flagged untrusted by libvips)
 */
const php_vips_format_info php_vips_formats[PHP_VIPS_FORMAT_COUNT] = {
	[PHP_VIPS_JPEG] = {"jpeg",
					   "Jpeg",
					   "jpegload",
					   "VipsForeignLoadJpeg",
					   "jpegsave_target",
					   {"VipsForeignLoadJpeg", "VipsForeignSaveJpeg", NULL, NULL},
					   false},
	[PHP_VIPS_PNG] = {"png",
					  "Png",
					  "pngload",
					  "VipsForeignLoadPng",
					  "pngsave_target",
					  {"VipsForeignLoadPng", "VipsForeignSavePng", "VipsForeignSaveSpng", NULL},
					  false},
	[PHP_VIPS_GIF] = {"gif",
					  "Gif",
					  "gifload",
					  "VipsForeignLoadNsgif",
					  "gifsave_target",
					  {"VipsForeignLoadNsgif", "VipsForeignLoadGif", "VipsForeignSaveCgif", NULL},
					  true},
	[PHP_VIPS_WEBP] = {"webp",
					   "Webp",
					   "webpload",
					   "VipsForeignLoadWebp",
					   "webpsave_target",
					   {"VipsForeignLoadWebp", "VipsForeignSaveWebp", NULL, NULL},
					   true},
	[PHP_VIPS_AVIF] = {"avif",
					   "Avif",
					   "heifload",
					   "VipsForeignLoadHeif",
					   "heifsave_target",
					   {"VipsForeignLoadHeif", "VipsForeignSaveHeif", NULL, NULL},
					   false},
	[PHP_VIPS_JXL] = {"jxl",
					  "Jxl",
					  "jxlload",
					  "VipsForeignLoadJxl",
					  "jxlsave_target",
					  {"VipsForeignLoadJxl", "VipsForeignSaveJxl", NULL, NULL},
					  false},
};

const char *php_vips_format_name(php_vips_format f)
{
	return php_vips_formats[f].name;
}

bool php_vips_format_from_name(const char *name, size_t len, php_vips_format *out)
{
	for (int i = 0; i < PHP_VIPS_FORMAT_COUNT; i++) {
		size_t format_len = strlen(php_vips_formats[i].name);
		size_t j = 0;

		if (format_len != len) {
			continue;
		}
		while (j < len && tolower((unsigned char)name[j]) == php_vips_formats[i].name[j]) {
			j++;
		}
		if (j == len) {
			*out = (php_vips_format)i;
			return true;
		}
	}
	return false;
}

/* The case name of an enum case object of ce, or NULL. */
static const char *php_vips_enum_case_name(zend_object *case_obj, zend_class_entry *ce)
{
	zval *name;

	if (case_obj == NULL || case_obj->ce != ce) {
		return NULL;
	}
	name = zend_enum_fetch_case_name(case_obj);
	return Z_TYPE_P(name) == IS_STRING ? Z_STRVAL_P(name) : NULL;
}

bool php_vips_format_from_enum(zend_object *case_obj, php_vips_format *out)
{
	const char *name = php_vips_enum_case_name(case_obj, php_vips_format_ce);

	for (int i = 0; name != NULL && i < PHP_VIPS_FORMAT_COUNT; i++) {
		if (strcmp(name, php_vips_formats[i].case_name) == 0) {
			*out = (php_vips_format)i;
			return true;
		}
	}
	return false;
}

zend_object *php_vips_format_to_enum(php_vips_format f)
{
	zend_object *obj = zend_enum_get_case_cstr(php_vips_format_ce, php_vips_formats[f].case_name);
	GC_ADDREF(obj);
	return obj;
}

bool php_vips_crop_from_enum(zend_object *case_obj, VipsInteresting *out)
{
	static const struct {
		const char *name;
		VipsInteresting value;
	} cases[] = {
		{"None", VIPS_INTERESTING_NONE},
		{"Centre", VIPS_INTERESTING_CENTRE},
		{"Attention", VIPS_INTERESTING_ATTENTION},
		{"Entropy", VIPS_INTERESTING_ENTROPY},
	};
	const char *name = php_vips_enum_case_name(case_obj, php_vips_crop_ce);

	for (size_t i = 0; name != NULL && i < sizeof(cases) / sizeof(cases[0]); i++) {
		if (strcmp(name, cases[i].name) == 0) {
			*out = cases[i].value;
			return true;
		}
	}
	return false;
}

bool php_vips_size_from_enum(zend_object *case_obj, VipsSize *out)
{
	static const struct {
		const char *name;
		VipsSize value;
	} cases[] = {
		{"Down", VIPS_SIZE_DOWN},
		{"Both", VIPS_SIZE_BOTH},
		{"Force", VIPS_SIZE_FORCE},
	};
	const char *name = php_vips_enum_case_name(case_obj, php_vips_size_ce);

	for (size_t i = 0; name != NULL && i < sizeof(cases) / sizeof(cases[0]); i++) {
		if (strcmp(name, cases[i].name) == 0) {
			*out = cases[i].value;
			return true;
		}
	}
	return false;
}

bool php_vips_direction_from_enum(zend_object *case_obj, php_vips_flip *out)
{
	static const struct {
		const char *name;
		php_vips_flip value;
	} cases[] = {
		{"Horizontal", PHP_VIPS_FLIP_HORIZONTAL},
		{"Vertical", PHP_VIPS_FLIP_VERTICAL},
		{"Both", PHP_VIPS_FLIP_BOTH},
	};
	const char *name = php_vips_enum_case_name(case_obj, php_vips_direction_ce);

	for (size_t i = 0; name != NULL && i < sizeof(cases) / sizeof(cases[0]); i++) {
		if (strcmp(name, cases[i].name) == 0) {
			*out = cases[i].value;
			return true;
		}
	}
	return false;
}

bool php_vips_blend_mode_from_enum(zend_object *case_obj, VipsBlendMode *out)
{
	static const struct {
		const char *name;
		VipsBlendMode value;
	} cases[] = {
		{"Over", VIPS_BLEND_MODE_OVER},
		{"Multiply", VIPS_BLEND_MODE_MULTIPLY},
		{"Screen", VIPS_BLEND_MODE_SCREEN},
		{"Overlay", VIPS_BLEND_MODE_OVERLAY},
	};
	const char *name = php_vips_enum_case_name(case_obj, php_vips_blend_mode_ce);

	for (size_t i = 0; name != NULL && i < sizeof(cases) / sizeof(cases[0]); i++) {
		if (strcmp(name, cases[i].name) == 0) {
			*out = cases[i].value;
			return true;
		}
	}
	return false;
}

bool php_vips_format_from_loader_name(const char *nickname, php_vips_format *out)
{
	if (nickname == NULL) {
		return false;
	}
	for (int i = 0; i < PHP_VIPS_FORMAT_COUNT; i++) {
		const php_vips_format_info *info = &php_vips_formats[i];
		if (strncmp(nickname, info->load_op, strlen(info->load_op)) == 0 ||
			strncmp(nickname, info->load_class, strlen(info->load_class)) == 0) {
			*out = (php_vips_format)i;
			return true;
		}
	}
	return false;
}

bool php_vips_format_from_loader(const char *nickname, VipsImage *header, php_vips_format *out)
{
	php_vips_format f;

	if (!php_vips_format_from_loader_name(nickname, &f)) {
		return false;
	}
	if (f == PHP_VIPS_AVIF) {
		const char *compression = NULL;
		if (header == NULL || vips_image_get_typeof(header, "heif-compression") == 0) {
			return false;
		}
		if (vips_image_get_string(header, "heif-compression", &compression) != 0) {
			vips_error_clear();
			return false;
		}
		if (strcmp(compression, "av1") != 0) {
			return false;
		}
	}
	*out = f;
	return true;
}

bool php_vips_format_can_animate(php_vips_format f)
{
	return php_vips_formats[f].animate;
}

const char *php_vips_format_save_operation(php_vips_format f)
{
	return php_vips_formats[f].save_op;
}

const char *php_vips_format_load_operation(php_vips_format f)
{
	return php_vips_formats[f].load_op;
}
