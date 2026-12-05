#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php_libvips.h"
#include "compat.h"
#include "format_table.h"

/*
 * Operation names do not prove AV1 codec support. Once per process, probe an 8x8 AV1 encode for
 * saving and a real decode for loading, falling back to the embedded AVIF when encoding is unavailable
 * or its output cannot be decoded. Requires vips_init(). Even sides avoid libheif 1.12 writing an
 * odd-sized clean-aperture box it then refuses to read, which would hide a working decoder.
 */
/* 1x1 AV1 AVIF, generated with:
 * vips copy one.png one.avif[compression=av1,effort=0,keep=none] */
static const unsigned char avif_probe_image[] = {
	0x00, 0x00, 0x00, 0x1c, 0x66, 0x74, 0x79, 0x70, 0x61, 0x76, 0x69, 0x66, 0x00, 0x00, 0x00, 0x00, 0x6d,
	0x69, 0x66, 0x31, 0x61, 0x76, 0x69, 0x66, 0x6d, 0x69, 0x61, 0x66, 0x00, 0x00, 0x00, 0xd6, 0x6d, 0x65,
	0x74, 0x61, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x21, 0x68, 0x64, 0x6c, 0x72, 0x00, 0x00, 0x00,
	0x00, 0x00, 0x00, 0x00, 0x00, 0x70, 0x69, 0x63, 0x74, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00,
	0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x22, 0x69, 0x6c, 0x6f, 0x63, 0x00, 0x00, 0x00, 0x00,
	0x44, 0x40, 0x00, 0x01, 0x00, 0x01, 0x00, 0x00, 0x00, 0x00, 0x00, 0xfa, 0x00, 0x01, 0x00, 0x00, 0x00,
	0x00, 0x00, 0x00, 0x00, 0x21, 0x00, 0x00, 0x00, 0x23, 0x69, 0x69, 0x6e, 0x66, 0x00, 0x00, 0x00, 0x00,
	0x00, 0x01, 0x00, 0x00, 0x00, 0x15, 0x69, 0x6e, 0x66, 0x65, 0x02, 0x00, 0x00, 0x00, 0x00, 0x01, 0x00,
	0x00, 0x61, 0x76, 0x30, 0x31, 0x00, 0x00, 0x00, 0x00, 0x0e, 0x70, 0x69, 0x74, 0x6d, 0x00, 0x00, 0x00,
	0x00, 0x00, 0x01, 0x00, 0x00, 0x00, 0x56, 0x69, 0x70, 0x72, 0x70, 0x00, 0x00, 0x00, 0x38, 0x69, 0x70,
	0x63, 0x6f, 0x00, 0x00, 0x00, 0x0c, 0x61, 0x76, 0x31, 0x43, 0x81, 0x00, 0x0c, 0x00, 0x00, 0x00, 0x00,
	0x14, 0x69, 0x73, 0x70, 0x65, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x01, 0x00, 0x00, 0x00, 0x01,
	0x00, 0x00, 0x00, 0x10, 0x70, 0x69, 0x78, 0x69, 0x00, 0x00, 0x00, 0x00, 0x03, 0x08, 0x08, 0x08, 0x00,
	0x00, 0x00, 0x16, 0x69, 0x70, 0x6d, 0x61, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x01, 0x00, 0x01,
	0x03, 0x81, 0x02, 0x03, 0x00, 0x00, 0x00, 0x29, 0x6d, 0x64, 0x61, 0x74, 0x12, 0x00, 0x0a, 0x08, 0x18,
	0x00, 0x06, 0x88, 0x08, 0x68, 0x34, 0x20, 0x32, 0x13, 0x19, 0x47, 0x87, 0x86, 0x21, 0x87, 0x9e, 0x79,
	0xe6, 0x82, 0x40, 0x00, 0x90, 0x40, 0xc9, 0x1c, 0x61, 0x42, 0xbe};

/*
 * Loaders libvips flags as untrusted (VIPS_OPERATION_UNTRUSTED, libvips 8.13 and later): jxlload always,
 * heifload from 8.18.6 when libheif is older than 1.23.2 ("heifload: tag as UNTRUSTED for libheif
 * before 1.23.2"). The flag is on the class, and the buffer and source loaders inherit it. Such a
 * loader stays blocked, and its format is not loadable, unless libvips.allow_untrusted_loaders lists it.
 */
static bool loader_untrusted[PHP_VIPS_FORMAT_COUNT];
static bool loader_blocked_untrusted[PHP_VIPS_FORMAT_COUNT];
/* Whether libvips.loaders listed the format when libvips started (the opt-in is loader_blocked_untrusted). */
static bool loader_listed_at_start[PHP_VIPS_FORMAT_COUNT];
/*
 * The process's class block table: whether each format's loader and saver classes are unblocked. libvips
 * applies vips_operation_block_set() once, so these are fixed when libvips starts in the process (by the
 * policy of the request that started it) and are written only then, inside the g_once in
 * src/runtime.c, before any request can read them. A later request's policy can refuse more formats
 * (php_vips_format_allowed_*()), but cannot enable more. Its policy can be wider than the one libvips
 * started with: mod_php per-vhost values and php.ini [HOST=] and [PATH=] sections apply to one request,
 * and FPM's PHP_VALUE and PHP_ADMIN_VALUE replace the worker's master value, which then stays until
 * another request replaces it or the worker is recycled. Such a format is left out of the format lists
 * and refused with php_vips_format_refuse_blocked(). The same holds on libvips 8.12, which has no block
 * table: the extension then refuses it alone, as it never initialised the format (its classes and
 * codecs, the AVIF probe, the quantiser) under the startup environment.
 */
static bool loader_unblocked[PHP_VIPS_FORMAT_COUNT];
static bool saver_unblocked[PHP_VIPS_FORMAT_COUNT];

/* Set by the first request in the process that php_vips_format_refuse_blocked() refuses. */
static gint blocked_warned;

/* Set at startup when the warm-up save that creates libimagequant's thread pool failed (below): the
 * pool would then be made at the first GIF or palette PNG save, under that request's environment and
 * without the size src/runtime.c gives it, so those saves are refused for the life of the process. */
static bool quantiser_refused;

static GOnce avif_probe_once = G_ONCE_INIT;
static gboolean avif_can_load;
static gboolean avif_can_save;

static bool avif_probe_decode(const void *data, size_t len)
{
	VipsImage *image = vips_image_new_from_buffer(data, len, "", NULL);
	size_t size = 0;
	void *pixels;

	if (image == NULL) {
		return false;
	}
	/* Header parsing can succeed without a decoder; force a real decode. */
	pixels = vips_image_write_to_memory(image, &size);
	g_object_unref(image);
	if (pixels == NULL) {
		return false;
	}
	g_free(pixels);
	return true;
}

static gpointer avif_probe(gpointer data)
{
	VipsImage *black = NULL;
	VipsImage *pixel = NULL;
	void *encoded = NULL;
	size_t encoded_len = 0;

	(void)data;

	/* Tagged sRGB, as every image the extension saves is: vips_black() makes a "multiband" image,
	 * which heifsave refuses in libvips 8.16 ("Unsupported interpretation"). */
	if (vips_black(&black, 8, 8, "bands", 3, NULL) == 0) {
		if (vips_copy(black, &pixel, "interpretation", VIPS_INTERPRETATION_sRGB, NULL) == 0) {
			if (vips_heifsave_buffer(pixel, &encoded, &encoded_len, "compression",
									 VIPS_FOREIGN_HEIF_COMPRESSION_AV1, NULL) == 0) {
				avif_can_save = true;
			}
			g_object_unref(pixel);
		}
		g_object_unref(black);
	}

	avif_can_load = (avif_can_save && avif_probe_decode(encoded, encoded_len)) ||
					avif_probe_decode(avif_probe_image, sizeof(avif_probe_image));
	g_free(encoded);

	/* Failed probes leave text behind; it must not leak into a later, unrelated error. */
	vips_error_clear();
	return NULL;
}

bool php_vips_format_unblocked_load(php_vips_format f)
{
	return loader_unblocked[f];
}

bool php_vips_format_unblocked_save(php_vips_format f)
{
	return saver_unblocked[f];
}

bool php_vips_format_request_allows_load(php_vips_format f)
{
	return php_vips_format_allowed_load(f) && (!loader_untrusted[f] || php_vips_format_untrusted_allowed(f));
}

void php_vips_format_refuse_blocked(php_vips_format f, bool save)
{
	char message[224];
	const char *settings;

	/* Name every setting the startup policy lacked for this format: libvips.loaders, the untrusted opt-in
	 * (libvips.allow_untrusted_loaders, for a loader libvips flags), or both. */
	if (save) {
		settings = "libvips.savers";
	} else if (!loader_blocked_untrusted[f]) {
		settings = "libvips.loaders";
	} else if (loader_listed_at_start[f]) {
		settings = "libvips.allow_untrusted_loaders";
	} else {
		settings = "libvips.loaders and libvips.allow_untrusted_loaders";
	}
	snprintf(message, sizeof(message),
			 "Format %s is enabled by %s for this request but was not enabled when libvips started in "
			 "this process",
			 php_vips_format_name(f), settings);
	/* Once per process, so the error log says why without filling up. Before the exception: PHP does
	 * not call a user error handler while one is pending, and an exception the handler throws becomes
	 * this one's previous exception. */
	if (g_atomic_int_compare_and_exchange(&blocked_warned, 0, 1)) {
		php_error_docref(NULL, E_WARNING, "%s", message);
	}
	zend_throw_exception(php_vips_unsupported_format_exception_ce, message, 0);
}

bool php_vips_format_find_blocked_load(VipsSource *source, php_vips_format *out)
{
	for (int i = 0; i < PHP_VIPS_FORMAT_COUNT; i++) {
		php_vips_format f = (php_vips_format)i;
		char nickname[64];
		GType type;
		VipsForeignLoadClass *load_class;
		bool match = false;

		if (!php_vips_format_request_allows_load(f) || loader_unblocked[f]) {
			continue;
		}
		snprintf(nickname, sizeof(nickname), "%s_source", php_vips_formats[f].load_op);
		type = vips_type_find("VipsForeignLoad", nickname);
		if (type == 0) {
			continue;
		}
		/* The class was initialised at startup, with every other loader class
		 * (php_vips_formats_warm_up()): this runs its signature check and nothing else. */
		load_class = VIPS_FOREIGN_LOAD_CLASS(g_type_class_ref(type));
		if (load_class->is_a_source != NULL && vips_source_rewind(source) == 0) {
			match = load_class->is_a_source(source) != FALSE;
		}
		g_type_class_unref(load_class);
		vips_error_clear();
		if (match) {
			*out = f;
			return true;
		}
	}
	return false;
}

bool php_vips_format_available_load(php_vips_format f)
{
	/* Unblocked first: the AVIF probe must not run for a format the process blocked. */
	if (!loader_unblocked[f] || php_vips_format_loader_refused(f) ||
		vips_type_find("VipsOperation", php_vips_formats[f].load_op) == 0) {
		return false;
	}
	if (f == PHP_VIPS_AVIF) {
		g_once(&avif_probe_once, avif_probe, NULL);
		return avif_can_load;
	}
	return true;
}

bool php_vips_format_quantiser_refused(void)
{
	return quantiser_refused;
}

bool php_vips_format_available_save(php_vips_format f)
{
	if (!saver_unblocked[f] || vips_type_find("VipsOperation", php_vips_formats[f].save_op) == 0 ||
		(f == PHP_VIPS_GIF && quantiser_refused)) {
		return false;
	}
	if (f == PHP_VIPS_AVIF) {
		g_once(&avif_probe_once, avif_probe, NULL);
		return avif_can_save;
	}
	return true;
}

/* A 2 x 2 sRGB image of frames 2 x 1 pixels high (page-height), or NULL. */
static VipsImage *php_vips_warm_up_image(int frames)
{
	VipsImage *black = NULL;
	VipsImage *image = NULL;

	if (vips_black(&black, 2, 2, "bands", 3, NULL) != 0) {
		return NULL;
	}
	if (vips_copy(black, &image, "interpretation", VIPS_INTERPRETATION_sRGB, NULL) == 0 && frames > 1) {
		vips_image_set_int(image, "page-height", 2 / frames);
	}
	g_object_unref(black);
	return image;
}

/*
 * libimagequant 4 (written in Rust) quantises every GIF frame, and PNGs saved with a palette, on a
 * rayon thread pool that it creates at its first use. rayon reads RAYON_NUM_THREADS and
 * RAYON_RS_NUM_CPUS then, and Rust's std reads RUST_MIN_STACK at the first thread it spawns: so PHP
 * code that set them before the first save chose the size of the pool (3000 made 3,011 threads in the
 * worker) or made rayon panic, which aborts the worker. Encode a 2-frame GIF in memory, here, while
 * the startup environment is in place, and discard it: the pool is made, and the values cached, now.
 * The variables are guarded too (src/env.c).
 */
static bool php_vips_warm_up_gif_save(void)
{
	VipsImage *image = php_vips_warm_up_image(2);
	void *encoded = NULL;
	size_t len = 0;
	bool saved = false;

	if (image != NULL) {
		saved = vips_gifsave_buffer(image, &encoded, &len, NULL) == 0;
		g_free(encoded);
		g_object_unref(image);
	}
	vips_error_clear();
	return saved;
}

/* The same through pngsave's palette, for a server that saves PNG but not GIF. */
static bool php_vips_warm_up_palette_save(void)
{
	VipsImage *image = php_vips_warm_up_image(1);
	void *encoded = NULL;
	size_t len = 0;
	bool saved = false;

	if (image != NULL) {
		saved = vips_pngsave_buffer(image, &encoded, &len, "palette", TRUE, NULL) == 0;
		g_free(encoded);
		g_object_unref(image);
	}
	vips_error_clear();
	return saved;
}

bool php_vips_formats_warm_up(void)
{
	/* Force loader classes and sniffers to initialise under the startup environment: heifload's
	 * class_init calls heif_init(), which reads LIBHEIF_PLUGIN_PATH and loads plugins. */
	static const unsigned char nothing[64] = {0};
	VipsSource *source = vips_source_new_from_memory(nothing, sizeof(nothing));

	if (source != NULL) {
		(void)vips_foreign_find_load_source(source);
		g_object_unref(source);
	}
	vips_error_clear();

	/* Probe AV1 here too: libvips 8.12 may defer heif_init() until codec lookup, and libaom reads
	 * AOM_SIMD_CAPS on first use. */
	if (php_vips_format_allowed_load(PHP_VIPS_AVIF) || php_vips_format_allowed_save(PHP_VIPS_AVIF)) {
		(void)php_vips_format_available_load(PHP_VIPS_AVIF);
		(void)php_vips_format_available_save(PHP_VIPS_AVIF);
	}

	/* libimagequant's thread pool (sized by src/runtime.c:php_vips_size_rayon_pool()). */
	if (php_vips_format_available_save(PHP_VIPS_GIF)) {
		quantiser_refused = !php_vips_warm_up_gif_save();
	} else if (php_vips_format_available_save(PHP_VIPS_PNG)) {
		quantiser_refused = !php_vips_warm_up_palette_save();
	}
#ifdef PHP_VIPS_TEST_ENV_INSTALL_FAILURE
	/* PHP_VIPS_TEST_WARM_UP_FAILURE=1 at startup: the warm-up save failed. */
	if (g_strcmp0(getenv("PHP_VIPS_TEST_WARM_UP_FAILURE"), "1") == 0) {
		quantiser_refused = true;
	}
#endif
	return !quantiser_refused;
}

static bool php_vips_operation_untrusted(const char *nickname)
{
#if PHP_VIPS_HAVE_BLOCK_API
	GType type = vips_type_find("VipsOperation", nickname);
	VipsOperationClass *operation_class;
	bool untrusted;

	if (type == 0) {
		return false;
	}
	operation_class = VIPS_OPERATION_CLASS(g_type_class_ref(type));
	untrusted = (operation_class->flags & VIPS_OPERATION_UNTRUSTED) != 0;
	g_type_class_unref(operation_class);
	return untrusted;
#else
	(void)nickname;
	return false;
#endif
}

bool php_vips_format_loader_untrusted(php_vips_format f)
{
	return loader_untrusted[f];
}

bool php_vips_format_loader_refused(php_vips_format f)
{
	return loader_blocked_untrusted[f] || (loader_untrusted[f] && !php_vips_format_untrusted_allowed(f));
}

void php_vips_formats_apply_blocks(void)
{
	/* Respect libvips' verdict on each loader unless the operator allowed it
	 * (libvips.allow_untrusted_loaders): the format's input is then refused, and its loader class stays
	 * blocked. */
	for (int i = 0; i < PHP_VIPS_FORMAT_COUNT; i++) {
		char nickname[64];
		bool untrusted = php_vips_operation_untrusted(php_vips_formats[i].load_op);

		snprintf(nickname, sizeof(nickname), "%s_source", php_vips_formats[i].load_op);
		untrusted = untrusted || php_vips_operation_untrusted(nickname);
		snprintf(nickname, sizeof(nickname), "%s_buffer", php_vips_formats[i].load_op);
		untrusted = untrusted || php_vips_operation_untrusted(nickname);
		loader_untrusted[i] = untrusted;
		loader_blocked_untrusted[i] = untrusted && !php_vips_format_untrusted_allowed((php_vips_format)i);
	}

	php_vips_block_untrusted(TRUE);
	php_vips_operation_block("VipsForeignLoad", TRUE);
	php_vips_operation_block("VipsForeignSave", TRUE);

	for (int i = 0; i < PHP_VIPS_FORMAT_COUNT; i++) {
		loader_listed_at_start[i] = php_vips_format_allowed_load((php_vips_format)i);
		loader_unblocked[i] = loader_listed_at_start[i] && !loader_blocked_untrusted[i];
		saver_unblocked[i] = php_vips_format_allowed_save((php_vips_format)i);
		/* unblock[] lists load classes first, then save classes ("Save" in the name). */
		for (int j = 0; php_vips_formats[i].unblock[j] != NULL; j++) {
			bool is_save = strstr(php_vips_formats[i].unblock[j], "Save") != NULL;
			if (is_save ? saver_unblocked[i] : loader_unblocked[i]) {
				php_vips_operation_block(php_vips_formats[i].unblock[j], FALSE);
			}
		}
	}
	/*
	 * Large random-access loads may decode through libvips' native ".v" disc temp files. Their internal
	 * write uses the native file saver, so unblock that saver alone; its _target sibling and the
	 * untrusted vipsload loader stay blocked. User-visible loads and saves remain governed by our allowlists.
	 */
	php_vips_operation_block("VipsForeignSaveVipsFile", FALSE);

	/* Unknown class names may leave a message behind; never let it leak into later errors. */
	vips_error_clear();
}
