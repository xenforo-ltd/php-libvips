#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"
#include "zend_exceptions.h"

#include "image_pipeline.h"

zend_class_entry *php_vips_image_ce;
static zend_object_handlers php_vips_image_handlers;

/* ---- other inputs ----------------------------------------------------------------------- */

typedef struct {
	VipsSource *source;	 /* owned ref or NULL */
	zend_string *buffer; /* owned ref or NULL */
} php_vips_input;

struct php_vips_inputs {
	uint32_t refcount;
	uint32_t count;
	php_vips_input items[];
};

static void php_vips_inputs_release(php_vips_inputs *inputs, bool owner)
{
	if (inputs == NULL || --inputs->refcount > 0) {
		return;
	}
	for (uint32_t i = 0; i < inputs->count; i++) {
		if (owner) {
			VIPS_UNREF(inputs->items[i].source);
		}
		if (inputs->items[i].buffer != NULL) {
			zend_string_release(inputs->items[i].buffer);
		}
	}
	efree(inputs);
}

/* Whether image already reads source and buffer, as its own or through its inputs (or there is
 * nothing to read). */
static bool php_vips_inputs_known(const php_vips_image *image, VipsSource *source, zend_string *buffer)
{
	if ((source == NULL && buffer == NULL) || (source == image->source && buffer == image->buffer)) {
		return true;
	}
	for (uint32_t i = 0; image->inputs != NULL && i < image->inputs->count; i++) {
		if (image->inputs->items[i].source == source && image->inputs->items[i].buffer == buffer) {
			return true;
		}
	}
	return false;
}

/* Appends source and buffer (borrowed) to list, which has room, unless image or list already has
 * them: repeated composites of one overlay hold it once. */
static void php_vips_inputs_add(php_vips_inputs *list, const php_vips_image *image, VipsSource *source,
								zend_string *buffer)
{
	if (php_vips_inputs_known(image, source, buffer)) {
		return;
	}
	for (uint32_t i = 0; i < list->count; i++) {
		if (list->items[i].source == source && list->items[i].buffer == buffer) {
			return;
		}
	}
	if (source != NULL) {
		g_object_ref(source);
	}
	if (buffer != NULL) {
		zend_string_addref(buffer);
	}
	list->items[list->count].source = source;
	list->items[list->count].buffer = buffer;
	list->count++;
}

void php_vips_image_keep_inputs(php_vips_image *image, php_vips_image *other)
{
	php_vips_inputs *old = image->inputs;
	uint32_t old_count = old != NULL ? old->count : 0;
	uint32_t other_count = other->inputs != NULL ? other->inputs->count : 0;
	php_vips_inputs *merged;
	bool all_known = php_vips_inputs_known(image, other->source, other->buffer);

	for (uint32_t i = 0; all_known && i < other_count; i++) {
		all_known =
			php_vips_inputs_known(image, other->inputs->items[i].source, other->inputs->items[i].buffer);
	}
	/* Nothing new: image goes on sharing its list (a list never changes once shared). */
	if (all_known) {
		return;
	}

	/* A new list: the old one may be shared with other Images. Counts are bounded by the number of
	 * inputs alive; safe_emalloc() checks the size anyway. */
	merged =
		safe_emalloc((size_t)old_count + other_count + 1, sizeof(php_vips_input), sizeof(php_vips_inputs));
	merged->refcount = 1;
	merged->count = 0;
	image->inputs = NULL; /* so php_vips_inputs_add() checks against image's own input and merged only */
	for (uint32_t i = 0; i < old_count; i++) {
		php_vips_inputs_add(merged, image, old->items[i].source, old->items[i].buffer);
	}
	php_vips_inputs_add(merged, image, other->source, other->buffer);
	for (uint32_t i = 0; i < other_count; i++) {
		php_vips_inputs_add(merged, image, other->inputs->items[i].source, other->inputs->items[i].buffer);
	}
	php_vips_inputs_release(old, true);
	image->inputs = merged;
}

/* ---- object ----------------------------------------------------------------------------- */

php_vips_image *php_vips_image_from_obj(zend_object *obj)
{
	return (php_vips_image *)((char *)obj - offsetof(php_vips_image, std));
}

php_vips_image *php_vips_image_result(zval *return_value, VipsImage *image)
{
	zend_try
	{
		object_init_ex(return_value, php_vips_image_ce);
	}
	zend_catch
	{
		g_object_unref(image);
		zend_bailout();
	}
	zend_end_try();

	php_vips_image *intern = php_vips_image_from_obj(Z_OBJ_P(return_value));
	intern->image = image;
	return intern;
}

static zend_object *php_vips_image_create(zend_class_entry *ce)
{
	/* zend_object_alloc() zeroes everything before std: image, source and buffer start NULL. */
	php_vips_image *intern = zend_object_alloc(sizeof(php_vips_image), ce);

	zend_object_std_init(&intern->std, ce);
	object_properties_init(&intern->std, ce);
	intern->std.handlers = &php_vips_image_handlers;
	return &intern->std;
}

static void php_vips_image_free(zend_object *obj)
{
	php_vips_image *intern = php_vips_image_from_obj(obj);

	bool owner = php_vips_process_is_owner();

	/* A forked child releases only PHP memory. Unreffing inherited GObjects could take a lock
	 * held by a thread that did not survive the fork. In the owner, unref the image before its
	 * source, and the source before releasing its backing buffer. */
	if (owner) {
		VIPS_UNREF(intern->image);
		VIPS_UNREF(intern->source);
	}
	if (intern->buffer != NULL) {
		zend_string_release(intern->buffer);
		intern->buffer = NULL;
	}
	php_vips_inputs_release(intern->inputs, owner);
	intern->inputs = NULL;
	zend_object_std_dtor(obj);
}

void php_vips_image_register_handlers(void)
{
	php_vips_image_ce->create_object = php_vips_image_create;

	php_vips_image_handlers = *zend_get_std_object_handlers();
	php_vips_image_handlers.offset = offsetof(php_vips_image, std);
	php_vips_image_handlers.free_obj = php_vips_image_free;
	php_vips_image_handlers.clone_obj = NULL;
}

zend_result php_vips_image_return_derived(zval *return_value, php_vips_image *parent, VipsImage *out,
										  uint32_t depth)
{
	php_vips_image *child;
	/* Built on a per-frame join: this operation joined frames, or parent already was. */
	bool joined = VIPS_G(per_frame_join_pending) || parent->per_frame_join;

	VIPS_G(per_frame_join_pending) = false;

	/* Too deep to evaluate or free safely later: evaluate it now, before anything else is built on
	 * it. */
	if (depth > PHP_VIPS_MAX_DEPTH) {
		out = php_vips_image_checkpoint(out);
		if (out == NULL) {
			return FAILURE;
		}
		depth = 1;
		joined = false;
	}

	child = php_vips_image_result(return_value, out);
	child->depth = depth;
	/* libvips reads the input lazily, so out may still pull pixels through parent's source and
	 * buffer after parent is gone: keep our own references. */
	if (parent->source != NULL) {
		child->source = g_object_ref(parent->source);
	}
	if (parent->buffer != NULL) {
		child->buffer = zend_string_copy(parent->buffer);
	}
	if (parent->inputs != NULL) {
		child->inputs = parent->inputs;
		child->inputs->refcount++;
	}
	child->format = parent->format;
	child->has_format = parent->has_format;
	child->pristine = false;
	child->fail_on = parent->fail_on;
	child->all_frames = parent->all_frames;
	child->per_frame_join = joined && php_vips_frame_count(out) > 1;
	return SUCCESS;
}

/* Every Image is created by a constructor that sets image; guard anyway rather than crash. */
php_vips_image *php_vips_image_this(zval *this_ptr)
{
	php_vips_image *intern = php_vips_image_from_obj(Z_OBJ_P(this_ptr));

	if (intern->image == NULL) {
		zend_throw_error(NULL, "Vips\\Image object is not initialised");
		return NULL;
	}
	return intern;
}

ZEND_METHOD(Vips_Image, __construct)
{
}
