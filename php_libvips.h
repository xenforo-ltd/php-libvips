#ifndef PHP_LIBVIPS_H
#define PHP_LIBVIPS_H

#include "php.h"
#include "zend_exceptions.h"
#include <vips/vips.h>

extern zend_module_entry libvips_module_entry;
#define phpext_libvips_ptr (&libvips_module_entry)

#define PHP_VIPS_VERSION "0.2.0"

#if defined(ZTS) && defined(COMPILE_DL_LIBVIPS)
ZEND_TSRMLS_CACHE_EXTERN()
#endif

ZEND_BEGIN_MODULE_GLOBALS(vips)
char *fail_on;
uint32_t allowed_load_mask, allowed_save_mask, untrusted_allowed_mask;
zend_long max_width, max_height, max_pixels, max_frames, max_total_pixels, max_input_bytes, concurrency,
	cache_max_ops, cache_max_mem, cache_max_files;
double max_eval_time;
/* INI values as configured at startup/activation; runtime ini_set() may only tighten them. */
double max_eval_time_master;
int fail_on_master;
/* Set by php_vips_per_frame() when it joins the frames of an animation; read and cleared by
 * php_vips_image_return_derived() (see php_vips_image.per_frame_join). */
bool per_frame_join_pending;
ZEND_END_MODULE_GLOBALS(vips)

ZEND_EXTERN_MODULE_GLOBALS(vips)
#define VIPS_G(v) ZEND_MODULE_GLOBALS_ACCESSOR(vips, v)

void php_vips_register_ini(int module_number, int type);
bool php_vips_runtime_started(void);
bool php_vips_runtime_ready(void);
void php_vips_runtime_shutdown(void);

/* src/runtime.c: initialises libvips once per process for operations that need it. false => exception
 * thrown. Also clears VIPS_G(per_frame_join_pending) and ends with php_vips_before_libvips_runs(). */
bool php_vips_ensure_init(void);
/* False if libvips was started in a parent process. */
bool php_vips_process_is_owner(void);
/* As above, but also throws on false. */
bool php_vips_check_process(void);
/* Everything that must hold right before libvips runs, after any PHP code a method itself may have run
 * (a user stream wrapper or filter during fromFile()'s read): libvips was started in this process, the
 * guarded environment variables have their startup values (php_vips_env_guard()), and libvips' text
 * domain is bound to no catalogue (bound back if PHP code changed it). Call it at every such point.
 * false => exception thrown. Needs libvips started. */
bool php_vips_before_libvips_runs(void);
/* Why libvips' SIMD support is (to be) turned off in this process, or NULL when it stays on (libvips
 * 8.15+ with highway). See src/compat.h, PHP_VIPS_DISABLE_ORC. Needs no initialised libvips. */
const char *php_vips_orc_disabled_reason(void);

/* src/env.c: the environment libvips and its codecs read (see there). */
typedef struct php_vips_env_saved php_vips_env_saved;
/* RINIT: copies the whole environment once per process, before any PHP code has run (again in a
 * forked child whose libvips has not started). */
void php_vips_env_snapshot(bool libvips_started);
/* MSHUTDOWN. */
void php_vips_env_snapshot_free(void);
/* With tsrm_env_lock() held, around libvips' one-time initialisation: install points environ at an
 * array of the snapshot's strings and returns what it replaced. override, when not NULL, is a
 * "NAME=value" string literal that replaces any NAME in that array. On failure it returns NULL with
 * the environment unchanged and *error set to the message for Vips\Exception. Restore puts the
 * request's environment back. */
php_vips_env_saved *php_vips_env_install(const char *override, const char **error);
void php_vips_env_restore(php_vips_env_saved *saved);
/* false, with Vips\Exception thrown, when a variable libvips or a codec reads per operation differs
 * from the snapshot (or there is no snapshot). Called by php_vips_ensure_init(). */
bool php_vips_env_guard(void);

/* Formats and loader policy. */
typedef enum {
	PHP_VIPS_JPEG,
	PHP_VIPS_PNG,
	PHP_VIPS_GIF,
	PHP_VIPS_WEBP,
	PHP_VIPS_AVIF,
	PHP_VIPS_JXL,
	PHP_VIPS_FORMAT_COUNT
} php_vips_format;

extern zend_class_entry *php_vips_format_ce, *php_vips_crop_ce, *php_vips_size_ce, *php_vips_direction_ce,
	*php_vips_blend_mode_ce;

const char *php_vips_format_name(php_vips_format f);
bool php_vips_format_from_name(const char *name, size_t len, php_vips_format *out);
bool php_vips_format_from_enum(zend_object *case_obj, php_vips_format *out);
/* Returns a new reference to the enum case object (use RETURN_OBJ / ZVAL_OBJ). */
zend_object *php_vips_format_to_enum(php_vips_format f);
/* nickname: the "vips-loader" header value or the name vips_foreign_find_load_*() returns. header is
 * only consulted for heif (accepted only when heif-compression is av1); it may be NULL. */
bool php_vips_format_from_loader(const char *nickname, VipsImage *header, php_vips_format *out);
/* The format whose loader family the nickname belongs to, by name alone (no heif compression
 * check): use it to decide whether a header may be read at all, then confirm with
 * php_vips_format_from_loader() on the header. */
bool php_vips_format_from_loader_name(const char *nickname, php_vips_format *out);
/* Whether this libvips can load or save f and the process has not blocked it (the AVIF probe runs on
 * first use). */
bool php_vips_format_available_load(php_vips_format f);
bool php_vips_format_available_save(php_vips_format f);
/* Whether the process's class block table, fixed when libvips started, lets f's loader or saver run. */
bool php_vips_format_unblocked_load(php_vips_format f);
bool php_vips_format_unblocked_save(php_vips_format f);
/* This request's load policy for f: libvips.loaders lists it, and so does libvips.allow_untrusted_loaders
 * where libvips flags its loader as untrusted. Valid once libvips has started. */
bool php_vips_format_request_allows_load(php_vips_format f);
/* For a format this request's policy allows but the process blocked: throws UnsupportedFormatException
 * saying so, after one E_WARNING with the same text for the first such refusal in the process. */
void php_vips_format_refuse_blocked(php_vips_format f, bool save);
/* For data no unblocked loader recognises: the format this request allows, but the process blocked,
 * whose loader recognises it. Rewinds source. */
bool php_vips_format_find_blocked_load(VipsSource *source, php_vips_format *out);
bool php_vips_format_can_animate(php_vips_format f);
/* The "<format>save_target" operation name. */
const char *php_vips_format_save_operation(php_vips_format f);
/* Whether a libvips error domain (the text before ": " in an error line, len bytes) belongs to a
 * loader, and which format's. *shared is set when the domain is also used by that format's saver,
 * so the error may come from either. */
bool php_vips_format_from_error_domain(const char *domain, size_t len, php_vips_format *out, bool *shared);
/* The libvips value of a Vips\Crop / Vips\Size case. false if case_obj is not one. */
bool php_vips_crop_from_enum(zend_object *case_obj, VipsInteresting *out);
bool php_vips_size_from_enum(zend_object *case_obj, VipsSize *out);
/* A Vips\Direction case. Both mirrors along both axes (a half turn). */
typedef enum { PHP_VIPS_FLIP_HORIZONTAL, PHP_VIPS_FLIP_VERTICAL, PHP_VIPS_FLIP_BOTH } php_vips_flip;
bool php_vips_direction_from_enum(zend_object *case_obj, php_vips_flip *out);
/* The libvips value of a Vips\BlendMode case. false if case_obj is not one. */
bool php_vips_blend_mode_from_enum(zend_object *case_obj, VipsBlendMode *out);
/* Call after vips_init(): block everything, then unblock the allowed formats. */
void php_vips_formats_apply_blocks(void);
/* Call after php_vips_formats_apply_blocks(), during initialisation: runs what libvips and the codecs
 * initialise on first use (loader classes and sniffers, libheif and its plugins, the AVIF probe), so
 * that it happens under the startup environment. false if the save that creates libimagequant's thread
 * pool was tried and failed: GIF and palette PNG saving are then refused (below). */
bool php_vips_formats_warm_up(void);
/* Whether GIF and palette PNG saving are refused because libimagequant's thread pool could not be
 * created at startup. php_vips_format_available_save() leaves GIF out then. */
bool php_vips_format_quantiser_refused(void);
/* Whether libvips flags the format's loader as untrusted (jxlload always, heifload from libvips 8.18.6
 * with libheif before 1.23.2), and whether the extension therefore refuses that input
 * (libvips.allow_untrusted_loaders does not list it). Valid once libvips has started. */
bool php_vips_format_loader_untrusted(php_vips_format f);
bool php_vips_format_loader_refused(php_vips_format f);
/* The loader operation's nickname ("heifload"). */
const char *php_vips_format_load_operation(php_vips_format f);

/* src/limits.c */
typedef struct {
	zend_long max_width, max_height, max_pixels, max_frames, max_total_pixels;
} php_vips_limits;

typedef enum {
	PHP_VIPS_FAIL_NONE,
	PHP_VIPS_FAIL_TRUNCATED,
	PHP_VIPS_FAIL_ERROR,
	PHP_VIPS_FAIL_WARNING
} php_vips_fail_on;

/* Parses the effective format list; warns on unknown or ineligible names. */
uint32_t php_vips_parse_format_list(const char *ini_name, const char *list);
bool php_vips_format_allowed_load(php_vips_format f);
bool php_vips_format_allowed_save(php_vips_format f);
/* libvips.allow_untrusted_loaders: whether f may be loaded even when libvips flags its loader as untrusted.
 * Only avif and jxl can be listed. */
bool php_vips_format_untrusted_allowed(php_vips_format f);
void php_vips_limits_from_ini(php_vips_limits *out);
/* A limit of 0 means unlimited. Throws LimitExceededException. */
zend_result php_vips_limits_check(const php_vips_limits *l, zend_long w, zend_long h, zend_long frames);
/* Reads the canvas size an input's own header declares, for the formats whose libvips loader allocates
 * or trusts it before php_vips_limits_check() can run on the opened header: WebP (its VP8X, VP8L or
 * VP8 chunk), and GIF where libvips uses the logical screen. Checks it as one frame against l, throwing
 * the same LimitExceededException. Call before any libvips call on bytes. Anything else (other formats,
 * formats the loader allowlist refuses or this libvips cannot load, short or malformed headers) is
 * SUCCESS: libvips' checks apply. */
zend_result php_vips_precheck_canvas(const char *bytes, size_t len, const php_vips_limits *limits);
/* The HEIF item check (src/heif_check.c): for bytes with an ftyp box first, while AVIF can be loaded,
 * throws UnsupportedFormatException naming the problem unless every item and track of the file is AV1
 * (and its structure one libheif reads the same way). Call before any libvips call on bytes that could
 * reach heifload. Anything else is SUCCESS. */
zend_result php_vips_precheck_heif(const char *bytes, size_t len);
zend_result php_vips_fail_on_parse(const char *s, php_vips_fail_on *out);

/* src/options.c */

/* Fills limits, fail_on and all_frames from the INI settings, then applies the load options array
 * (may be NULL). Options may only tighten the INI values. Reports problems as errors about
 * argument #2 ($options) of the running function: TypeError for a wrong type, ValueError otherwise. */
zend_result php_vips_load_options_parse(HashTable *options, php_vips_limits *limits,
										php_vips_fail_on *fail_on, bool *all_frames);

/* src/options.c: save options. Fills out with the defaults (libvips' own, except PNG compression 9,
 * keepIcc and stripMetadata true), then applies opts (may be NULL), validated for format f: unknown
 * keys and out-of-range values throw ValueError, wrong types TypeError. Errors name the last
 * parameter of the running method, which is $options in every method that takes save options. */
typedef struct {
	int quality, compression, effort, bitdepth;
	double dither, distance;
	bool progressive, optimize_coding, palette, lossless, keep_icc, strip_metadata;
	bool has_quality, has_distance, has_effort, has_bitdepth, has_dither;
} php_vips_save_options;

zend_result php_vips_save_options_parse(php_vips_format f, HashTable *opts, php_vips_save_options *out);

/* Encoding and save preparation. */

/* Normalises in for format f (first frame only if f cannot animate; 8-bit sRGB or b-w; JPEG
 * flattened onto white; metadata stripped as o says), then encodes it to target. Throws
 * UnsupportedFormatException when f may not or cannot be saved, DecodeException when reading the
 * input fails while the pipeline runs, TimeoutException when evaluating took longer than
 * libvips.max_eval_time, EncodeException otherwise. Borrows in and target. */
zend_result php_vips_save(VipsImage *in, VipsTarget *target, php_vips_format f,
						  const php_vips_save_options *o);
/* Throws UnsupportedFormatException (the same one php_vips_save() would) when f may not or cannot
 * be saved. Lets callers fail before they create any output. */
zend_result php_vips_save_check_format(php_vips_format f);
/* php_vips_save() to a memory target: a new string with the encoded image, or NULL with an
 * exception thrown. */
zend_string *php_vips_save_to_string(VipsImage *in, php_vips_format f, const php_vips_save_options *o);
/* A new reference to in as 8-bit sRGB or b-w, keeping any alpha (CMYK through its embedded profile,
 * 16-bit scaled down). 0 on success; -1 with a libvips error set. */
int php_vips_to_8bit_srgb(VipsImage *in, VipsImage **out);
/* A new image without metadata, except the ICC profile (if keep_icc) and the animation fields
 * (page-height, n-pages, delay, loop). NULL with a libvips error set on failure. */
VipsImage *php_vips_strip_metadata(VipsImage *in, bool keep_icc);

/* src/deadline.c: libvips.max_eval_time. Usage: php_vips_deadline_start(); img =
 * php_vips_deadline_attach(final); evaluate img; g_object_unref(img); php_vips_deadline_detach();
 * then php_vips_deadline_passed() tells whether a failure (or a late finish) was the time limit. */
typedef struct {
	gint64 deadline_us; /* g_get_monotonic_time() value; 0 => no limit */
	gint timed_out;		/* set atomically by the eval handler */
	VipsImage *image;	/* the watched private copy (owned ref) or NULL */
	gulong handler;		/* its "eval" handler id */
} php_vips_deadline;

/* Reads VIPS_G(max_eval_time); 0 means no limit. Call on the PHP thread. */
void php_vips_deadline_start(php_vips_deadline *d);
/* A new reference to the image to evaluate instead of in: with a limit, a private copy of in that
 * stops evaluating once the deadline passes; without one, in itself. in is never modified. NULL
 * with a libvips error set on failure. */
VipsImage *php_vips_deadline_attach(VipsImage *in, php_vips_deadline *d);
/* Disconnects the handler. Call on every path after attach, once evaluation has returned. */
void php_vips_deadline_detach(php_vips_deadline *d);
/* True (and recorded) when an eval point noticed the deadline or it has passed by now. The latter
 * covers evaluations too small to reach an eval point, such as a 1x1 read whose cost is a loader
 * decoding the whole image inside a single call. Call after detach. */
bool php_vips_deadline_passed(php_vips_deadline *d);

/* src/errors.c */
extern zend_class_entry *php_vips_exception_ce, *php_vips_unsupported_format_exception_ce,
	*php_vips_limit_exceeded_exception_ce, *php_vips_decode_exception_ce, *php_vips_encode_exception_ce,
	*php_vips_timeout_exception_ce;

/* Throws ce with "context: <vips error buffer>" and clears the buffer. */
void php_vips_throw_vips_error(zend_class_entry *ce, const char *context);
/* Throws ce with "context: text" (optional NUL-terminated detail text). When text holds a line
 * from PHP_VIPS_TIMEOUT_DOMAIN, throws TimeoutException instead. */
void php_vips_throw_error_text(zend_class_entry *ce, const char *context, const char *text);
/* Takes ownership of a GLib-allocated error string. */
void php_vips_throw_owned_error_text(zend_class_entry *ce, const char *context, char *text);
/* The libvips error domain for "the time limit passed while building a pipeline": code on the PHP
 * thread that is not evaluating anything (php_vips_per_frame()) sets an error in it and fails; the
 * throw helpers above turn it into a TimeoutException, whatever class the caller asked for. */
#define PHP_VIPS_TIMEOUT_DOMAIN "libvips.max_eval_time"

/* Image objects and pipeline ownership. */

/* The other inputs an Image's pixels may still be read from: the sources and buffers of the overlays
 * composite() drew in, and of their own overlays. Refcounted and shared by every Image derived from
 * the composite; only touched on the PHP thread. */
typedef struct php_vips_inputs php_vips_inputs;

typedef struct {
	VipsImage *image;		 /* owned ref */
	VipsSource *source;		 /* owned ref or NULL: lazily-read input */
	zend_string *buffer;	 /* refcounted input bytes or NULL; source may point into it */
	php_vips_inputs *inputs; /* owned ref or NULL: other inputs image reads from */
	uint32_t depth;			 /* estimated pipeline depth of image, in PHP_VIPS_DEPTH_* units */
	php_vips_format format;
	bool has_format;
	bool pristine; /* straight from fromFile/fromString: thumbnail may shrink-on-load */
	php_vips_fail_on fail_on;
	bool all_frames;
	/* image is built on a lazy per-frame join of an animation (php_vips_per_frame()). libvips copies
	 * the list of an image's source images to every image built downstream, and each per-frame
	 * operation adds sources to every frame: a per-frame operation on top of such a join costs
	 * O(frames^2) or worse to build, outside the time limit (900 one-pixel frames: sharpen twice took
	 * 61 s). Per-frame operations therefore evaluate a flagged animated input into memory first (see
	 * php_vips_image_unnest()), so joins never nest. */
	bool per_frame_join;
	zend_object std;
} php_vips_image;

extern zend_class_entry *php_vips_image_ce;

/* Call once from MINIT after php_vips_image_ce is registered. */
void php_vips_image_register_handlers(void);
php_vips_image *php_vips_image_from_obj(zend_object *obj);
/* Consumes image, including if PHP bails out while allocating the object. */
php_vips_image *php_vips_image_result(zval *return_value, VipsImage *image);
VipsFailOn php_vips_fail_on_to_vips(php_vips_fail_on level);
/*
 * Pipeline depth. libvips evaluates a pipeline by recursion, one call chain per stage, on its worker
 * threads, and frees it by recursion too: a long enough chain of operations (a watermark composited
 * in a loop, say) overflows the stack and kills the process. Every Image carries an estimate of how
 * deep its pipeline is, in units of the stack one flip() stage takes while evaluating; an operation
 * whose result would be deeper than PHP_VIPS_MAX_DEPTH evaluates it into memory first (a checkpoint),
 * which starts the count again.
 *
 * Measured on macOS (512 KB worker thread stacks), libvips 8.18.8, PHP 8.6: chains of one operation on
 * a 64x64 image, evaluated by pixelAt(), crashed after these many calls (freeing crashed later, on the
 * 8 MB main thread: composite 556, flip 3504):
 *   flip 1334, rotate(90) 1283, crop 2085, stripMetadata 2085, rotate(0.5)+crop 303, resize 221,
 *   thumbnail 175, composite 143 (108 on a 3-frame animation), multiplyAlpha 334, multiplyAlpha+flatten
 *   195, multiplyAlpha+flatten+addAlpha 195, toColourspace lab/srgb 173, grey16/srgb 203, cmyk/srgb
 *   483, sharpen 43. Measured later, with flip at 1288: blur 167 (90 with alpha), embed 1241 (421 with
 *   the image off the canvas).
 * The costs below are 1334 / calls, rounded up with room to spare, so every one of those chains
 * crashes beyond 1600 units. The limit is a twelfth of that, under the "a third" the design asks for,
 * because musl's (Alpine's) default thread stack is 128 KB, a quarter of macOS's: there it still
 * leaves three times the room. glibc's default is 8 MB.
 */
#define PHP_VIPS_MAX_DEPTH 128
#define PHP_VIPS_DEPTH_LOAD 2
#define PHP_VIPS_DEPTH_BLANK 2
#define PHP_VIPS_DEPTH_FLIP 2
#define PHP_VIPS_DEPTH_CROP 1
#define PHP_VIPS_DEPTH_ROT 2
#define PHP_VIPS_DEPTH_ROTATE 6
#define PHP_VIPS_DEPTH_AUTOROT 3
#define PHP_VIPS_DEPTH_RESIZE 8
#define PHP_VIPS_DEPTH_THUMBNAIL 10
#define PHP_VIPS_DEPTH_COMPOSITE 12
#define PHP_VIPS_DEPTH_MULTIPLY_ALPHA 5
#define PHP_VIPS_DEPTH_FLATTEN 6
#define PHP_VIPS_DEPTH_ADD_ALPHA 1
#define PHP_VIPS_DEPTH_COLOURSPACE 10
#define PHP_VIPS_DEPTH_SHARPEN 40
#define PHP_VIPS_DEPTH_BLUR 16
#define PHP_VIPS_DEPTH_EMBED 4
#define PHP_VIPS_DEPTH_STRIP 1
/* What php_vips_per_frame() adds for an animation (split, join, metadata copy). */
#define PHP_VIPS_DEPTH_PER_FRAME 4

/* depth + cost, plus PHP_VIPS_DEPTH_PER_FRAME when in (the operation's input) is an animation that
 * the operation splits into frames. */
uint32_t php_vips_depth(uint32_t depth, uint32_t cost, VipsImage *in, bool per_frame);

/* Wraps a new VipsImage (takes ownership) as a derived Image of parent: copies format, addrefs
 * source, buffer and inputs, pristine=false. depth is the new pipeline's estimated depth (see
 * php_vips_depth()): beyond PHP_VIPS_MAX_DEPTH, out is evaluated into memory now, under
 * libvips.max_eval_time, and the new Image starts again at depth 1. FAILURE with an exception thrown
 * (TimeoutException, or DecodeException when the input cannot be read) and out released. */
zend_result php_vips_image_return_derived(zval *return_value, php_vips_image *parent, VipsImage *out,
										  uint32_t depth);
/* For an image (made by php_vips_image_return_derived()) that also reads from other: keeps other's
 * source and buffer, and its inputs, alive for as long as image. */
void php_vips_image_keep_inputs(php_vips_image *image, php_vips_image *other);
/* Call before a per-frame operation on image. If image is an animation built on a per-frame join, it
 * is evaluated into memory now, under libvips.max_eval_time, and image holds the result instead (the
 * same pixels and metadata, depth 1, no join). Also clears the pending-join flag the operation's own
 * php_vips_per_frame() calls will set. FAILURE with an exception thrown (TimeoutException, or
 * DecodeException when the input cannot be read); image is then unchanged. */
zend_result php_vips_image_unnest(php_vips_image *image);
/* in evaluated into a new memory image that stands alone: no progress link back to in, and its ICC
 * profile is its own copy. NULL with a libvips error set. in is not taken over. */
VipsImage *php_vips_copy_memory(VipsImage *in);
int php_vips_orientation(VipsImage *image);
/* The Image behind $this (pass ZEND_THIS), or NULL with an Error thrown if it holds no image. */
php_vips_image *php_vips_image_this(zval *this_ptr);

/* src/animation.c: animations are one tall image of frames stacked top to bottom. */
typedef int (*php_vips_frame_fn)(VipsImage *frame, VipsImage **out, void *ctx);
/* The height of one frame: page-height when it is positive and divides the height evenly, else the
 * whole height (a still). */
int php_vips_page_height(VipsImage *in);
/* height / php_vips_page_height(): 1 for a still. */
int php_vips_frame_count(VipsImage *in);
/* Applies fn (0 on success, -1 with a libvips error set) to every frame of in (borrowed) and stacks
 * the results again; every result must have the same size. A still is passed to fn whole. Returns a
 * new image with page-height, n-pages, delay and loop set for the new frames; NULL with a libvips
 * error set on failure. Lazy: nothing is evaluated. Building is checked against libvips.max_eval_time
 * between frames: once it has passed, fails with an error in PHP_VIPS_TIMEOUT_DOMAIN. Joining an
 * animation sets VIPS_G(per_frame_join_pending). */
VipsImage *php_vips_per_frame(VipsImage *in, php_vips_frame_fn fn, void *ctx);

/* src/colour.c */

/* Parses a colour argument (a string or a list of 3 or 4 ints) into rgba, each 0-255. Strings: the
 * lowercase names white, black and transparent, or #rgb, #rrggbb and #rrggbbaa (hex digits in either
 * case). has_alpha tells whether the colour carries its own alpha (4-element list, #rrggbbaa,
 * transparent); otherwise rgba[3] is 255. Reports problems against argument arg_num of the running
 * function: TypeError for non-integer list elements, ValueError for anything else. */
zend_result php_vips_parse_colour(zval *value, double rgba[4], bool *has_alpha, uint32_t arg_num);

/* src/io.c */

/* Opens path through PHP's stream layer (open_basedir and stream wrappers apply) and reads it all
 * into memory on the PHP thread, honouring libvips.max_input_bytes. The caller owns the returned
 * zend_string and must release it. libvips never sees the path, a descriptor or the stream.
 * Returns NULL with an exception on failure. */
zend_string *php_vips_read_path(const char *path, size_t path_len);

/* Saves img to path (borrowed) for writeToFile(). The image is always encoded into memory first. A
 * plain file (no wrapper, or file://) must be absent or a regular file PHP could write; the bytes
 * go to a new temporary file in the target's directory, which then replaces the target in one
 * rename(): readers see the old file or the new one, never a partial one, and a failure leaves an
 * existing target untouched. open_basedir applies to the target and to the temporary file. Any
 * other stream wrapper gets the bytes written through PHP's stream layer. All I/O happens on the
 * PHP thread. FAILURE with an exception thrown. */
zend_result php_vips_write_path(VipsImage *img, const char *path, size_t path_len, php_vips_format f,
								const php_vips_save_options *o);

/* Vips\Image method declarations for the implementation files. Only vips.c includes vips_arginfo.h. */
ZEND_METHOD(Vips_Image, __construct);
ZEND_METHOD(Vips_Image, fromFile);
ZEND_METHOD(Vips_Image, fromString);
ZEND_METHOD(Vips_Image, width);
ZEND_METHOD(Vips_Image, height);
ZEND_METHOD(Vips_Image, frames);
ZEND_METHOD(Vips_Image, format);
ZEND_METHOD(Vips_Image, hasAlpha);
ZEND_METHOD(Vips_Image, bands);
ZEND_METHOD(Vips_Image, orientation);
ZEND_METHOD(Vips_Image, frameDelays);
ZEND_METHOD(Vips_Image, loopCount);
ZEND_METHOD(Vips_Image, hasIccProfile);
ZEND_METHOD(Vips_Image, colourspace);
ZEND_METHOD(Vips_Image, thumbnail);
ZEND_METHOD(Vips_Image, resize);
ZEND_METHOD(Vips_Image, crop);
ZEND_METHOD(Vips_Image, embed);
ZEND_METHOD(Vips_Image, rotate);
ZEND_METHOD(Vips_Image, flip);
ZEND_METHOD(Vips_Image, autoOrient);
ZEND_METHOD(Vips_Image, composite);
ZEND_METHOD(Vips_Image, multiplyAlpha);
ZEND_METHOD(Vips_Image, flatten);
ZEND_METHOD(Vips_Image, addAlpha);
ZEND_METHOD(Vips_Image, toColourspace);
ZEND_METHOD(Vips_Image, sharpen);
ZEND_METHOD(Vips_Image, blur);
ZEND_METHOD(Vips_Image, stripMetadata);
ZEND_METHOD(Vips_Image, blank);
ZEND_METHOD(Vips_Image, pixelAt);
ZEND_METHOD(Vips_Image, writeToFile);
ZEND_METHOD(Vips_Image, writeToString);

#endif /* PHP_LIBVIPS_H */
