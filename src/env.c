#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#ifdef PHP_VIPS_TEST_TRACE_MARKER
#include <limits.h>
#endif
#include <stdlib.h>
#include <string.h>
#include <unistd.h>

#include "php.h"
#include "zend_exceptions.h"

#include "php_libvips.h"
#include "compat.h"

/*
 * The process environment as libvips and its codecs see it.
 *
 * libvips starts lazily, on the first method call in a process, and it, GLib, the codecs and every
 * library they load while starting (libvips' modules pull in ImageMagick and so libgomp, for one) read
 * their configuration from the environment: where to load modules and plugins from (VIPSHOME, libheif's
 * LIBHEIF_PLUGIN_PATH, libgomp's ACC_PROFLIB), thread counts, limits. PHP code can change the
 * environment first with putenv(), so without this file a tenant could make one of them dlopen() a
 * library of their choosing, or loosen its limits. No list of names
 * can be complete, so the whole environment is pinned. Some variables are read again on every
 * operation (TMPDIR for each temp file, LIBHEIF_SECURITY_LIMITS for each AVIF decode), where no
 * snapshot taken at startup can help: those are guarded.
 *
 * So:
 * - php_vips_env_snapshot() copies the whole environment (every NAME=value string) in the first RINIT
 *   of the process, before any PHP code has run. Not in MINIT: FPM applies a pool's env[...] (and
 *   clear_env) in the worker, after the fork from the master that ran MINIT. opcache.preload runs a
 *   request (RINIT included) in the FPM master before the fork, so the snapshot records the process id
 *   and is taken again at the first RINIT of a forked process, as long as libvips has not started
 *   (src/runtime.c refuses to start it during preload).
 * - php_vips_env_install() and php_vips_env_restore() bracket libvips' one-time initialisation: environ
 *   is pointed at an array of the snapshot's strings, libvips starts and every lazily cached read is
 *   forced (src/runtime.c), then the request's own array comes back, so PHP code sees the environment
 *   it set.
 * - php_vips_env_guard(), at the start of every method, refuses to run libvips while a variable read
 *   per operation (or cached on first use, later) differs from the snapshot. It needs no allocation.
 *
 * Every access to the environment here holds PHP's environment lock, which PHP's own getenv() and
 * putenv() take too. Under ZTS, a putenv() by another thread after the guard has passed, during an
 * operation, is not caught: ZTS builds are tested but not hardened for untrusted code.
 *
 * Sources of the guard list: libvips 8.12.2 and 8.18.8 (iofuncs/util.c, image.c), libheif 1.21 and
 * 1.23 (init.cc, context.cc), GLib 2.72 and 2.90 (gmessages.c), gettext, glibc iconv, libjpeg-turbo 2.1
 * and 3.1 (jmemmgr.c, simd/x86_64 and simd/arm/aarch64 jsimd.c), rayon-core 1.13, Rust std and
 * libsysprof-capture (GLib 2.88).
 */
/* Read per operation, or first read after startup: guarded on every call. */
static const char *const env_vars[] = {
	/* libheif reads it in heif_init(), during initialisation, but when that first heif_init() fails (a
	 * plugin directory holding a file that is not a plugin), libheif does not count it as initialised
	 * and runs heif_init() again at the next context or codec lookup, reading the environment again. */
	"LIBHEIF_PLUGIN_PATH",
	/* Read on every operation. libvips reads only TMPDIR on POSIX systems (util.c, vips__temp_dir());
	 * TMP and TEMP are GetTempPathW()'s, on Windows only. */
	"TMPDIR",
	"LIBHEIF_SECURITY_LIMITS",
	"VIPS_PROGRESS",
	"IM_PROGRESS",
	"JPEGMEM",
	/* gettext's locale lookup for libvips' and GLib's messages: a name with "../" in it leaves the
	 * catalogue directory. libvips' own catalogue is disabled anyway (src/runtime.c); GLib's is not. */
	"LANGUAGE",
	"LC_ALL",
	"LC_MESSAGES",
	"LANG",
	/* libvips 8.12's vips_verror_system() converts strerror() text with g_locale_to_utf8(), which calls
	 * iconv when the locale's charset (GLib takes CHARSET first) is not UTF-8; glibc loads its converter
	 * modules from GCONV_PATH, read at the first conversion that needs one. */
	"GCONV_PATH",
	"CHARSET",
	/* libjpeg-turbo's SIMD choice: read once per thread, at the thread's first JPEG operation, and kept
	 * for the thread's life, across later requests in the worker (x86-64 and AArch64 names). */
	"JSIMD_FORCENONE",
	"JSIMD_FORCESSE2",
	"JSIMD_FORCEAVX2",
	"JSIMD_FORCENEON",
	"JSIMD_FASTLD3",
	"JSIMD_FASTST3",
	"JSIMD_NOHUFFENC",
	/* libvips' SIMD switches, read in vips_init() only (vector.c/.cpp). The extension turns SIMD off
	 * where libvips would use orc's JIT (compat.h); guarding the switches keeps PHP code from even
	 * appearing to turn it back on. Defence in depth. */
	"VIPS_VECTOR",
	"VIPS_NOVECTOR",
	"IM_NOVECTOR",
	/* libimagequant 4 (Rust; GIF, and PNG with a palette) quantises on a rayon thread pool made at its
	 * first use, when rayon reads its thread count (3000 made 3,011 threads) and Rust's std the stack
	 * size of the threads it spawns (an impossible one made rayon panic, which aborts the worker). The
	 * pool is made, and sized, during initialisation (src/format_policy.c, src/runtime.c); the guard
	 * keeps PHP code from changing them for a pool made later (when that warm-up failed, or no GIF or
	 * palette PNG saver is enabled). */
	"RAYON_NUM_THREADS",
	"RAYON_RS_NUM_CPUS",
	"RUST_MIN_STACK",
	/* GLib built with sysprof (Debian 13, Ubuntu 26.04, libvips' own images): read in each thread's first
	 * g_thread_new(), and not cached while unset, so libvips' worker threads read it at request time. A
	 * tenant's value hung the worker. Nothing can pin it: the guard is the only control. */
	"SYSPROF_CONTROL_FD",
};

#define PHP_VIPS_ENV_COUNT G_N_ELEMENTS(env_vars)

/* The environment at the first RINIT of this process: a NULL-terminated array of persistent copies of
 * every string, and, for the guard, the value of each guarded variable in it (pointing into those
 * strings; NULL for unset). Written under the lock: once, or again after a fork (snapshot_pid). */
static char **snapshot_env;
static const char *snapshot[PHP_VIPS_ENV_COUNT];
static gint snapshot_taken = 0;
static bool snapshot_ok;
static pid_t snapshot_pid = 0;

/* The address of the environ libc reads (php_vips_environ_resolve()), found at the first RINIT. */
static char ***environ_location;
#define PHP_VIPS_ENVIRON (*environ_location)

/* The array installed for initialisation, and the copy of the request's entries that
 * php_vips_env_restore() may have had to put in place of the request's own array (see there). Kept
 * until MSHUTDOWN: a thread outside PHP (a library's, calling getenv() without PHP's lock) may still
 * be walking the installed array after the restore. Freed then unless environ still points there. */
static char **installed_array;
static char **restored_copy;

/* Put last in the installed array, and checked through getenv() right after the swap: proof that
 * the swap reached the environment libc reads. Name and value are random per installation, so no
 * variable of the startup environment or of PHP code can already have that name (getenv() would find
 * it first, and initialisation would be refused); removed again before any library runs.
 * "PHP_VIPS_ENV_SENTINEL_<16 hex>=<32 hex>". */
#define PHP_VIPS_ENV_SENTINEL_PREFIX "PHP_VIPS_ENV_SENTINEL_"
#define PHP_VIPS_ENV_SENTINEL_NAME_HEX 16
#define PHP_VIPS_ENV_SENTINEL_VALUE_HEX 32
#define PHP_VIPS_ENV_SENTINEL_NAME_LEN                                                                       \
	(sizeof(PHP_VIPS_ENV_SENTINEL_PREFIX) - 1 + PHP_VIPS_ENV_SENTINEL_NAME_HEX)
static char sentinel_name[PHP_VIPS_ENV_SENTINEL_NAME_LEN + 1];
static char sentinel_entry[PHP_VIPS_ENV_SENTINEL_NAME_LEN + 1 + PHP_VIPS_ENV_SENTINEL_VALUE_HEX + 1];

struct php_vips_env_saved {
	/* The array environ pointed at before the swap. It belongs to libc, or to the SAPI. */
	char **previous;
	/* Its entries (the same string pointers), in an array of our own: put in place instead of previous
	 * when libc replaced the array during initialisation and may have freed previous. NULL when
	 * previous is NULL. */
	char **previous_copy;
	/* The array installed: the snapshot's strings (and, until it is checked, the sentinel). */
	char **installed;
};

/* The value of name in env (as getenv() would find it: the first entry), or NULL. */
static const char *php_vips_env_lookup(char **env, const char *name)
{
	size_t len = strlen(name);

	for (; env != NULL && *env != NULL; env++) {
		if (strncmp(*env, name, len) == 0 && (*env)[len] == '=') {
			return *env + len + 1;
		}
	}
	return NULL;
}

/* A new NULL-terminated array holding env's string pointers (not copies of the strings), or NULL. */
static char **php_vips_env_array_dup(char **env)
{
	size_t count = 0;
	char **copy;

	while (env != NULL && env[count] != NULL) {
		count++;
	}
	copy = (char **)calloc(count + 1, sizeof(*copy));
	for (size_t i = 0; copy != NULL && i < count; i++) {
		copy[i] = env[i];
	}
	return copy;
}

#ifdef __APPLE__
/* Sets name unless it already has that value. Caller holds the lock. */
static bool php_vips_env_put(const char *name, const char *value)
{
	if (g_strcmp0(getenv(name), value) == 0) {
		return true;
	}
	return setenv(name, value, 1) == 0;
}

/* On macOS, gettext (libintl, used by GLib and libvips for message catalogues) finds the locale by asking
 * CoreFoundation preferences when LANG is unset, and that lookup crashes (SIGSEGV in libdispatch/XPC) in
 * a process forked from one that has loaded CoreFoundation. FPM does exactly that: a pool with the default
 * clear_env = yes gives its workers an empty environment, so the first libvips call in a worker died.
 * A LANG of "C" makes libintl skip the lookup and changes nothing else (no setlocale() call is made, and
 * LC_ALL / LC_MESSAGES / LANGUAGE still take precedence in gettext). A non-empty LANG is left alone, and
 * the change stays after initialisation, since gettext reads LANG for every message.
 * Called with the environment lock held, before the snapshot is taken, so the snapshot (the array
 * installed for initialisation, and the guard, which covers LANG) includes it. */
static bool php_vips_ensure_lang(void)
{
	const char *lang = getenv("LANG");

	return (lang != NULL && *lang != '\0') || php_vips_env_put("LANG", "C");
}
#endif

static void php_vips_env_snapshot_clear(void)
{
	if (snapshot_env != NULL) {
		for (char **entry = snapshot_env; *entry != NULL; entry++) {
			free(*entry);
		}
		free((void *)snapshot_env);
		snapshot_env = NULL;
	}
	for (size_t i = 0; i < PHP_VIPS_ENV_COUNT; i++) {
		snapshot[i] = NULL;
	}
}

/* Copies the whole environment into snapshot_env. Caller holds the lock. */
static bool php_vips_env_snapshot_copy(void)
{
	char **env = PHP_VIPS_ENVIRON;
	size_t count = 0;

	while (env != NULL && env[count] != NULL) {
		count++;
	}
	/* calloc: on failure part-way, the array is still NULL-terminated for php_vips_env_snapshot_clear(). */
	snapshot_env = (char **)calloc(count + 1, sizeof(*snapshot_env));
	if (snapshot_env == NULL) {
		return false;
	}
	for (size_t i = 0; i < count; i++) {
		snapshot_env[i] = strdup(env[i]);
		if (snapshot_env[i] == NULL) {
			return false;
		}
	}
	for (size_t i = 0; i < PHP_VIPS_ENV_COUNT; i++) {
		snapshot[i] = php_vips_env_lookup(snapshot_env, env_vars[i]);
	}
	return true;
}

void php_vips_env_snapshot(bool libvips_started)
{
	pid_t pid = getpid();

	/* Taken in this process, or inherited from a parent that had already started libvips (its
	 * settings are in force here too, so the guard keeps comparing with the values they came from). */
	if (g_atomic_int_get(&snapshot_taken) && (snapshot_pid == pid || libvips_started)) {
		return;
	}
	bool failed = false;

	/* Outside the lock: dlopen() takes the loader's. */
	if (g_atomic_pointer_get(&environ_location) == NULL) {
		g_atomic_pointer_set(&environ_location, php_vips_environ_resolve());
	}
	tsrm_env_lock();
	if (!g_atomic_int_get(&snapshot_taken) || (snapshot_pid != pid && !libvips_started)) {
#ifdef __APPLE__
		failed = !php_vips_ensure_lang();
#endif
		php_vips_env_snapshot_clear();
		failed = failed || !php_vips_env_snapshot_copy();
		snapshot_ok = !failed;
		snapshot_pid = pid;
		g_atomic_int_set(&snapshot_taken, 1);
	}
	tsrm_env_unlock();
	if (failed) {
		php_log_err("php-libvips: unable to record the startup environment; refusing to use libvips");
	}
}

void php_vips_env_snapshot_free(void)
{
	/* MSHUTDOWN: no request, and no other PHP thread, can be running. libc never frees or reallocates
	 * an array it did not allocate itself, so ours can go unless environ still points at one. */
	if (environ_location != NULL) {
		if (installed_array != NULL && PHP_VIPS_ENVIRON != installed_array) {
			free((void *)installed_array);
			installed_array = NULL;
		}
		if (restored_copy != NULL && PHP_VIPS_ENVIRON != restored_copy) {
			free((void *)restored_copy);
			restored_copy = NULL;
		}
	}
	php_vips_env_snapshot_clear();
	g_atomic_int_set(&snapshot_taken, 0);
}

static void php_vips_env_saved_free(php_vips_env_saved *saved)
{
	free((void *)saved->installed);
	free((void *)saved->previous_copy);
	free(saved);
}

/* Writes a new random name into sentinel_name, and that name with a random value into sentinel_entry. */
static bool php_vips_env_sentinel_new(void)
{
	unsigned char bytes[(PHP_VIPS_ENV_SENTINEL_NAME_HEX + PHP_VIPS_ENV_SENTINEL_VALUE_HEX) / 2];
	char hex[sizeof(bytes) * 2 + 1];

	if (php_random_bytes(bytes, sizeof(bytes), false) != SUCCESS) {
		return false;
	}
	for (size_t i = 0; i < sizeof(bytes); i++) {
		snprintf(hex + 2 * i, 3, "%02x", bytes[i]);
	}
	snprintf(sentinel_name, sizeof(sentinel_name), "%s%.*s", PHP_VIPS_ENV_SENTINEL_PREFIX,
			 PHP_VIPS_ENV_SENTINEL_NAME_HEX, hex);
	snprintf(sentinel_entry, sizeof(sentinel_entry), "%s=%s", sentinel_name,
			 hex + PHP_VIPS_ENV_SENTINEL_NAME_HEX);
	return true;
}

#ifdef PHP_VIPS_TEST_TRACE_MARKER
static int trace_fd = -1;
static bool trace_post_restore;
static const char trace_installed[] = "PHP_VIPS_ENV_INSTALLED\n";
static const char trace_restored[] = "PHP_VIPS_ENV_RESTORED\n";

static void php_vips_env_trace_setup(void)
{
	const char *trace = getenv("GETENV_TRACE_FD");
	char *end;
	long fd;

	if (trace != NULL) {
		fd = strtol(trace, &end, 10);
		if (end != trace && *end == '\0' && fd >= 0 && fd <= INT_MAX) {
			trace_fd = (int)fd;
			trace_post_restore = g_strcmp0(getenv("PHP_VIPS_TEST_TRACE_POST_RESTORE"), "1") == 0;
		}
	}
}

static void php_vips_env_trace_write(const char *marker, size_t size)
{
	if (trace_fd >= 0) {
		ssize_t written = write(trace_fd, marker, size);
		(void)written;
	}
}
#endif

php_vips_env_saved *php_vips_env_install(const char *override, const char **error)
{
	php_vips_env_saved *saved = calloc(1, sizeof(*saved));
	char ***location = environ_location;
	size_t count = 0;
	size_t used = 0;
	size_t override_name = override != NULL ? (size_t)(strchr(override, '=') - override) : 0;
	const char *seen;

	*error = "Unable to install the libvips startup environment: out of memory";
	if (saved == NULL) {
		return NULL;
	}
	/* Build both arrays before changing anything. No Zend bailout while holding the lock. */
	while (snapshot_env != NULL && snapshot_env[count] != NULL) {
		count++;
	}
	/* The snapshot's entries, less any of override's name, then override, the sentinel and NULL. */
	saved->installed = (char **)calloc(count + 3, sizeof(*saved->installed));
	if (saved->installed != NULL) {
		for (size_t i = 0; i < count; i++) {
			if (override == NULL || strncmp(snapshot_env[i], override, override_name + 1) != 0) {
				saved->installed[used++] = snapshot_env[i];
			}
		}
		if (override != NULL) {
			/* A string literal: nothing writes into an environment string, and libc never frees one. */
			saved->installed[used++] = (char *) override;
		}
	}
	saved->previous = *location;
	if (saved->previous != NULL) {
		saved->previous_copy = php_vips_env_array_dup(saved->previous);
	}
#ifdef PHP_VIPS_TEST_ENV_INSTALL_FAILURE
	/* VIPS_CONCURRENCY=2 at startup: an allocation fails. PHP_VIPS_TEST_ENV_MISSED=1: the swap misses
	 * the environ libc reads. */
	static char **decoy;
	if (g_strcmp0(php_vips_env_lookup(snapshot_env, "VIPS_CONCURRENCY"), "2") == 0) {
		free((void *)saved->installed);
		saved->installed = NULL;
	} else if (g_strcmp0(php_vips_env_lookup(snapshot_env, "PHP_VIPS_TEST_ENV_MISSED"), "1") == 0) {
		location = &decoy;
		saved->previous = decoy;
	}
#endif
	if (saved->installed == NULL || (saved->previous != NULL && saved->previous_copy == NULL)) {
		php_vips_env_saved_free(saved);
		return NULL;
	}
	if (!php_vips_env_sentinel_new()) {
		php_vips_env_saved_free(saved);
		*error = "Unable to install the libvips startup environment: no random bytes for its sentinel";
		return NULL;
	}
	saved->installed[used] = sentinel_entry;
#ifdef PHP_VIPS_TEST_TRACE_MARKER
	php_vips_env_trace_setup();
#endif
	*location = saved->installed;
#ifdef PHP_VIPS_TEST_TRACE_MARKER
	php_vips_env_trace_write(trace_installed, sizeof(trace_installed) - 1);
#endif

	/* Fail closed: unless libc's getenv() now reads the installed array, libraries would start under
	 * the request's environment. */
	seen = getenv(sentinel_name);
	if (seen == NULL || strcmp(seen, sentinel_entry + PHP_VIPS_ENV_SENTINEL_NAME_LEN + 1) != 0) {
#ifdef PHP_VIPS_TEST_TRACE_MARKER
		php_vips_env_trace_write(trace_restored, sizeof(trace_restored) - 1);
#endif
		*location = saved->previous;
		/* Not freed: should the swap have reached libc after all (the sentinel shadowed, say), a thread
		 * outside PHP may still be walking it. Kept until MSHUTDOWN, as after a successful
		 * initialisation (php_vips_env_snapshot_free()). Initialisation is not tried again. */
		installed_array = saved->installed;
		saved->installed = NULL;
		php_vips_env_saved_free(saved);
		*error = "Unable to install the libvips startup environment: the environment libc reads did not "
				 "change";
		return NULL;
	}
	saved->installed[used] = NULL;
	return saved;
}

void php_vips_env_restore(php_vips_env_saved *saved)
{
#ifdef PHP_VIPS_TEST_TRACE_MARKER
	php_vips_env_trace_write(trace_restored, sizeof(trace_restored) - 1);
#endif
	/* What was set during initialisation (libvips' VIPSHOME, the prefix it guessed, and
	 * G_MESSAGES_DEBUG; the extension's RAYON_NUM_THREADS and VIPS_MIN_STACK_SIZE, src/runtime.c) went
	 * into the installed array, or libc's copy of it, and is dropped with it; the strings belong to libc,
	 * which tracks or deliberately keeps the strings setenv() allocates. Only the arrays and the
	 * snapshot's strings are ours. */
	if (PHP_VIPS_ENVIRON == saved->installed) {
		/* libc kept the installed array (VIPSHOME and RAYON_NUM_THREADS were already there, and only
		 * replaced, say): the request's own array comes back, exactly as it was. */
		PHP_VIPS_ENVIRON = saved->previous;
	} else {
		/* setenv() of a name the installed array lacked (libvips sets VIPSHOME when it was unset, the
		 * extension RAYON_NUM_THREADS) made
		 * libc put a new array in environ. glibc builds it in the last array it allocated, reallocated
		 * or reused in place (seen with 2.35, 2.39 and 2.43), and musl frees that one: if the request's
		 * putenv() had grown the environment, that array was the request's, now freed or overwritten. Install
		 * the copy of its entries instead: the same strings, in the same order, so getenv(), putenv() and
		 * PHP's own restoration at the end of the request see the same environment. libc never frees an array
		 * it did not allocate, so the copy stays valid until libc replaces it. The array libc set up in the
		 * window stays libc's. */
		PHP_VIPS_ENVIRON = saved->previous_copy;
		restored_copy = saved->previous_copy;
		saved->previous_copy = NULL;
	}
#ifdef PHP_VIPS_TEST_TRACE_MARKER
	if (trace_post_restore) {
		const char *value = getenv("PHP_VIPS_POST_RESTORE_PROBE");
		(void)value;
	}
#endif
	installed_array = saved->installed;
	saved->installed = NULL;
	php_vips_env_saved_free(saved);
}

#ifdef PHP_VIPS_TEST_TRACE_MARKER
/* The getenv logger uses dladdr() to exclude the guard's own reads from the trace. */
ZEND_DLEXPORT
#endif
bool php_vips_env_guard(void)
{
	const char *changed = NULL;

	if (!g_atomic_int_get(&snapshot_taken)) {
		/* Every SAPI runs RINIT before any script, so this needs a request that never started. */
		zend_throw_exception(php_vips_exception_ce, "libvips cannot be used before a request has started", 0);
		return false;
	}
	if (!snapshot_ok) {
		zend_throw_exception(php_vips_exception_ce, "Unable to record the libvips startup environment", 0);
		return false;
	}
	tsrm_env_lock();
	for (size_t i = 0; i < PHP_VIPS_ENV_COUNT; i++) {
		if (g_strcmp0(getenv(env_vars[i]), snapshot[i]) != 0) {
			changed = env_vars[i];
			break;
		}
	}
	tsrm_env_unlock();

	if (changed != NULL) {
		zend_throw_exception_ex(php_vips_exception_ce, 0,
								"Environment variable %s differs from its value at startup; refusing to run "
								"libvips. Restore it, or set it for the process (for example in the FPM "
								"pool's env[...]) instead of with putenv()",
								changed);
		return false;
	}
	return true;
}
