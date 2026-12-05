/* This is a generated file, edit the .stub.php file instead.
 * Stub hash: 339c5162510341dcc9ad5a49029e292fd487b2f0 */

ZEND_BEGIN_ARG_INFO_EX(arginfo_class_Vips_Vips___construct, 0, 0, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_class_Vips_Vips_version, 0, 0, IS_STRING, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_class_Vips_Vips_loadableFormats, 0, 0, IS_ARRAY, 0)
ZEND_END_ARG_INFO()

#define arginfo_class_Vips_Vips_savableFormats arginfo_class_Vips_Vips_loadableFormats

#define arginfo_class_Vips_Vips_memoryStats arginfo_class_Vips_Vips_loadableFormats

ZEND_METHOD(Vips_Vips, __construct);
ZEND_METHOD(Vips_Vips, version);
ZEND_METHOD(Vips_Vips, loadableFormats);
ZEND_METHOD(Vips_Vips, savableFormats);
ZEND_METHOD(Vips_Vips, memoryStats);

static const zend_function_entry class_Vips_Vips_methods[] = {
	ZEND_ME(Vips_Vips, __construct, arginfo_class_Vips_Vips___construct, ZEND_ACC_PRIVATE)
	ZEND_ME(Vips_Vips, version, arginfo_class_Vips_Vips_version, ZEND_ACC_PUBLIC|ZEND_ACC_STATIC)
	ZEND_ME(Vips_Vips, loadableFormats, arginfo_class_Vips_Vips_loadableFormats, ZEND_ACC_PUBLIC|ZEND_ACC_STATIC)
	ZEND_ME(Vips_Vips, savableFormats, arginfo_class_Vips_Vips_savableFormats, ZEND_ACC_PUBLIC|ZEND_ACC_STATIC)
	ZEND_ME(Vips_Vips, memoryStats, arginfo_class_Vips_Vips_memoryStats, ZEND_ACC_PUBLIC|ZEND_ACC_STATIC)
	ZEND_FE_END
};

static zend_class_entry *register_class_Vips_Format(void)
{
	zend_class_entry *class_entry = zend_register_internal_enum("Vips\\Format", IS_STRING, NULL);

	zval enum_case_Jpeg_value;
	zend_string *enum_case_Jpeg_value_str = zend_string_init("jpeg", strlen("jpeg"), 1);
	ZVAL_STR(&enum_case_Jpeg_value, enum_case_Jpeg_value_str);
	zend_enum_add_case_cstr(class_entry, "Jpeg", &enum_case_Jpeg_value);

	zval enum_case_Png_value;
	zend_string *enum_case_Png_value_str = zend_string_init("png", strlen("png"), 1);
	ZVAL_STR(&enum_case_Png_value, enum_case_Png_value_str);
	zend_enum_add_case_cstr(class_entry, "Png", &enum_case_Png_value);

	zval enum_case_Gif_value;
	zend_string *enum_case_Gif_value_str = zend_string_init("gif", strlen("gif"), 1);
	ZVAL_STR(&enum_case_Gif_value, enum_case_Gif_value_str);
	zend_enum_add_case_cstr(class_entry, "Gif", &enum_case_Gif_value);

	zval enum_case_Webp_value;
	zend_string *enum_case_Webp_value_str = zend_string_init("webp", strlen("webp"), 1);
	ZVAL_STR(&enum_case_Webp_value, enum_case_Webp_value_str);
	zend_enum_add_case_cstr(class_entry, "Webp", &enum_case_Webp_value);

	zval enum_case_Avif_value;
	zend_string *enum_case_Avif_value_str = zend_string_init("avif", strlen("avif"), 1);
	ZVAL_STR(&enum_case_Avif_value, enum_case_Avif_value_str);
	zend_enum_add_case_cstr(class_entry, "Avif", &enum_case_Avif_value);

	zval enum_case_Jxl_value;
	zend_string *enum_case_Jxl_value_str = zend_string_init("jxl", strlen("jxl"), 1);
	ZVAL_STR(&enum_case_Jxl_value, enum_case_Jxl_value_str);
	zend_enum_add_case_cstr(class_entry, "Jxl", &enum_case_Jxl_value);

	return class_entry;
}

static zend_class_entry *register_class_Vips_Vips(void)
{
	zend_class_entry ce, *class_entry;

	INIT_NS_CLASS_ENTRY(ce, "Vips", "Vips", class_Vips_Vips_methods);
	class_entry = zend_register_internal_class_with_flags(&ce, NULL, ZEND_ACC_FINAL);

	return class_entry;
}

static zend_class_entry *register_class_Vips_Exception(zend_class_entry *class_entry_RuntimeException)
{
	zend_class_entry ce, *class_entry;

	INIT_NS_CLASS_ENTRY(ce, "Vips", "Exception", NULL);
	class_entry = zend_register_internal_class_with_flags(&ce, class_entry_RuntimeException, 0);

	return class_entry;
}

static zend_class_entry *register_class_Vips_UnsupportedFormatException(zend_class_entry *class_entry_Vips_Exception)
{
	zend_class_entry ce, *class_entry;

	INIT_NS_CLASS_ENTRY(ce, "Vips", "UnsupportedFormatException", NULL);
	class_entry = zend_register_internal_class_with_flags(&ce, class_entry_Vips_Exception, ZEND_ACC_FINAL);

	return class_entry;
}

static zend_class_entry *register_class_Vips_LimitExceededException(zend_class_entry *class_entry_Vips_Exception)
{
	zend_class_entry ce, *class_entry;

	INIT_NS_CLASS_ENTRY(ce, "Vips", "LimitExceededException", NULL);
	class_entry = zend_register_internal_class_with_flags(&ce, class_entry_Vips_Exception, ZEND_ACC_FINAL);

	return class_entry;
}

static zend_class_entry *register_class_Vips_DecodeException(zend_class_entry *class_entry_Vips_Exception)
{
	zend_class_entry ce, *class_entry;

	INIT_NS_CLASS_ENTRY(ce, "Vips", "DecodeException", NULL);
	class_entry = zend_register_internal_class_with_flags(&ce, class_entry_Vips_Exception, ZEND_ACC_FINAL);

	return class_entry;
}

static zend_class_entry *register_class_Vips_EncodeException(zend_class_entry *class_entry_Vips_Exception)
{
	zend_class_entry ce, *class_entry;

	INIT_NS_CLASS_ENTRY(ce, "Vips", "EncodeException", NULL);
	class_entry = zend_register_internal_class_with_flags(&ce, class_entry_Vips_Exception, ZEND_ACC_FINAL);

	return class_entry;
}

static zend_class_entry *register_class_Vips_TimeoutException(zend_class_entry *class_entry_Vips_Exception)
{
	zend_class_entry ce, *class_entry;

	INIT_NS_CLASS_ENTRY(ce, "Vips", "TimeoutException", NULL);
	class_entry = zend_register_internal_class_with_flags(&ce, class_entry_Vips_Exception, ZEND_ACC_FINAL);

	return class_entry;
}
