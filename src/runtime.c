#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"
#include <dlfcn.h>
#include <errno.h>
#include <libintl.h>
#include <stdlib.h>
#include <unistd.h>

#include "php_libvips.h"
#include "compat.h"

/* Process-wide lazy initialisation. g_once makes the first call safe under ZTS. */
static GOnce init_once = G_ONCE_INIT;
static gint vips_started_flag = 0;
/* Published by g_once: why initialisation was refused (the environment could not be installed, or orc
 * was started before libvips), which disables use in this process. */
static const char *init_environment_error;
/* The process libvips was started in (php_vips_before_libvips_runs()). */
static pid_t php_vips_started_pid = 0;

/* ---- libvips log messages --------------------------------------------------------------- */

/*
 * libvips reports recoverable problems with its input (a corrupt chunk, a truncated scan, an
 * unusable ICC profile) as GLib warnings in its "VIPS" log domain, and forwards the codecs'
 * warnings there too (libpng, libjpeg, libwebp, lcms, ...). GLib's default handler writes them to
 * stderr, which lets anyone who can upload a file fill the server's error log. The image either
 * loads anyway or the call fails with an exception carrying libvips' error text, so the warnings
 * add nothing: discard them.
 *
 * Only warnings and messages are taken over. Criticals and errors (programming errors, aborts)
 * still reach GLib's default handler, and so do info and debug output, which it prints only when
 * an administrator asks for it (G_MESSAGES_DEBUG). The handler runs on libvips' worker threads:
 * it must not call into PHP, and only touches an atomic counter.
 */
#define PHP_VIPS_LOG_DOMAIN "VIPS"
#define PHP_VIPS_LOG_DISCARD (G_LOG_LEVEL_WARNING | G_LOG_LEVEL_MESSAGE)

static guint php_vips_log_handler_id = 0;
/* Warnings discarded since startup. Not exposed yet; handy in a debugger. */
static gint php_vips_log_discarded = 0;

static void php_vips_log_discard(const gchar *domain, GLogLevelFlags level, const gchar *message,
								 gpointer data)
{
	(void)domain;
	(void)level;
	(void)message;
	(void)data;
	g_atomic_int_inc(&php_vips_log_discarded);
}

#ifdef COMPILE_DL_LIBVIPS
/*
 * Keep this module, and so libvips and GLib, mapped until the process exits. PHP unloads shared
 * extensions after MSHUTDOWN, but libvips' worker threads can still be on their way out then
 * (libvips 8.12's vips_shutdown() does not wait for them): a thread that unwinds through unmapped
 * code crashes the process at exit. Taking a reference that is never dropped prevents the unload.
 * So the module cannot be unloaded and loaded again within one process (libvips cannot restart after
 * vips_shutdown() either): an in-process module restart after libvips was used is not supported.
 */
static void php_vips_pin_module(void)
{
	Dl_info info;

	if (dladdr((void *)php_vips_pin_module, &info) != 0 && info.dli_fname != NULL) {
		/* The handle is deliberately never closed. */
		(void)dlopen(info.dli_fname, RTLD_LAZY | RTLD_NOLOAD | RTLD_NODELETE);
	}
}
#endif

/*
 * libvips' coordinate limit (VIPS_MAX_COORD) is
 * read from the environment on every use from libvips 8.16, unless the --vips-max-coord option was
 * given. Give the option, through libvips' public option entries, with the value in force now (the
 * startup environment's), so a later putenv() changes nothing.
 */
static void php_vips_pin_max_coord(void)
{
#ifdef VIPS_DEFAULT_MAX_COORD
	char option[64];
	char program[] = "php";
	char *args[] = {program, option, NULL};
	char **argv = args;
	int argc = 2;
	GOptionContext *context;
	GOptionGroup *group;

	snprintf(option, sizeof(option), "--vips-max-coord=%d", vips_max_coord_get());
	context = g_option_context_new(NULL);
	group = g_option_group_new("vips", "", "", NULL, NULL);
	vips_add_option_entries(group);
	g_option_context_set_main_group(context, group);
	g_option_context_set_help_enabled(context, FALSE);
	g_option_context_set_ignore_unknown_options(context, TRUE);
	(void)g_option_context_parse(context, &argc, &argv, NULL);
	g_option_context_free(context);
#endif
}

/*
 * The values libvips and GLib read from the environment once, on first use: read them now, while the
 * startup environment is in place (src/env.c).
 */
static void php_vips_force_lazy_reads(void)
{
	(void)vips_concurrency_get();
	(void)vips_get_disc_threshold();
	php_vips_pin_max_coord();
#if GLIB_CHECK_VERSION(2, 68, 0)
	/* GLib 2.80 and later read G_MESSAGES_DEBUG at the first debug or info message and keep it.
	 * Earlier releases read it for every message. */
	(void)g_log_writer_default_would_drop(G_LOG_LEVEL_DEBUG, PHP_VIPS_LOG_DOMAIN);
#endif
}

/*
 * libvips' messages are never translated. gettext looks a translation up under the directory bound to
 * libvips' text domain, by a locale name that comes from LANGUAGE, LC_ALL, LC_MESSAGES or LANG, and
 * that name may contain "../": PHP code could make gettext load a catalogue of its own, and libvips
 * uses translated strings as printf formats (a crash was reproduced on macOS). So the domain is bound
 * to a directory that cannot exist (nothing can be below /dev/null), those variables are guarded
 * (src/env.c), and every method puts the binding back if PHP's gettext extension (bindtextdomain())
 * changed it. The domain is "vips<major>.<minor>", as libvips' build names it.
 */
#define PHP_VIPS_NO_CATALOGUES "/dev/null/php-libvips-no-message-catalogues"
static char php_vips_text_domain[32];

static void php_vips_disable_translations(void)
{
	snprintf(php_vips_text_domain, sizeof(php_vips_text_domain), "vips%d.%d", vips_version(0),
			 vips_version(1));
	(void)bindtextdomain(php_vips_text_domain, PHP_VIPS_NO_CATALOGUES);
}

/* PHP's gettext extension lets PHP code bind libvips' text domain elsewhere, and the binding is
 * process-wide (it would outlast the request). Bind it back before libvips runs again. */
static void php_vips_keep_translations_disabled(void)
{
	const char *dir = bindtextdomain(php_vips_text_domain, NULL);

	if (dir == NULL || strcmp(dir, PHP_VIPS_NO_CATALOGUES) != 0) {
		(void)bindtextdomain(php_vips_text_domain, PHP_VIPS_NO_CATALOGUES);
	}
}

/*
 * The size of rayon's global thread pool, which libimagequant 4 (Rust) quantises on and which the
 * warm-up creates during initialisation (src/format_policy.c). rayon's default is one thread per CPU,
 * in every worker, and rayon aborts the worker when it cannot create one (RLIMIT_NPROC, a pids
 * cgroup): made at startup, that would kill a worker at its first libvips call of any kind. So unless
 * the administrator chose a size that rayon will use (RAYON_NUM_THREADS, or rayon's older
 * RAYON_RS_NUM_CPUS, in the startup environment), the pool gets libvips' own concurrency
 * (libvips.concurrency, VIPS_CONCURRENCY or the CPU count), capped at PHP_VIPS_RAYON_MAX_THREADS:
 * quantising a GIF frame or a palette PNG is a small part of a save, and FPM runs many workers side by
 * side. Set in the environment installed for initialisation (src/env.c), which is dropped afterwards,
 * so PHP code never sees it. Caller holds the environment lock.
 */
#define PHP_VIPS_RAYON_MAX_THREADS 4

/* How rayon (rayon-core 1.13, ThreadPoolBuilder::get_num_threads()) reads value: Rust's usize parse
 * (an optional '+', then decimal digits, nothing else, no overflow). -1 when it does not parse
 * (unset, empty, "abc", " 2"), 0 for zero (rayon's default: one thread per CPU), 1 for a count. */
static int php_vips_rayon_parse(const char *value)
{
	const char *digits = value != NULL && *value == '+' ? value + 1 : value;
	unsigned long long count;
	char *end;

	if (digits == NULL || *digits == '\0') {
		return -1;
	}
	for (const char *p = digits; *p != '\0'; p++) {
		if (*p < '0' || *p > '9') {
			return -1;
		}
	}
	errno = 0;
	count = strtoull(digits, &end, 10);
	if (errno != 0 || *end != '\0' || count > SIZE_MAX) {
		return -1;
	}
	return count > 0 ? 1 : 0;
}

static void php_vips_size_rayon_pool(void)
{
	char value[16];
	int threads = php_vips_rayon_parse(getenv("RAYON_NUM_THREADS"));

	/* rayon takes RAYON_NUM_THREADS when it is a count, and RAYON_RS_NUM_CPUS only when
	 * RAYON_NUM_THREADS does not parse; zero, or nothing usable, means its default. An administrator's
	 * count is kept, whatever it is; otherwise the capped size replaces what is there. */
	if (threads == 1 || (threads == -1 && php_vips_rayon_parse(getenv("RAYON_RS_NUM_CPUS")) == 1)) {
		return;
	}
	snprintf(value, sizeof(value), "%d", MAX(1, MIN(vips_concurrency_get(), PHP_VIPS_RAYON_MAX_THREADS)));
	/* Replaces an unusable value. On failure (out of memory) rayon takes its default. */
	(void)setenv("RAYON_NUM_THREADS", value, 1);
}

/* ---- orc, libvips' SIMD code generator before 8.15 (src/compat.h) --------------------------------- */

/* glibc declares RTLD_DEFAULT only with _GNU_SOURCE; it is the null handle there and in musl. */
#ifndef RTLD_DEFAULT
#define RTLD_DEFAULT ((void *)0)
#endif

/* A symbol of libvips or of a library it links (liborc), or NULL. Looked up through libvips' own
 * handle, so it is found whatever scope PHP loaded the extension into; where that finds nothing (no
 * handle for libvips, or libvips linked into the extension statically), in the global scope. Takes
 * the loader's lock: call it without the environment lock held. */
static void *php_vips_libvips_symbol(const char *name)
{
	Dl_info info;
	void *handle;
	void *symbol = NULL;

	handle = dladdr((void *)vips_init, &info) != 0 && info.dli_fname != NULL
				 ? dlopen(info.dli_fname, RTLD_LAZY | RTLD_NOLOAD)
				 : NULL;
	if (handle != NULL) {
		symbol = dlsym(handle, name);
		dlclose(handle);
	}
	return symbol != NULL ? symbol : dlsym(RTLD_DEFAULT, name);
}

const char *php_vips_orc_disabled_reason(void)
{
	gint64 (*builtin_targets)(void);

	/* The libvips running, which can be newer or older than the headers (one soname). */
	if (vips_version(0) == 8 && vips_version(1) < 15) {
		return "libvips < 8.15";
	}
#if PHP_VIPS_DISABLE_ORC
	/* Headers before 8.15, a later libvips: the function exists there, but not in the headers. */
	builtin_targets = (gint64 (*)(void))php_vips_libvips_symbol("vips_vector_get_builtin_targets");
	if (builtin_targets == NULL) {
		return "libvips < 8.15";
	}
#else
	builtin_targets = vips_vector_get_builtin_targets;
#endif
	/* 8.15+ without highway targets: orc, or no SIMD at all. */
	return builtin_targets() == 0 ? "libvips built without highway" : NULL;
}

/* ORC_CODE=emulate, put into the environment libvips initialises in: orc_init(), inside vips_init(),
 * reads ORC_CODE once, and with "emulate" orc never compiles a program to machine code, so it never
 * creates its code file. vips_vector_set_enabled(FALSE) alone is not enough: libvips 8.12 to 8.14
 * compile some programs whatever it says (vips_abs(), from the attention crop) and only skip running
 * them. "backup" is not enough either: libvips' programs have no backup function. */
#define PHP_VIPS_ORC_EMULATE "ORC_CODE=emulate"
static const char *const php_vips_orc_not_emulating =
	"libvips' SIMD code generator (orc) was started in this process before libvips, without "
	"ORC_CODE=emulate; refusing to use libvips. Set ORC_CODE=emulate in the process environment";
static const char *const php_vips_orc_unverifiable =
	"libvips uses its SIMD code generator (orc), but orc_compiler_flag_check() was not found to confirm "
	"that orc is emulating; refusing to use libvips";

/*
 * Right after vips_init(), where libvips would use orc (php_vips_orc_disabled_reason()): whether orc
 * is emulating, or why libvips must be refused. orc's state is checked only when libvips itself uses
 * orc, and vips_vector_isenabled() tells that once SIMD is switched on: libvips 8.12 to 8.14, and
 * 8.15+ built without highway, return the switch when their vector code was built with orc and FALSE
 * otherwise (vector.c, vector.cpp). A libvips built without orc never starts or runs it, so liborc
 * mapped into the process for some other library is left alone: orc is not started there until that
 * library starts it, and orc_compiler_flag_check() would report "not emulating" then. Where libvips
 * does use orc, liborc is mapped, and a flag check that cannot be found fails closed.
 */
static const char *php_vips_orc_check(int (*flag_check)(const char *))
{
	bool uses_orc;

	vips_vector_set_enabled(TRUE);
	uses_orc = vips_vector_isenabled();
	vips_vector_set_enabled(FALSE);
#ifdef PHP_VIPS_TEST_ENV_INSTALL_FAILURE
	/* PHP_VIPS_TEST_ORC_UNRESOLVED=1 at startup: the flag check is not found. */
	if (g_strcmp0(getenv("PHP_VIPS_TEST_ORC_UNRESOLVED"), "1") == 0) {
		flag_check = NULL;
	}
#endif
	if (!uses_orc) {
		return NULL;
	}
	if (flag_check == NULL) {
		return php_vips_orc_unverifiable;
	}
	return flag_check("emulate") ? NULL : php_vips_orc_not_emulating;
}

/* The program name given to vips_init(). Absolute, so that libvips never looks for an install prefix
 * relative to the current directory (which PHP code can change); a relocated libvips finds its prefix
 * through VIPSHOME or PATH, both from the startup environment. */
#define PHP_VIPS_ARGV0 "/php"

static gpointer php_vips_init_once(gpointer data)
{
	php_vips_env_saved *saved;
	const char *install_error;
	bool started;
	bool warmed_up = true;
	/* Looked up before the environment lock is taken (the loader has its own). */
	bool orc_off = php_vips_orc_disabled_reason() != NULL;
	int (*orc_flag_check)(const char *) =
		orc_off ? (int (*)(const char *))php_vips_libvips_symbol("orc_compiler_flag_check") : NULL;

	(void)data;

	/* libvips, GLib, the codecs and every library they load read their configuration now, so they get
	 * the whole environment of the process's first request start, not whatever PHP code has done to it
	 * since: environ points at the snapshot until php_vips_env_restore() (src/env.c). The lock is PHP's
	 * own getenv()/putenv() lock; nothing below calls into PHP. */
	tsrm_env_lock();
	saved = php_vips_env_install(orc_off ? PHP_VIPS_ORC_EMULATE : NULL, &install_error);
	if (saved == NULL) {
		/* The reason (out of memory, or a swap libc did not see) is in the message. */
		char message[256];

		init_environment_error = install_error;
		tsrm_env_unlock();
		snprintf(message, sizeof(message), "php-libvips: %s; refusing to use libvips", install_error);
		php_log_err(message);
		return NULL;
	}
	/* Before vips_init(), which may already warn (about a module it cannot load, say). */
	php_vips_log_handler_id =
		g_log_set_handler(PHP_VIPS_LOG_DOMAIN, PHP_VIPS_LOG_DISCARD, php_vips_log_discard, NULL);
#ifdef COMPILE_DL_LIBVIPS
	/* Before any libvips thread can exist. */
	php_vips_pin_module();
#endif
	/* libvips 8.13 and later always raise the default stack size of new threads to 2 MB, in vips_init();
	 * 8.12 does so only when this is set. With musl's 128 KB, libaom overflowed the stack in the AVIF probe
	 * on ARM64 (Alpine 3.15 and 3.16), so the first use of the extension crashed PHP. An administrator's
	 * value is kept. On failure (out of memory) the default stays. */
	if (vips_version(0) == 8 && vips_version(1) < 13) {
		(void)setenv("VIPS_MIN_STACK_SIZE", "2m", 0);
	}
	started = vips_init(PHP_VIPS_ARGV0) == 0;
	/* orc reads ORC_CODE only in its first orc_init(). If something else in the process called it
	 * before vips_init() did, the override above came too late, and orc would compile into its code
	 * file: fail closed. */
	if (started && orc_off) {
		const char *orc_error = php_vips_orc_check(orc_flag_check);

		if (orc_error != NULL) {
			started = false;
			init_environment_error = orc_error;
		}
	}
	if (started) {
		/* Before any operation runs (the warm-up below is the first). With orc emulating, libvips'
		 * SIMD paths would only be slower than its C code. libvips reads VIPS_NOVECTOR and VIPS_VECTOR
		 * only in vips_init(), and nothing in the extension turns this back on; those variables are
		 * guarded as well (src/env.c). */
		if (orc_off) {
			vips_vector_set_enabled(FALSE);
		}
		vips_cache_set_max((int)VIPS_G(cache_max_ops));
		vips_cache_set_max_mem((size_t)VIPS_G(cache_max_mem));
		vips_cache_set_max_files((int)VIPS_G(cache_max_files));
		if (VIPS_G(concurrency) > 0) {
			vips_concurrency_set((int)VIPS_G(concurrency));
		}
		php_vips_disable_translations();
		php_vips_force_lazy_reads();
		php_vips_formats_apply_blocks();
		php_vips_size_rayon_pool();
		warmed_up = php_vips_formats_warm_up();
	}

	php_vips_env_restore(saved);
	tsrm_env_unlock();
	if (!warmed_up) {
		/* Logged outside the lock. The savers that would create the pool later, under a request's
		 * environment and uncapped, are refused (src/format_policy.c). */
		php_log_err("php-libvips: the GIF (or palette PNG) save that creates libimagequant's thread pool "
					"during initialisation failed; GIF and palette PNG saving are refused in this process");
	}
	if (init_environment_error == php_vips_orc_not_emulating ||
		init_environment_error == php_vips_orc_unverifiable) {
		char message[256];

		snprintf(message, sizeof(message), "php-libvips: %s", init_environment_error);
		php_log_err(message);
	}
	if (started) {
		php_vips_started_pid = getpid();
		g_atomic_int_set(&vips_started_flag, 1);
	}
	return started ? &vips_started_flag : NULL;
}

bool php_vips_process_is_owner(void)
{
	return !g_atomic_int_get(&vips_started_flag) || php_vips_started_pid == getpid();
}

bool php_vips_check_process(void)
{
	/* libvips' threads and locks do not survive fork(). */
	if (!php_vips_process_is_owner()) {
		zend_throw_exception(php_vips_exception_ce,
							 "libvips was started in a parent process; it cannot be used after fork()", 0);
		return false;
	}
	return true;
}

bool php_vips_ensure_init(void)
{
	/* Every method starts here: a join that an earlier, failed call left pending must not mark this
	 * call's result. */
	VIPS_G(per_frame_join_pending) = false;
#ifdef ZEND_COMPILE_PRELOAD
	/* opcache.preload runs in the FPM master before it forks its workers. libvips must not start
	 * there (its threads and locks do not survive fork()), and the environment there is the master's,
	 * not a pool's. */
	if ((CG(compiler_options) & ZEND_COMPILE_PRELOAD) != 0) {
		zend_throw_exception(php_vips_exception_ce,
							 "Vips is not available during opcache.preload; use it from requests only", 0);
		return false;
	}
#endif
	if (!g_atomic_int_get(&vips_started_flag)) {
		/* Before initialisation too: libvips must not start with a changed environment. */
		if (!php_vips_env_guard()) {
			return false;
		}
		if (g_once(&init_once, php_vips_init_once, NULL) == NULL) {
			if (init_environment_error != NULL) {
				zend_throw_exception(php_vips_exception_ce, init_environment_error, 0);
			} else {
				php_vips_throw_vips_error(php_vips_exception_ce, "Unable to initialise libvips");
			}
			return false;
		}
	}
	return php_vips_before_libvips_runs();
}

bool php_vips_before_libvips_runs(void)
{
	if (!php_vips_check_process() || !php_vips_env_guard()) {
		return false;
	}
	php_vips_keep_translations_disabled();
	return true;
}

bool php_vips_runtime_started(void)
{
	return g_atomic_int_get(&vips_started_flag) != 0;
}

bool php_vips_runtime_ready(void)
{
	return php_vips_process_is_owner() && php_vips_runtime_started();
}

void php_vips_runtime_shutdown(void)
{
	if (!php_vips_process_is_owner()) {
		return;
	}
	if (php_vips_runtime_started()) {
		vips_shutdown();
	}
	/* The handler lives in this module, which may be unloaded next. */
	if (php_vips_log_handler_id != 0) {
		g_log_remove_handler(PHP_VIPS_LOG_DOMAIN, php_vips_log_handler_id);
		php_vips_log_handler_id = 0;
	}
}
