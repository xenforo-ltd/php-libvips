/* Force-included by `make lint` for cppcheck only. cppcheck runs without the PHP headers, so it
 * cannot expand the arginfo macros, and gen_stub's class-name arguments (Vips\\Image) are not
 * valid C tokens. Route the class-typed macros to a type-only form that drops the class name. */
#define ZEND_BEGIN_ARG_WITH_RETURN_OBJ_INFO_EX(name, ref, required, class_name, allow_null)                 \
	ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(name, ref, required, IS_OBJECT, allow_null)
#define ZEND_BEGIN_ARG_WITH_RETURN_OBJ_TYPE_MASK_EX(name, ref, required, class_name, type)                  \
	ZEND_BEGIN_ARG_WITH_RETURN_TYPE_MASK_EX(name, ref, required, type)
#define ZEND_ARG_OBJ_INFO(pass_by_ref, name, class_name, allow_null)                                         \
	ZEND_ARG_TYPE_INFO(pass_by_ref, name, IS_OBJECT, allow_null)
#define ZEND_ARG_OBJ_INFO_WITH_DEFAULT_VALUE(pass_by_ref, name, class_name, allow_null, default_value)       \
	ZEND_ARG_TYPE_INFO_WITH_DEFAULT_VALUE(pass_by_ref, name, IS_OBJECT, allow_null, default_value)
#define ZEND_ARG_OBJ_TYPE_MASK(pass_by_ref, name, class_name, type_mask, default_value)                    \
	ZEND_ARG_TYPE_MASK(pass_by_ref, name, type_mask, default_value)
/* GLib's version check, for #if lines (cppcheck runs without the GLib headers too). */
#define GLIB_CHECK_VERSION(major, minor, micro) 1
