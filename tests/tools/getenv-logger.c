#ifndef __APPLE__
#define _GNU_SOURCE
#include <dlfcn.h>
#endif
#include <errno.h>
#include <fcntl.h>
#include <limits.h>
#include <stdatomic.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <unistd.h>

static int log_fd = -1;
static atomic_int active;

#ifdef __APPLE__
/* Inside the interposing image, getenv() is the real one. */
static char *real_getenv(const char *name) { return getenv(name); }
#else
static int trace_fd = -1;
typedef char *(*getenv_fn)(const char *);

static getenv_fn resolve(_Atomic(getenv_fn) *cached, const char *symbol)
{
	getenv_fn real = atomic_load(cached);
	if (real == NULL) {
		real = (getenv_fn)dlsym(RTLD_NEXT, symbol);
		atomic_store(cached, real);
	}
	return real;
}

static char *real_getenv(const char *name)
{
	static _Atomic(getenv_fn) cached;
	return resolve(&cached, "getenv")(name);
}
#endif

__attribute__((constructor)) static void logger_open(void)
{
#ifndef __APPLE__
	const char *fd = real_getenv("GETENV_TRACE_FD");
	if (fd != NULL) {
		char *end;
		long number = strtol(fd, &end, 10);
		if (end == fd || *end != '\0' || number < 0 || number > INT_MAX) {
			_exit(125);
		}
		trace_fd = (int)number;
		return;
	}
#endif
	const char *path = real_getenv("VIPS_TEST_GETENV_LOG");
	if (path != NULL) {
		log_fd = open(path, O_WRONLY | O_CREAT | O_APPEND, 0600);
	}
}

static void log_read(const char *prefix, const char *name, const char *value)
{
	char line[2048];
	int n = snprintf(line, sizeof(line), "%s%s=%s\n", prefix, name, value != NULL ? value : "(unset)");
	if (n > 0) {
		ssize_t written = write(log_fd, line, (size_t)n < sizeof(line) ? (size_t)n : sizeof(line) - 1);
		(void)written;
	}
}

static void logged(const char *name, const char *value)
{
	if (log_fd < 0 || name == NULL) {
		return;
	}
	if (strcmp(name, "VIPSHOME") == 0) {
		atomic_store(&active, 1);
		log_read("probe ", "PHP_VIPS_PROBE_VAR", real_getenv("PHP_VIPS_PROBE_VAR"));
	} else if (strcmp(name, "PHP_VIPS_PROBE_END") == 0) {
		atomic_store(&active, 0);
		log_read("", "end", "");
		return;
	}
	if (atomic_load(&active)) {
		log_read("", name, value);
	}
}

#ifdef __APPLE__
static char *logged_getenv(const char *name)
{
	char *value = real_getenv(name);
	logged(name, value);
	return value;
}

__attribute__((used)) static const struct {
	const void *replacement;
	const void *replacee;
} interposers[] __attribute__((section("__DATA,__interpose"))) = {
	{(const void *)logged_getenv, (const void *)getenv},
};
#else
static void log_access(const char *name, const char *value, const void *caller)
{
	if (trace_fd < 0) {
		logged(name, value);
		return;
	}
	/* Exclude the guard's own reads so the trace shows when the libraries read those names. */
	Dl_info info;
	if (dladdr(caller, &info) != 0 && info.dli_sname != NULL &&
		strcmp(info.dli_sname, "php_vips_env_guard") == 0) {
		return;
	}
	char line[2048];
	int size = snprintf(line, sizeof(line), "%s\n", name);
	ssize_t written;
	if (size < 1 || (size_t)size >= sizeof(line)) {
		_exit(125);
	}
	do {
		written = write(trace_fd, line, (size_t)size);
	} while (written < 0 && errno == EINTR);
	if (written != size) {
		_exit(125);
	}
}

char *getenv(const char *name)
{
	char *value = real_getenv(name);
	log_access(name, value, __builtin_return_address(0));
	return value;
}

char *secure_getenv(const char *name)
{
	static _Atomic(getenv_fn) cached;
	getenv_fn real = resolve(&cached, "secure_getenv");
	char *value = real != NULL ? real(name) : real_getenv(name);
	log_access(name, value, __builtin_return_address(0));
	return value;
}
#endif
