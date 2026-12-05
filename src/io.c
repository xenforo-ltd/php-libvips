#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include <ctype.h>
#include <strings.h>
#include <sys/stat.h>

#include "php.h"
#include "ext/standard/file.h"
#include "zend_exceptions.h"

#include "file_output.h"

/* Longest part of a path quoted in an exception message, in bytes. */
#define PHP_VIPS_PATH_MESSAGE_MAX 200
/* First read buffer when the size is not known in advance. */
#define PHP_VIPS_READ_CHUNK 8192

/* The length of the scheme if PHP would hand path to a URL wrapper other than plain files
 * (same rule as php_stream_locate_url_wrapper: "scheme://", or "data:"), else 0. */
static size_t php_vips_path_scheme_len(const char *path, size_t path_len)
{
	size_t n = 0;

	while (n < path_len &&
		   (isalnum((unsigned char)path[n]) || path[n] == '+' || path[n] == '-' || path[n] == '.')) {
		n++;
	}
	if (n < 2 || n >= path_len || path[n] != ':') {
		return 0;
	}
	if (n == 4 && strncasecmp(path, "file", 4) == 0) {
		return 0;
	}
	if ((path_len - n > 2 && path[n + 1] == '/' && path[n + 2] == '/') ||
		(n == 4 && strncasecmp(path, "data", 4) == 0)) {
		return n;
	}
	return 0;
}

/*
 * Throws "Unable to <verb> '<path>'", followed by ": <reason>" if reason is not NULL. A URL is shown
 * as its scheme only: the rest may be a whole data: payload, or carry credentials. Other paths are
 * cut to PHP_VIPS_PATH_MESSAGE_MAX bytes.
 */
void php_vips_throw_path_error(const char *verb, const char *path, size_t path_len, const char *reason)
{
	size_t scheme_len = php_vips_path_scheme_len(path, path_len);
	size_t shown = path_len;
	const char *ellipsis = "";

	if (scheme_len > 0) {
		/* "scheme://" or "data:" */
		shown = scheme_len + 1;
		if (path_len - shown >= 2 && path[shown] == '/' && path[shown + 1] == '/') {
			shown += 2;
		}
		ellipsis = "...";
	} else if (path_len > PHP_VIPS_PATH_MESSAGE_MAX) {
		shown = PHP_VIPS_PATH_MESSAGE_MAX;
		/* Do not split a UTF-8 sequence. */
		while (shown > 0 && ((unsigned char)path[shown] & 0xC0) == 0x80) {
			shown--;
		}
		ellipsis = "...";
	}
	zend_throw_exception_ex(php_vips_exception_ce, 0, "Unable to %s '%.*s%s'%s%s", verb, (int)shown, path,
							ellipsis, reason != NULL ? ": " : "", reason != NULL ? reason : "");
}

/*
 * Reads the stream to EOF, or to one byte past limit (0 = no limit) so the caller can tell "at the
 * limit" from "over it". size_hint is the expected size, or 0. NULL if a read failed before EOF,
 * so a broken transfer never loads as a partial image.
 */
static zend_string *php_vips_read_all(php_stream *stream, size_t limit, size_t size_hint)
{
	size_t max = limit > 0 && limit < ZSTR_MAX_LEN ? limit + 1 : ZSTR_MAX_LEN;
	size_t cap = size_hint > 0 ? size_hint + 1 : PHP_VIPS_READ_CHUNK;
	size_t len = 0;
	zend_string *data;

	if (cap > max) {
		cap = max;
	}
	data = zend_string_alloc(cap, 0);
	for (;;) {
		ssize_t n;

		if (len == max) {
			break;
		}
		if (len == cap) {
			cap = cap > max / 2 ? max : cap * 2;
			data = zend_string_extend(data, cap, 0);
		}
		/* zend_string_alloc/extend never return NULL (they bail out on OOM); the analyzer
		 * cannot see that through erealloc. */
		n = php_stream_read(stream, ZSTR_VAL(data) + len, // NOLINT(clang-analyzer-core.NullPointerArithm)
							cap - len);
		if (EG(exception) || n < 0 || (n == 0 && !php_stream_eof(stream))) {
			zend_string_efree(data);
			return NULL;
		}
		if (n == 0) {
			break;
		}
		len += (size_t)n;
	}
	if (len == 0) {
		zend_string_efree(data);
		return ZSTR_EMPTY_ALLOC();
	}
	data = zend_string_truncate(data, len, 0);
	ZSTR_VAL(data)[len] = '\0';
	return data;
}

zend_string *php_vips_read_path(const char *path, size_t path_len)
{
	zend_long max_bytes = VIPS_G(max_input_bytes);
	php_stream *stream;
	php_stream_statbuf ssb;
	size_t size_hint = 0;
	zend_string *data;

	if (path_len == 0) {
		php_vips_throw_path_error("open", path, path_len, NULL);
		return NULL;
	}

	/* PHP opens the file, so open_basedir, allow_url_fopen and the registered stream wrappers
	 * apply as they do to fopen(). No REPORT_ERRORS: failure is reported as an exception only
	 * (open_basedir still emits its own warning). */
	stream = php_stream_open_wrapper_ex(path, "rb", 0, NULL, php_stream_context_from_zval(NULL, 0));
	if (stream == NULL) {
		if (!EG(exception)) {
			php_vips_throw_path_error("open", path, path_len, NULL);
		}
		return NULL;
	}
	if (EG(exception)) {
		php_stream_close(stream);
		return NULL;
	}

	if (php_stream_is(stream, PHP_STREAM_IS_STDIO) && php_stream_stat(stream, &ssb) == 0) {
		/* The plain-files wrapper opens directories too; reading one would fail with a notice. */
		if (S_ISDIR(ssb.sb.st_mode)) {
			php_stream_close(stream);
			if (!EG(exception)) {
				php_vips_throw_path_error("open", path, path_len, NULL);
			}
			return NULL;
		}
		if (S_ISREG(ssb.sb.st_mode) && ssb.sb.st_size > 0) {
			/* Cheap early answer; the read below enforces the limit regardless. */
			if (max_bytes > 0 && (uint64_t)ssb.sb.st_size > (uint64_t)max_bytes) {
				php_stream_close(stream);
				if (EG(exception)) {
					return NULL;
				}
				zend_throw_exception_ex(php_vips_limit_exceeded_exception_ce, 0,
										"Input size %lld bytes exceeds the limit of " ZEND_LONG_FMT " bytes",
										(long long)ssb.sb.st_size, max_bytes);
				return NULL;
			}
			if ((uint64_t)ssb.sb.st_size < (uint64_t)SIZE_MAX) {
				size_hint = (size_t)ssb.sb.st_size;
			}
		}
	}

	/*
	 * Every stream, plain files included, is read into memory here, on the PHP thread. libvips
	 * never sees a path, a descriptor or a PHP stream. A descriptor would let libvips mmap the file
	 * (gif and webp loaders do), and a file truncated in place under a live mapping kills the
	 * process with SIGBUS; a copy also makes the Image independent of the file being unlinked,
	 * replaced or rewritten.
	 */
	data = php_vips_read_all(stream, max_bytes > 0 ? (size_t)max_bytes : 0, size_hint);
	php_stream_close(stream);
	if (EG(exception)) {
		if (data != NULL) {
			zend_string_release(data);
		}
		return NULL;
	}
	if (data == NULL) {
		php_vips_throw_path_error("read", path, path_len, NULL);
		return NULL;
	}
	if (max_bytes > 0 && ZSTR_LEN(data) > (size_t)max_bytes) {
		zend_string_release(data);
		zend_throw_exception_ex(php_vips_limit_exceeded_exception_ce, 0,
								"Input exceeds the limit of " ZEND_LONG_FMT " bytes", max_bytes);
		return NULL;
	}

	return data;
}

/*
 * Other stream wrappers: encode into memory first (so an encode failure never touches the target),
 * then open the path through PHP's stream layer and write the bytes, all on the PHP thread. These
 * writes are not atomic: a write that fails part way may leave a partial file behind.
 */
static zend_result php_vips_write_stream(VipsImage *img, const char *path, size_t path_len, php_vips_format f,
										 const php_vips_save_options *o)
{
	zend_string *data;
	php_stream *stream;
	ssize_t written;

	data = php_vips_save_to_string(img, f, o);
	if (data == NULL) {
		return FAILURE;
	}

	/* No REPORT_ERRORS, as for reading: the exception is the report. */
	stream = php_stream_open_wrapper_ex(path, "wb", 0, NULL, php_stream_context_from_zval(NULL, 0));
	if (stream == NULL) {
		zend_string_release(data);
		/* A user wrapper may have thrown already. */
		if (!EG(exception)) {
			php_vips_throw_path_error("open", path, path_len, NULL);
		}
		return FAILURE;
	}
	/* Read-only wrappers (data:) open in any mode; php_stream_write() would only raise a notice. */
	if (EG(exception) || stream->ops->write == NULL) {
		php_stream_close(stream);
		zend_string_release(data);
		if (!EG(exception)) {
			php_vips_throw_path_error("write", path, path_len, NULL);
		}
		return FAILURE;
	}
	written = php_stream_write(stream, ZSTR_VAL(data), ZSTR_LEN(data));
	/* Errors on close (a failed final flush, gzclose()) are not reported, as file_put_contents()
	 * does not report them either: php_stream_close() has no way to say. */
	php_stream_close(stream);
	if (written < 0 || (size_t)written != ZSTR_LEN(data)) {
		zend_string_release(data);
		if (!EG(exception)) {
			php_vips_throw_path_error("write", path, path_len, NULL);
		}
		return FAILURE;
	}
	zend_string_release(data);
	return EG(exception) ? FAILURE : SUCCESS;
}

zend_result php_vips_write_path(VipsImage *img, const char *path, size_t path_len, php_vips_format f,
								const php_vips_save_options *o)
{
	const char *fs_path = path;
	php_stream_wrapper *wrapper;

	/* The wrapper fopen() would use. With "file://", fs_path is the path after it. No
	 * REPORT_ERRORS: NULL (a disabled wrapper, file:// to another host) becomes the exception. */
	wrapper = php_stream_locate_url_wrapper(path, &fs_path, 0);
	if (EG(exception)) {
		return FAILURE;
	}
	if (wrapper == NULL) {
		php_vips_throw_path_error("open", path, path_len, NULL);
		return FAILURE;
	}
	/* Unknown schemes can warn even without REPORT_ERRORS. Before using libvips again,
	 * check the state that an error handler could have changed. */
	if (!php_vips_before_libvips_runs()) {
		return FAILURE;
	}
	if (wrapper == &php_plain_files_wrapper) {
		return php_vips_write_plain(img, path, path_len, fs_path, f, o);
	}
	return php_vips_write_stream(img, path, path_len, f, o);
}
