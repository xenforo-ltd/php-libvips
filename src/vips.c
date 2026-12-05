#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"
#include "php_ini.h"
#include "ext/standard/info.h"
#include "ext/spl/spl_exceptions.h"
#include "zend_enum.h"
#include "zend_exceptions.h"

#include "php_libvips.h"
#include "compat.h"
#include "../vips_arginfo.h"

ZEND_DECLARE_MODULE_GLOBALS(vips)

/* ---- Vips\Vips -------------------------------------------------------------------------- */

ZEND_METHOD(Vips_Vips, __construct)
{
}

ZEND_METHOD(Vips_Vips, version)
{
	ZEND_PARSE_PARAMETERS_NONE();

	if (!php_vips_check_process()) {
		RETURN_THROWS();
	}

	/* major.minor.micro only: vips_version_string() appends the build date on some releases
	 * (8.12: "8.12.1-Wed Feb  2 14:43:28 UTC 2022"). vips_version() needs no vips_init(). */
	RETURN_STR(zend_strpprintf(0, "%d.%d.%d", vips_version(0), vips_version(1), vips_version(2)));
}

static void php_vips_format_list(zval *return_value, bool save)
{
	if (!php_vips_ensure_init()) {
		RETURN_THROWS();
	}

	/* Allowed by this request's policy, and available: present in this libvips and not blocked in this
	 * process (php_vips_format_available_*() check php_vips_format_unblocked_*() first). */
	array_init(return_value);
	for (int i = 0; i < PHP_VIPS_FORMAT_COUNT; i++) {
		php_vips_format f = (php_vips_format)i;
		bool ok = save ? (php_vips_format_allowed_save(f) && php_vips_format_available_save(f))
					   : (php_vips_format_allowed_load(f) && php_vips_format_available_load(f));
		if (ok) {
			add_next_index_object(return_value, php_vips_format_to_enum(f));
		}
	}
}

ZEND_METHOD(Vips_Vips, loadableFormats)
{
	ZEND_PARSE_PARAMETERS_NONE();
	php_vips_format_list(return_value, false);
}

ZEND_METHOD(Vips_Vips, savableFormats)
{
	ZEND_PARSE_PARAMETERS_NONE();
	php_vips_format_list(return_value, true);
}

ZEND_METHOD(Vips_Vips, memoryStats)
{
	ZEND_PARSE_PARAMETERS_NONE();

	if (!php_vips_ensure_init()) {
		RETURN_THROWS();
	}

	array_init(return_value);
	add_assoc_long(return_value, "memory", (zend_long)vips_tracked_get_mem());
	add_assoc_long(return_value, "memoryHighwater", (zend_long)vips_tracked_get_mem_highwater());
	add_assoc_long(return_value, "allocations", (zend_long)vips_tracked_get_allocs());
	add_assoc_long(return_value, "files", (zend_long)vips_tracked_get_files());
}

/* ---- module ----------------------------------------------------------------------------- */

/* Written out instead of PHP_GINIT_FUNCTION: that macro names its parameter vips_globals,
 * which shadows the global under NTS (-Wshadow). */
static void php_vips_globals_ctor(void *globals)
{
#if defined(COMPILE_DL_LIBVIPS) && defined(ZTS)
	ZEND_TSRMLS_CACHE_UPDATE();
#endif
	*(zend_vips_globals *)globals = (zend_vips_globals){0};
}

static PHP_MINIT_FUNCTION(vips)
{
	php_vips_register_ini(module_number, type);

	php_vips_format_ce = register_class_Vips_Format();
	php_vips_crop_ce = register_class_Vips_Crop();
	php_vips_size_ce = register_class_Vips_Size();
	php_vips_direction_ce = register_class_Vips_Direction();
	php_vips_blend_mode_ce = register_class_Vips_BlendMode();
	php_vips_image_ce = register_class_Vips_Image();
	php_vips_image_register_handlers();
	register_class_Vips_Vips();

	php_vips_exception_ce = register_class_Vips_Exception(spl_ce_RuntimeException);
	php_vips_unsupported_format_exception_ce =
		register_class_Vips_UnsupportedFormatException(php_vips_exception_ce);
	php_vips_limit_exceeded_exception_ce = register_class_Vips_LimitExceededException(php_vips_exception_ce);
	php_vips_decode_exception_ce = register_class_Vips_DecodeException(php_vips_exception_ce);
	php_vips_encode_exception_ce = register_class_Vips_EncodeException(php_vips_exception_ce);
	php_vips_timeout_exception_ce = register_class_Vips_TimeoutException(php_vips_exception_ce);
	return SUCCESS;
}

static PHP_MSHUTDOWN_FUNCTION(vips)
{
	UNREGISTER_INI_ENTRIES();

	php_vips_runtime_shutdown();
	php_vips_env_snapshot_free();
	return SUCCESS;
}

static PHP_RINIT_FUNCTION(vips)
{
#if defined(COMPILE_DL_LIBVIPS) && defined(ZTS)
	ZEND_TSRMLS_CACHE_UPDATE();
#endif
	/* Once per process: the first request start is before any PHP code of the process has run, and
	 * after FPM has applied the pool's env[...] settings in the worker. */
	php_vips_env_snapshot(php_vips_runtime_started());
	return SUCCESS;
}

static PHP_RSHUTDOWN_FUNCTION(vips)
{
	if (php_vips_runtime_started() && php_vips_process_is_owner()) {
		vips_error_clear();
	}
	return SUCCESS;
}

static PHP_MINFO_FUNCTION(vips)
{
	php_info_print_table_start();
	php_info_print_table_header(2, "libvips support", "enabled");
	php_info_print_table_row(2, "Extension version", PHP_VIPS_VERSION);
	php_info_print_table_row(2, "libvips (compiled)", VIPS_VERSION);
	bool owner = php_vips_process_is_owner();

	if (owner) {
		const char *orc_disabled = php_vips_orc_disabled_reason();
		char orc_row[64];

		php_info_print_table_row(2, "libvips (runtime)", vips_version_string());
		/* orc's JIT writes code to a temp file another process of the same user can write to. */
		if (orc_disabled != NULL) {
			snprintf(orc_row, sizeof(orc_row), "disabled (%s)", orc_disabled);
		}
		php_info_print_table_row(2, "SIMD JIT (orc)", orc_disabled != NULL ? orc_row : "not used");
	}
	/* What libvips took from the startup environment and the INI settings, once it has started in
	 * this process. */
	if (php_vips_runtime_ready()) {
		char value[32];

		snprintf(value, sizeof(value), "%d", vips_concurrency_get());
		php_info_print_table_row(2, "libvips concurrency", value);
		snprintf(value, sizeof(value), "%" G_GUINT64_FORMAT, vips_get_disc_threshold());
		php_info_print_table_row(2, "libvips disc threshold", value);
		snprintf(value, sizeof(value), "%d", (int)VIPS_MAX_COORD);
		php_info_print_table_row(2, "libvips max coordinate", value);
		/* One row per format whose loader libvips flags as untrusted, plus avif and jxl always. */
		for (int i = 0; i < PHP_VIPS_FORMAT_COUNT; i++) {
			php_vips_format f = (php_vips_format)i;
			char name[48];

			if (!php_vips_format_loader_untrusted(f) && f != PHP_VIPS_AVIF && f != PHP_VIPS_JXL) {
				continue;
			}
			snprintf(name, sizeof(name), "%s input (%s)",
					 f == PHP_VIPS_AVIF	 ? "AVIF"
					 : f == PHP_VIPS_JXL ? "JXL"
										 : php_vips_format_name(f),
					 php_vips_format_load_operation(f));
			php_info_print_table_row(
				2, name,
				!php_vips_format_loader_untrusted(f) ? "trusted by libvips"
				: php_vips_format_loader_refused(f)
					? "flagged untrusted by libvips: refused (see libvips.allow_untrusted_loaders)"
					: "flagged untrusted by libvips: allowed by libvips.allow_untrusted_loaders");
		}
	} else {
		php_info_print_table_row(2, "libvips state", "not started in this process");
	}
	php_info_print_table_end();

	DISPLAY_INI_ENTRIES();
}

zend_module_entry libvips_module_entry = {STANDARD_MODULE_HEADER,
										  "libvips",
										  NULL,
										  PHP_MINIT(vips),
										  PHP_MSHUTDOWN(vips),
										  PHP_RINIT(vips),
										  PHP_RSHUTDOWN(vips),
										  PHP_MINFO(vips),
										  PHP_VIPS_VERSION,
										  PHP_MODULE_GLOBALS(vips),
										  php_vips_globals_ctor,
										  NULL,
										  NULL,
										  STANDARD_MODULE_PROPERTIES_EX};

#ifdef COMPILE_DL_LIBVIPS
#ifdef ZTS
ZEND_TSRMLS_CACHE_DEFINE()
#endif
ZEND_DLEXPORT zend_module_entry *get_module(void);
ZEND_GET_MODULE(libvips)
#endif
