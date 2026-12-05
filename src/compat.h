#ifndef PHP_VIPS_COMPAT_H
#define PHP_VIPS_COMPAT_H

#include <vips/vips.h>
/* Not included by vips.h. vips_vector_set_enabled() and, from 8.15, vips_vector_get_builtin_targets(). */
#include <vips/vector.h>
#include "php.h"

/* Version-dependent shims live here. libvips floor is 8.12. */

/* 8.12 added the fail_on load option (VipsFailOn) that src/image_load.c passes to every loader; older
 * releases only have the boolean "fail". config.m4 already requires 8.12. */
#if defined(VIPS_MAJOR_VERSION) &&                                                                           \
	(VIPS_MAJOR_VERSION < 8 || (VIPS_MAJOR_VERSION == 8 && VIPS_MINOR_VERSION < 12))
#error "php-libvips needs libvips 8.12 or later"
#endif

/* vips_block_untrusted_set() and vips_operation_block_set() exist from libvips 8.13. They are
 * defence in depth: the extension's own format allowlist is the primary control. */
#if VIPS_MAJOR_VERSION > 8 || (VIPS_MAJOR_VERSION == 8 && VIPS_MINOR_VERSION >= 13)
#define PHP_VIPS_HAVE_BLOCK_API 1
#define php_vips_block_untrusted(state) vips_block_untrusted_set(state)
#define php_vips_operation_block(name, state) vips_operation_block_set((name), (state))
#else
#define PHP_VIPS_HAVE_BLOCK_API 0
#define php_vips_block_untrusted(state) ((void)(state))
#define php_vips_operation_block(name, state) ((void)(name), (void)(state))
#endif

/* vips_thumbnail_*() have a fail_on option from libvips 8.13. Before that the loader's fail_on goes
 * only through the thumbnail's option_string (which the extension always sets as well). */
#if VIPS_MAJOR_VERSION > 8 || (VIPS_MAJOR_VERSION == 8 && VIPS_MINOR_VERSION >= 13)
#define PHP_VIPS_HAVE_THUMBNAIL_FAIL_ON 1
#else
#define PHP_VIPS_HAVE_THUMBNAIL_FAIL_ON 0
#endif

/* jxlsave's effort starts at 3 before libvips 8.15, which added the two fastest levels, 1 and 2. The
 * extension accepts 1 to 9 everywhere and raises lower values to the minimum the library has. */
#if VIPS_MAJOR_VERSION > 8 || (VIPS_MAJOR_VERSION == 8 && VIPS_MINOR_VERSION >= 15)
#define PHP_VIPS_JXL_EFFORT_MIN 1
#else
#define PHP_VIPS_JXL_EFFORT_MIN 3
#endif

/* libvips 8.14.0 to 8.15.1: arrayjoin, which joins the frames of every per-frame operation, answers a
 * request inside one input by forwarding a pointer into a region it then frees (libvips#3835, fixed
 * in 8.15.2). Over an image libvips mapped from one of its disc temp files, freeing the region unmaps
 * the window under the reader: a crop of an animation whose decoded frames exceed the disc
 * threshold (VIPS_DISC_THRESHOLD, 100 MB by default) crashes the process. There the extension asks
 * the loader to decode animations into memory instead (the loader's "memory" option). */
#if VIPS_MAJOR_VERSION == 8 &&                                                                               \
	(VIPS_MINOR_VERSION == 14 || (VIPS_MINOR_VERSION == 15 && VIPS_MICRO_VERSION < 2))
#define PHP_VIPS_ANIMATION_DISC_TEMP_UNSAFE 1
#else
#define PHP_VIPS_ANIMATION_DISC_TEMP_UNSAFE 0
#endif

/* libvips before 8.15 runs its SIMD paths through orc, which compiles them at run time into a file it
 * creates in $XDG_RUNTIME_DIR, $HOME, $TMPDIR or /tmp (orcexec.XXXXXX) and maps twice, writable and
 * executable. Another process of the same user (another tenant's request) can open that file and write
 * code into it while the worker runs it.
 * From 8.15 libvips uses highway, which needs no JIT, but falls back to orc when it is built without
 * highway. src/runtime.c (php_vips_orc_disabled_reason()) decides at run time, from the libvips in the
 * process; this says only which headers the extension was built against: before 8.15 they lack
 * vips_vector_get_builtin_targets(), which is then looked up at run time. */
#if VIPS_MAJOR_VERSION == 8 && VIPS_MINOR_VERSION < 15
#define PHP_VIPS_DISABLE_ORC 1
#else
#define PHP_VIPS_DISABLE_ORC 0
#endif

/* The address of the process's environ: the variable libc's getenv() reads (src/env.c swaps it while
 * libvips initialises). On macOS a shared library cannot link against environ; _NSGetEnviron() gives
 * the address of the one libc uses. Elsewhere the extension's own reference to environ can name another
 * variable. PHP 8.1 to 8.4 load extensions with RTLD_DEEPBIND wherever the platform has it (glibc; not
 * in sanitizer builds; zend_portability.h), and 8.5 when its run-time zend_dl_use_deepbind flag is set:
 * that binds the reference to libc's definition. But an executable built without -fPIE that uses
 * environ (x86-64, aarch64) has a copy of it, which libc then uses instead. The global scope (the
 * executable's handle) finds the one in use. glibc's and musl's getenv() read __environ, of which
 * environ is only an alias: a library that defines environ alone would be found first under that
 * name, so __environ is looked up first. */
#ifdef __APPLE__
#include <crt_externs.h>
static inline char ***php_vips_environ_resolve(void)
{
	return _NSGetEnviron();
}
#else
#include <dlfcn.h>
extern char **environ;
static inline char ***php_vips_environ_resolve(void)
{
	void *self = dlopen(NULL, RTLD_LAZY);
	char ***location = NULL;

	if (self != NULL) {
#if defined(__GLIBC__) || defined(__linux__)
		location = (char ***)dlsym(self, "__environ");
#endif
		if (location == NULL) {
			location = (char ***)dlsym(self, "environ");
		}
		dlclose(self);
	}
	return location != NULL ? location : &environ;
}
#endif

/* writeToFile() gives an atomic replacement the access ACL of the file it replaces
 * (src/atomic_output.c). macOS keeps extended ACLs, read and set through <sys/acl.h>. Linux keeps POSIX
 * access ACLs in the system.posix_acl_access extended attribute, copied whole with fgetxattr() and
 * fsetxattr(). Elsewhere the replacement gets the mode only. config.m4 checks for the headers. */
#if defined(__APPLE__) && defined(HAVE_SYS_ACL_H)
#define PHP_VIPS_ACL_EXTENDED 1
#define PHP_VIPS_ACL_XATTR 0
#elif defined(__linux__) && defined(HAVE_SYS_XATTR_H)
#define PHP_VIPS_ACL_EXTENDED 0
#define PHP_VIPS_ACL_XATTR 1
#else
#define PHP_VIPS_ACL_EXTENDED 0
#define PHP_VIPS_ACL_XATTR 0
#endif

/* gen_stub.php (8.5) emits zend_register_internal_class_with_flags(), added in PHP 8.4. */
#if PHP_VERSION_ID < 80400
static inline zend_class_entry *php_vips_register_class_with_flags(zend_class_entry *ce,
																   zend_class_entry *parent, uint32_t flags)
{
	zend_class_entry *registered = zend_register_internal_class_ex(ce, parent);
	registered->ce_flags |= flags;
	return registered;
}
#define zend_register_internal_class_with_flags(ce, parent, flags)                                           \
	php_vips_register_class_with_flags((ce), (parent), (flags))
#endif

/* php_random_bytes() (the CSPRNG) moved from ext/standard to ext/random in PHP 8.2, and into its own
 * header in 8.4. Its signature is the same in all of them. */
#if PHP_VERSION_ID >= 80400
#include "ext/random/php_random_csprng.h"
#elif PHP_VERSION_ID >= 80200
#include "ext/random/php_random.h"
#else
#include "ext/standard/php_random.h"
#endif

#endif /* PHP_VIPS_COMPAT_H */
