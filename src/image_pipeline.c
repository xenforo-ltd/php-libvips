#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"
#include "zend_exceptions.h"

#include "image_pipeline.h"

uint32_t php_vips_depth(uint32_t depth, uint32_t cost, VipsImage *in, bool per_frame)
{
	uint64_t total = (uint64_t)depth + cost;

	if (per_frame && php_vips_frame_count(in) > 1) {
		total += PHP_VIPS_DEPTH_PER_FRAME;
	}
	return total > UINT32_MAX ? UINT32_MAX : (uint32_t)total;
}

VipsImage *php_vips_copy_memory(VipsImage *in)
{
	VipsImage *mem = vips_image_copy_memory(in);
	const void *icc = NULL;
	size_t icc_len = 0;

	if (mem == NULL) {
		return NULL;
	}
	/* The copy was made downstream of in and points at it for progress (without a reference): unhook
	 * it before in goes, so pipelines built on it report only to their own deadline. */
	vips_image_set_progress(mem, FALSE);
	/* libvips can attach a profile it does not own: vips_thumbnail() of a CMYK image without one
	 * tags the result with the fallback CMYK profile straight from the profile_load operation's
	 * blob (seen with 8.18). The pipeline holds that operation; once only the copy is left (with the
	 * operation cache off, libvips.cache_max_ops=0), the blob is freed and the profile dangles. Copy it
	 * while in is alive. */
	if (vips_image_get_typeof(mem, VIPS_META_ICC_NAME) != 0) {
		if (vips_image_get_blob(mem, VIPS_META_ICC_NAME, &icc, &icc_len) == 0) {
			vips_image_set_blob_copy(mem, VIPS_META_ICC_NAME, icc, icc_len);
		} else {
			vips_error_clear();
		}
	}
	return mem;
}

/* in evaluated into memory, under libvips.max_eval_time: an image with no pipeline behind it. Keeps the
 * metadata (animation fields included). Takes over in. NULL with an exception thrown. */
VipsImage *php_vips_image_checkpoint(VipsImage *in)
{
	php_vips_deadline deadline;
	VipsImage *watched;
	VipsImage *mem = NULL;

	vips_error_clear();
	php_vips_deadline_start(&deadline);
	watched = php_vips_deadline_attach(in, &deadline);
	g_object_unref(in);
	if (watched != NULL) {
		mem = php_vips_copy_memory(watched);
		g_object_unref(watched);
	}
	php_vips_deadline_detach(&deadline);
	/* Whatever per-frame join the pipeline held is gone. */
	VIPS_G(per_frame_join_pending) = false;

	if (php_vips_deadline_passed(&deadline)) {
		VIPS_UNREF(mem);
		vips_error_clear();
		zend_throw_exception(php_vips_timeout_exception_ce, "Image processing exceeded libvips.max_eval_time",
							 0);
		return NULL;
	}
	if (mem == NULL) {
		php_vips_throw_vips_error(php_vips_decode_exception_ce, "Unable to evaluate image");
		return NULL;
	}
	return mem;
}

zend_result php_vips_image_unnest(php_vips_image *image)
{
	VipsImage *mem;

	VIPS_G(per_frame_join_pending) = false;
	if (!image->per_frame_join || php_vips_frame_count(image->image) <= 1) {
		return SUCCESS;
	}
	g_object_ref(image->image);
	mem = php_vips_image_checkpoint(image->image);
	if (mem == NULL) {
		return FAILURE;
	}
	/* The same pixels and metadata: the Image's value does not change, only how it is held. Its
	 * sources and buffers stay referenced (harmless; they go with the Image). */
	g_object_unref(image->image);
	image->image = mem;
	image->depth = 1;
	image->per_frame_join = false;
	return SUCCESS;
}
