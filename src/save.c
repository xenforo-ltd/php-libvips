#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"
#include "zend_exceptions.h"

#include "compat.h"
#include "save_prepare.h"

static int php_vips_set_saver_args(VipsObject *op, php_vips_format f, const php_vips_save_options *o)
{
	switch (f) {
	case PHP_VIPS_JPEG:
		if (o->has_quality && vips_object_set(op, "Q", o->quality, NULL) != 0) {
			return -1;
		}
		return vips_object_set(op, "interlace", (gboolean)o->progressive, "optimize-coding",
							   (gboolean)o->optimize_coding, NULL);
	case PHP_VIPS_PNG:
		return vips_object_set(op, "compression", o->compression, "palette", (gboolean)o->palette, NULL);
	case PHP_VIPS_GIF:
		if (o->has_effort && vips_object_set(op, "effort", o->effort, NULL) != 0) {
			return -1;
		}
		if (o->has_dither && vips_object_set(op, "dither", o->dither, NULL) != 0) {
			return -1;
		}
		if (o->has_bitdepth && vips_object_set(op, "bitdepth", o->bitdepth, NULL) != 0) {
			return -1;
		}
		return 0;
	case PHP_VIPS_WEBP:
	case PHP_VIPS_AVIF:
	case PHP_VIPS_JXL:
		/* heifsave writes HEVC unless told otherwise. */
		if (f == PHP_VIPS_AVIF &&
			vips_object_set(op, "compression", VIPS_FOREIGN_HEIF_COMPRESSION_AV1, NULL) != 0) {
			return -1;
		}
		if (o->has_quality && vips_object_set(op, "Q", o->quality, NULL) != 0) {
			return -1;
		}
		if (o->has_distance && vips_object_set(op, "distance", o->distance, NULL) != 0) {
			return -1;
		}
		if (o->has_effort &&
			vips_object_set(op, "effort",
							f == PHP_VIPS_JXL ? MAX(o->effort, PHP_VIPS_JXL_EFFORT_MIN) : o->effort,
							NULL) != 0) {
			return -1;
		}
		return vips_object_set(op, "lossless", (gboolean)o->lossless, NULL);
	default:
		vips_error("php-libvips", "unknown format");
		return -1;
	}
}

/* Runs "<format>save_target" on in. 0 on success, -1 with a libvips error set. */
static int php_vips_run_saver(VipsImage *in, VipsTarget *target, php_vips_format f,
							  const php_vips_save_options *o)
{
	VipsOperation *op = vips_operation_new(php_vips_format_save_operation(f));

	if (op == NULL) {
		return -1;
	}
	bool ok = vips_object_set(VIPS_OBJECT(op), "in", in, "target", target, NULL) == 0 &&
			  php_vips_set_saver_args(VIPS_OBJECT(op), f, o) == 0 && vips_cache_operation_buildp(&op) == 0;

	vips_object_unref_outputs(VIPS_OBJECT(op));
	g_object_unref(op);
	return ok ? 0 : -1;
}

/* Whether the line only says that a saver failed because its input did ("vips2png: unable to write to
 * target target", "vips2jpeg: unable to write to target"): it names no cause. */
static bool php_vips_error_line_is_consequence(const char *line, size_t len)
{
	static const char what[] = ": unable to write to target";

	for (size_t i = 0; i + sizeof(what) - 1 <= len; i++) {
		if (memcmp(line + i, what, sizeof(what) - 1) == 0) {
			return true;
		}
	}
	return false;
}

/*
 * The line of the libvips error text that says why the save failed, or NULL when none does (the text
 * is empty, or holds only consequence lines). Normally the first line: later lines are the operations
 * that failed because of it. Except for "VipsIcc" lines: lcms reports every problem it finds in a
 * profile there, including in an embedded profile that libvips then replaces with a fallback and
 * carries on, so such a line is the cause only when no other line names one.
 */
static const char *php_vips_error_cause(const char *text)
{
	const char *icc = NULL;

	for (const char *line = text; *line != '\0';) {
		size_t len = strcspn(line, "\n");

		if (len > 0 && !php_vips_error_line_is_consequence(line, len)) {
			if (strncmp(line, "VipsIcc: ", sizeof("VipsIcc: ") - 1) != 0) {
				return line;
			}
			if (icc == NULL) {
				icc = line;
			}
		}
		line += len;
		if (*line == '\n') {
			line++;
		}
	}
	return icc;
}

/*
 * Whether the cause line (from php_vips_error_cause()) came from reading the input. loader is the
 * input's "vips-loader" (NULL if unknown); it settles domains that libvips uses for both reading and
 * writing a format when f is that format.
 */
static bool php_vips_error_is_decode(const char *cause, const char *loader, php_vips_format f)
{
	size_t len = strcspn(cause, "\n");
	const char *colon = strstr(cause, ": ");
	php_vips_format from;
	php_vips_format loaded;
	bool shared = false;

	if (colon == NULL || (size_t)(colon - cause) > len) {
		return false;
	}
	/* The input's VipsSource (a memory source over the input bytes) failed a read or seek. */
	if (colon - cause == sizeof("source") - 1 && memcmp(cause, "source", sizeof("source") - 1) == 0) {
		return true;
	}
	if (!php_vips_format_from_error_domain(cause, (size_t)(colon - cause), &from, &shared)) {
		return false;
	}
	if (!shared || from != f) {
		return true;
	}
	/* Saving the format the domain belongs to: a reader error only if the input came through
	 * that format's loader (or we cannot tell). */
	return loader == NULL || !php_vips_format_from_loader_name(loader, &loaded) || loaded == from;
}

/* text with the cause line moved to the front, the other lines after it in their order. A new
 * string (g_free()). */
static char *php_vips_error_cause_first(const char *text, const char *cause)
{
	size_t cause_len = strcspn(cause, "\n");
	GString *out = g_string_new_len(cause, (gssize)cause_len);
	const char *after = cause + cause_len;

	if (cause > text) {
		g_string_append_c(out, '\n');
		g_string_append_len(out, text, (gssize)(cause - text - 1)); /* without the newline before cause */
	}
	if (*after == '\n' && after[1] != '\0') {
		g_string_append(out, after);
	}
	return g_string_free(out, FALSE);
}

zend_result php_vips_save_check_format(php_vips_format f)
{
	if (f == PHP_VIPS_GIF && php_vips_format_allowed_save(f) && php_vips_format_quantiser_refused()) {
		zend_throw_exception(
			php_vips_unsupported_format_exception_ce,
			"Saving gif is not available: libimagequant could not be initialised when libvips "
			"started (see the server's error log)",
			0);
		return FAILURE;
	}
	/* Allowed for this request, but blocked since libvips started in this process. */
	if (php_vips_format_allowed_save(f) && !php_vips_format_unblocked_save(f) &&
		vips_type_find("VipsOperation", php_vips_format_save_operation(f)) != 0) {
		php_vips_format_refuse_blocked(f, true);
		return FAILURE;
	}
	if (!php_vips_format_allowed_save(f) || !php_vips_format_available_save(f)) {
		zend_throw_exception_ex(php_vips_unsupported_format_exception_ce, 0,
								"Saving %s is not allowed or not available", php_vips_format_name(f));
		return FAILURE;
	}
	return SUCCESS;
}

zend_result php_vips_save(VipsImage *in, VipsTarget *target, php_vips_format f,
						  const php_vips_save_options *o)
{
	const char *loader = NULL;
	php_vips_deadline deadline;
	VipsImage *ready;
	int status = -1;

	if (php_vips_save_check_format(f) != SUCCESS) {
		return FAILURE;
	}
	if (f == PHP_VIPS_PNG && o->palette && php_vips_format_quantiser_refused()) {
		zend_throw_exception(
			php_vips_unsupported_format_exception_ce,
			"Saving png with a palette is not available: libimagequant could not be initialised "
			"when libvips started (see the server's error log)",
			0);
		return FAILURE;
	}

	/* The first line of the buffer decides the exception class: start clean. */
	vips_error_clear();

	if (vips_image_get_typeof(in, VIPS_META_LOADER) != 0 &&
		vips_image_get_string(in, VIPS_META_LOADER, &loader) != 0) {
		vips_error_clear();
		loader = NULL;
	}

	php_vips_deadline_start(&deadline);
	ready = php_vips_save_prepare(in, f, o);
	if (ready != NULL) {
		VipsImage *watched = php_vips_deadline_attach(ready, &deadline);

		g_object_unref(ready);
		if (watched != NULL) {
			/* Pixels are computed here: decode errors in the input surface now. */
			status = php_vips_run_saver(watched, target, f, o);
			g_object_unref(watched);
		}
		php_vips_deadline_detach(&deadline);
	}
	/* Checked even when the saver reports success: once the kill flag is set, output from a codec
	 * that did not pass the failure on could be incomplete, and the limit was exceeded either way. The
	 * clock is checked too: a codec call that runs without eval points (AVIF and JXL encode a frame in
	 * one call) can end past the deadline without any eval point having seen it pass. */
	if (php_vips_deadline_passed(&deadline)) {
		vips_error_clear();
		zend_throw_exception(php_vips_timeout_exception_ce, "Image processing exceeded libvips.max_eval_time",
							 0);
		return FAILURE;
	}
	if (status != 0) {
		/* Take (and clear) the buffer once: classify and report the same text. */
		char *text = vips_error_buffer_copy();
		const char *cause = php_vips_error_cause(text);
		char context[64];

		snprintf(context, sizeof(context), "Unable to save image as %s", php_vips_format_name(f));
		if (cause == NULL) {
			g_free(text);
			/* Nothing names a cause. A loader that fails on a warning (failOn) can stop without setting
			 * any error text, and the saver then only says that its input failed: when the image came
			 * from a loader, that is the likely story. */
			if (loader != NULL) {
				php_vips_throw_error_text(php_vips_decode_exception_ce, "Unable to decode image",
										  "image data could not be decoded");
			} else {
				php_vips_throw_error_text(php_vips_encode_exception_ce, context, "libvips gave no reason");
			}
		} else {
			/* The cause first, whichever line it was. */
			char *message = php_vips_error_cause_first(text, cause);
			bool decode = php_vips_error_is_decode(cause, loader, f);

			g_free(text);
			php_vips_throw_owned_error_text(decode ? php_vips_decode_exception_ce
												   : php_vips_encode_exception_ce,
											decode ? "Unable to decode image" : context, message);
		}
		return FAILURE;
	}
	return SUCCESS;
}
