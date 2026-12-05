#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"

#include "php_libvips.h"
#include "compat.h"

/*
 * libvips.max_eval_time: a wall-clock limit on evaluating one pipeline (one save, or one pixelAt()).
 *
 * PHP's max_execution_time cannot interrupt native code, so the limit uses libvips' own progress
 * reporting. The pipeline is evaluated from a private copy of the image (see
 * php_vips_deadline_copy()) that has progress reporting turned on and a handler on its "eval"
 * signal. libvips copies the progress image to every image built downstream of it, so the images
 * the saver makes internally report progress on our copy too. Once the deadline has passed, the
 * handler records the timeout and sets the copy's kill flag; libvips then fails the pipeline at
 * the next point that checks it.
 *
 * Where the kill flag is checked:
 *   - libvips 8.12+: every vips_region_prepare() on the copy, which happens for each tile or strip
 *     the saver pulls from it.
 *   - libvips 8.16+: also vips_image_iskilled() on any image downstream of the copy (it checks the
 *     progress image's flag too), e.g. at each step of the sink the saver runs.
 *
 * Thread safety. libvips normally emits "eval" on the thread that runs the sink: the threadpool
 * calls its progress function on the calling (PHP) thread. Codec-internal hooks may emit it from
 * other threads, though (libwebp's progress hook, and on 8.17+ libjxl's chunked-input callback).
 * The handler is therefore written as if it could run on any thread, and touches no PHP state at
 * all: it reads deadline_us, which is written on the PHP thread before the handler is connected and
 * never changed afterwards (libvips hands work to its threads through mutexes and semaphores, which
 * order that write before any read), calls g_get_monotonic_time(), which is thread-safe, sets
 * timed_out with g_atomic_int_set(), and calls vips_image_set_kill(), which libvips itself designs
 * to be called from an eval handler on any thread. Nothing else.
 *
 * Handler lifetime. The php_vips_deadline lives on the PHP thread's stack for the duration of the
 * evaluation. Every libvips sink waits for all of its threads before it returns, so once the saver
 * (or pixel read) has returned no emission can still be running; php_vips_deadline_detach() then
 * disconnects the handler before the struct goes out of scope. The private copy is never handed
 * out, so nothing can evaluate it (and reach the handler) later, and the caller's image never has
 * its progress or kill state changed: it can be saved again whether or not this evaluation timed
 * out.
 *
 * Where the limit cannot help. It only takes effect at an eval point. Work done inside a single
 * library call that never returns to libvips cannot be interrupted, and the limit is then noticed,
 * at the earliest, when that call returns:
 *   - AVIF: heif_context_encode_image() encodes each frame in one call (all libvips releases).
 *   - JXL: the encoder works on a whole frame. Before libvips 8.17 it is one call; 8.17+ feeds
 *     libjxl 0.9+ tiles through a callback that reports progress, but libjxl asks for every tile
 *     before the expensive part of encoding starts, so a slow encode still runs to the end
 *     (measured: big.png at effort 9 finishes after 14 s with a 0.05 s limit).
 *   - GIF, and PNG with palette: libimagequant quantises (and dithers) each frame in one call.
 *     GIF reports progress after each frame, so the limit applies from the next frame on.
 *   - WebP before libvips 8.15: the frame is encoded in one call (8.15 added a libwebp progress
 *     hook, which stops it promptly).
 *   - Loaders that decode a whole frame in one call (e.g. AVIF, and libvips' own decode to a
 *     temporary image, which reports progress on the loaded image rather than on our copy).
 *   - vips_getpoint() marks its internal image "hide-progress", so it emits no eval at all: a
 *     pixel read must not be built on it.
 * PNG and JPEG compress strip by strip as the pipeline runs and stop promptly with every release.
 */

static void php_vips_deadline_eval(VipsImage *image, VipsProgress *progress, gpointer user)
{
	php_vips_deadline *d = user;

	(void)progress;
	if (g_get_monotonic_time() >= d->deadline_us) {
		g_atomic_int_set(&d->timed_out, 1);
		/* Set on every eval past the deadline: libvips clears the flag when it fails a sink, and a
		 * saver that runs several sinks clears it again as each one starts. */
		vips_image_set_kill(image, TRUE);
	}
}

void php_vips_deadline_start(php_vips_deadline *d)
{
	double seconds = VIPS_G(max_eval_time);

	d->deadline_us = 0;
	d->timed_out = 0;
	d->image = NULL;
	d->handler = 0;
	/* Only exactly 0 is no limit. The INI handler accepts nothing else that is not a positive finite
	 * number, but should anything else get here, NaN or a negative time fails safe: it has already
	 * passed. */
	if (seconds != 0) {
		gint64 now = g_get_monotonic_time();
		double us;

		if (!(seconds > 0)) {
			seconds = 0;
		}
		/* Clamp first (infinity too): converting a huge double to gint64 would be undefined
		 * behaviour. */
		if (seconds > 1e9) {
			seconds = 1e9;
		}
		us = seconds * (double)G_USEC_PER_SEC;

		/* The result is never 0 (no limit): the monotonic clock is positive. */
		d->deadline_us = us < (double)(G_MAXINT64 - now) ? now + (gint64)us : G_MAXINT64;
	}
}

/* A new image that passes in through unchanged, built outside the operation cache. The kill flag
 * and progress setting then belong to this one evaluation: a cached copy could be shared with other
 * callers, and libvips copies the progress image to downstream images only when they are built, so
 * cached operations built on an image before it reported progress would never report it. */
static VipsImage *php_vips_deadline_copy(VipsImage *in)
{
	VipsOperation *op = vips_operation_new("copy");
	VipsImage *out = NULL;

	if (op == NULL) {
		return NULL;
	}
	if (vips_object_set(VIPS_OBJECT(op), "in", in, NULL) != 0 || vips_object_build(VIPS_OBJECT(op)) != 0) {
		vips_object_unref_outputs(VIPS_OBJECT(op));
		g_object_unref(op);
		return NULL;
	}
	g_object_get(op, "out", &out, NULL);
	vips_object_unref_outputs(VIPS_OBJECT(op));
	g_object_unref(op);
	return out;
}

VipsImage *php_vips_deadline_attach(VipsImage *in, php_vips_deadline *d)
{
	VipsImage *watched;

	if (d->deadline_us == 0) {
		return g_object_ref(in);
	}
	watched = php_vips_deadline_copy(in);
	if (watched == NULL) {
		return NULL;
	}
	/* The copy inherits in's progress image, if it has one; report on the copy itself instead. */
	vips_image_set_progress(watched, FALSE);
	vips_image_set_progress(watched, TRUE);
	d->handler = g_signal_connect(watched, "eval", G_CALLBACK(php_vips_deadline_eval), d);
	d->image = g_object_ref(watched);
	return watched;
}

void php_vips_deadline_detach(php_vips_deadline *d)
{
	if (d->image == NULL) {
		return;
	}
	g_signal_handler_disconnect(d->image, d->handler);
	vips_image_set_kill(d->image, FALSE);
	vips_image_set_progress(d->image, FALSE);
	g_object_unref(d->image);
	d->image = NULL;
	d->handler = 0;
}

bool php_vips_deadline_passed(php_vips_deadline *d)
{
	if (d->deadline_us != 0 && g_get_monotonic_time() >= d->deadline_us) {
		g_atomic_int_set(&d->timed_out, 1);
	}
	return g_atomic_int_get(&d->timed_out) != 0;
}
