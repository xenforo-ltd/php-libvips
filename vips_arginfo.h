/* This is a generated file, edit the .stub.php file instead.
 * Stub hash: 07cd050f60a2d1044080218a0932be5f9aa8460b */

ZEND_BEGIN_ARG_INFO_EX(arginfo_class_Vips_Image___construct, 0, 0, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_OBJ_INFO_EX(arginfo_class_Vips_Image_fromFile, 0, 1, Vips\\Image, 0)
	ZEND_ARG_TYPE_INFO(0, path, IS_STRING, 0)
	ZEND_ARG_TYPE_INFO_WITH_DEFAULT_VALUE(0, options, IS_ARRAY, 0, "[]")
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_OBJ_INFO_EX(arginfo_class_Vips_Image_fromString, 0, 1, Vips\\Image, 0)
	ZEND_ARG_TYPE_INFO(0, data, IS_STRING, 0)
	ZEND_ARG_TYPE_INFO_WITH_DEFAULT_VALUE(0, options, IS_ARRAY, 0, "[]")
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_OBJ_INFO_EX(arginfo_class_Vips_Image_blank, 0, 2, Vips\\Image, 0)
	ZEND_ARG_TYPE_INFO(0, width, IS_LONG, 0)
	ZEND_ARG_TYPE_INFO(0, height, IS_LONG, 0)
	ZEND_ARG_TYPE_MASK(0, background, MAY_BE_ARRAY|MAY_BE_STRING, "\'white\'")
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_class_Vips_Image_width, 0, 0, IS_LONG, 0)
ZEND_END_ARG_INFO()

#define arginfo_class_Vips_Image_height arginfo_class_Vips_Image_width

#define arginfo_class_Vips_Image_frames arginfo_class_Vips_Image_width

ZEND_BEGIN_ARG_WITH_RETURN_OBJ_INFO_EX(arginfo_class_Vips_Image_format, 0, 0, Vips\\Format, 1)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_class_Vips_Image_hasAlpha, 0, 0, _IS_BOOL, 0)
ZEND_END_ARG_INFO()

#define arginfo_class_Vips_Image_bands arginfo_class_Vips_Image_width

#define arginfo_class_Vips_Image_orientation arginfo_class_Vips_Image_width

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_class_Vips_Image_frameDelays, 0, 0, IS_ARRAY, 0)
ZEND_END_ARG_INFO()

#define arginfo_class_Vips_Image_loopCount arginfo_class_Vips_Image_width

#define arginfo_class_Vips_Image_hasIccProfile arginfo_class_Vips_Image_hasAlpha

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_class_Vips_Image_colourspace, 0, 0, IS_STRING, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_OBJ_INFO_EX(arginfo_class_Vips_Image_thumbnail, 0, 1, Vips\\Image, 0)
	ZEND_ARG_TYPE_INFO(0, width, IS_LONG, 0)
	ZEND_ARG_TYPE_INFO_WITH_DEFAULT_VALUE(0, height, IS_LONG, 1, "null")
	ZEND_ARG_OBJ_INFO_WITH_DEFAULT_VALUE(0, crop, Vips\\Crop, 0, "Vips\\Crop::None")
	ZEND_ARG_OBJ_INFO_WITH_DEFAULT_VALUE(0, size, Vips\\Size, 0, "Vips\\Size::Down")
	ZEND_ARG_TYPE_INFO_WITH_DEFAULT_VALUE(0, autoOrient, _IS_BOOL, 0, "false")
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_OBJ_INFO_EX(arginfo_class_Vips_Image_resize, 0, 2, Vips\\Image, 0)
	ZEND_ARG_TYPE_INFO(0, width, IS_LONG, 0)
	ZEND_ARG_TYPE_INFO(0, height, IS_LONG, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_OBJ_INFO_EX(arginfo_class_Vips_Image_crop, 0, 4, Vips\\Image, 0)
	ZEND_ARG_TYPE_INFO(0, x, IS_LONG, 0)
	ZEND_ARG_TYPE_INFO(0, y, IS_LONG, 0)
	ZEND_ARG_TYPE_INFO(0, width, IS_LONG, 0)
	ZEND_ARG_TYPE_INFO(0, height, IS_LONG, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_OBJ_INFO_EX(arginfo_class_Vips_Image_embed, 0, 4, Vips\\Image, 0)
	ZEND_ARG_TYPE_INFO(0, x, IS_LONG, 0)
	ZEND_ARG_TYPE_INFO(0, y, IS_LONG, 0)
	ZEND_ARG_TYPE_INFO(0, width, IS_LONG, 0)
	ZEND_ARG_TYPE_INFO(0, height, IS_LONG, 0)
	ZEND_ARG_TYPE_MASK(0, background, MAY_BE_ARRAY|MAY_BE_STRING, "\'transparent\'")
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_OBJ_INFO_EX(arginfo_class_Vips_Image_rotate, 0, 1, Vips\\Image, 0)
	ZEND_ARG_TYPE_INFO(0, degrees, IS_DOUBLE, 0)
	ZEND_ARG_TYPE_MASK(0, background, MAY_BE_ARRAY|MAY_BE_STRING, "\'transparent\'")
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_OBJ_INFO_EX(arginfo_class_Vips_Image_flip, 0, 1, Vips\\Image, 0)
	ZEND_ARG_OBJ_INFO(0, direction, Vips\\Direction, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_OBJ_INFO_EX(arginfo_class_Vips_Image_autoOrient, 0, 0, Vips\\Image, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_OBJ_INFO_EX(arginfo_class_Vips_Image_composite, 0, 3, Vips\\Image, 0)
	ZEND_ARG_OBJ_INFO(0, overlay, Vips\\Image, 0)
	ZEND_ARG_TYPE_INFO(0, x, IS_LONG, 0)
	ZEND_ARG_TYPE_INFO(0, y, IS_LONG, 0)
	ZEND_ARG_OBJ_INFO_WITH_DEFAULT_VALUE(0, mode, Vips\\BlendMode, 0, "Vips\\BlendMode::Over")
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_OBJ_INFO_EX(arginfo_class_Vips_Image_multiplyAlpha, 0, 1, Vips\\Image, 0)
	ZEND_ARG_TYPE_INFO(0, factor, IS_DOUBLE, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_OBJ_INFO_EX(arginfo_class_Vips_Image_flatten, 0, 0, Vips\\Image, 0)
	ZEND_ARG_TYPE_MASK(0, background, MAY_BE_ARRAY|MAY_BE_STRING, "\'white\'")
ZEND_END_ARG_INFO()

#define arginfo_class_Vips_Image_addAlpha arginfo_class_Vips_Image_autoOrient

ZEND_BEGIN_ARG_WITH_RETURN_OBJ_INFO_EX(arginfo_class_Vips_Image_toColourspace, 0, 1, Vips\\Image, 0)
	ZEND_ARG_TYPE_INFO(0, space, IS_STRING, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_OBJ_INFO_EX(arginfo_class_Vips_Image_sharpen, 0, 0, Vips\\Image, 0)
	ZEND_ARG_TYPE_INFO_WITH_DEFAULT_VALUE(0, sigma, IS_DOUBLE, 0, "0.5")
	ZEND_ARG_TYPE_INFO_WITH_DEFAULT_VALUE(0, x1, IS_DOUBLE, 0, "2.0")
	ZEND_ARG_TYPE_INFO_WITH_DEFAULT_VALUE(0, m1, IS_DOUBLE, 0, "0.0")
	ZEND_ARG_TYPE_INFO_WITH_DEFAULT_VALUE(0, m2, IS_DOUBLE, 0, "3.0")
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_OBJ_INFO_EX(arginfo_class_Vips_Image_blur, 0, 1, Vips\\Image, 0)
	ZEND_ARG_TYPE_INFO(0, sigma, IS_DOUBLE, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_OBJ_INFO_EX(arginfo_class_Vips_Image_stripMetadata, 0, 0, Vips\\Image, 0)
	ZEND_ARG_TYPE_INFO_WITH_DEFAULT_VALUE(0, keepIcc, _IS_BOOL, 0, "true")
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_class_Vips_Image_pixelAt, 0, 2, IS_ARRAY, 0)
	ZEND_ARG_TYPE_INFO(0, x, IS_LONG, 0)
	ZEND_ARG_TYPE_INFO(0, y, IS_LONG, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_class_Vips_Image_writeToFile, 0, 1, IS_VOID, 0)
	ZEND_ARG_TYPE_INFO(0, path, IS_STRING, 0)
	ZEND_ARG_OBJ_INFO_WITH_DEFAULT_VALUE(0, format, Vips\\Format, 1, "null")
	ZEND_ARG_TYPE_INFO_WITH_DEFAULT_VALUE(0, options, IS_ARRAY, 0, "[]")
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_class_Vips_Image_writeToString, 0, 1, IS_STRING, 0)
	ZEND_ARG_OBJ_INFO(0, format, Vips\\Format, 0)
	ZEND_ARG_TYPE_INFO_WITH_DEFAULT_VALUE(0, options, IS_ARRAY, 0, "[]")
ZEND_END_ARG_INFO()

#define arginfo_class_Vips_Vips___construct arginfo_class_Vips_Image___construct

#define arginfo_class_Vips_Vips_version arginfo_class_Vips_Image_colourspace

#define arginfo_class_Vips_Vips_loadableFormats arginfo_class_Vips_Image_frameDelays

#define arginfo_class_Vips_Vips_savableFormats arginfo_class_Vips_Image_frameDelays

#define arginfo_class_Vips_Vips_memoryStats arginfo_class_Vips_Image_frameDelays

ZEND_METHOD(Vips_Image, __construct);
ZEND_METHOD(Vips_Image, fromFile);
ZEND_METHOD(Vips_Image, fromString);
ZEND_METHOD(Vips_Image, blank);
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
ZEND_METHOD(Vips_Image, pixelAt);
ZEND_METHOD(Vips_Image, writeToFile);
ZEND_METHOD(Vips_Image, writeToString);
ZEND_METHOD(Vips_Vips, __construct);
ZEND_METHOD(Vips_Vips, version);
ZEND_METHOD(Vips_Vips, loadableFormats);
ZEND_METHOD(Vips_Vips, savableFormats);
ZEND_METHOD(Vips_Vips, memoryStats);

static const zend_function_entry class_Vips_Image_methods[] = {
	ZEND_ME(Vips_Image, __construct, arginfo_class_Vips_Image___construct, ZEND_ACC_PRIVATE)
	ZEND_ME(Vips_Image, fromFile, arginfo_class_Vips_Image_fromFile, ZEND_ACC_PUBLIC|ZEND_ACC_STATIC)
	ZEND_ME(Vips_Image, fromString, arginfo_class_Vips_Image_fromString, ZEND_ACC_PUBLIC|ZEND_ACC_STATIC)
	ZEND_ME(Vips_Image, blank, arginfo_class_Vips_Image_blank, ZEND_ACC_PUBLIC|ZEND_ACC_STATIC)
	ZEND_ME(Vips_Image, width, arginfo_class_Vips_Image_width, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, height, arginfo_class_Vips_Image_height, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, frames, arginfo_class_Vips_Image_frames, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, format, arginfo_class_Vips_Image_format, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, hasAlpha, arginfo_class_Vips_Image_hasAlpha, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, bands, arginfo_class_Vips_Image_bands, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, orientation, arginfo_class_Vips_Image_orientation, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, frameDelays, arginfo_class_Vips_Image_frameDelays, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, loopCount, arginfo_class_Vips_Image_loopCount, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, hasIccProfile, arginfo_class_Vips_Image_hasIccProfile, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, colourspace, arginfo_class_Vips_Image_colourspace, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, thumbnail, arginfo_class_Vips_Image_thumbnail, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, resize, arginfo_class_Vips_Image_resize, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, crop, arginfo_class_Vips_Image_crop, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, embed, arginfo_class_Vips_Image_embed, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, rotate, arginfo_class_Vips_Image_rotate, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, flip, arginfo_class_Vips_Image_flip, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, autoOrient, arginfo_class_Vips_Image_autoOrient, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, composite, arginfo_class_Vips_Image_composite, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, multiplyAlpha, arginfo_class_Vips_Image_multiplyAlpha, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, flatten, arginfo_class_Vips_Image_flatten, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, addAlpha, arginfo_class_Vips_Image_addAlpha, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, toColourspace, arginfo_class_Vips_Image_toColourspace, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, sharpen, arginfo_class_Vips_Image_sharpen, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, blur, arginfo_class_Vips_Image_blur, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, stripMetadata, arginfo_class_Vips_Image_stripMetadata, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, pixelAt, arginfo_class_Vips_Image_pixelAt, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, writeToFile, arginfo_class_Vips_Image_writeToFile, ZEND_ACC_PUBLIC)
	ZEND_ME(Vips_Image, writeToString, arginfo_class_Vips_Image_writeToString, ZEND_ACC_PUBLIC)
	ZEND_FE_END
};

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

static zend_class_entry *register_class_Vips_Crop(void)
{
	zend_class_entry *class_entry = zend_register_internal_enum("Vips\\Crop", IS_UNDEF, NULL);

	zend_enum_add_case_cstr(class_entry, "None", NULL);

	zend_enum_add_case_cstr(class_entry, "Centre", NULL);

	zend_enum_add_case_cstr(class_entry, "Attention", NULL);

	zend_enum_add_case_cstr(class_entry, "Entropy", NULL);

	return class_entry;
}

static zend_class_entry *register_class_Vips_Size(void)
{
	zend_class_entry *class_entry = zend_register_internal_enum("Vips\\Size", IS_UNDEF, NULL);

	zend_enum_add_case_cstr(class_entry, "Down", NULL);

	zend_enum_add_case_cstr(class_entry, "Both", NULL);

	zend_enum_add_case_cstr(class_entry, "Force", NULL);

	return class_entry;
}

static zend_class_entry *register_class_Vips_Direction(void)
{
	zend_class_entry *class_entry = zend_register_internal_enum("Vips\\Direction", IS_UNDEF, NULL);

	zend_enum_add_case_cstr(class_entry, "Horizontal", NULL);

	zend_enum_add_case_cstr(class_entry, "Vertical", NULL);

	zend_enum_add_case_cstr(class_entry, "Both", NULL);

	return class_entry;
}

static zend_class_entry *register_class_Vips_BlendMode(void)
{
	zend_class_entry *class_entry = zend_register_internal_enum("Vips\\BlendMode", IS_UNDEF, NULL);

	zend_enum_add_case_cstr(class_entry, "Over", NULL);

	zend_enum_add_case_cstr(class_entry, "Multiply", NULL);

	zend_enum_add_case_cstr(class_entry, "Screen", NULL);

	zend_enum_add_case_cstr(class_entry, "Overlay", NULL);

	return class_entry;
}

static zend_class_entry *register_class_Vips_Image(void)
{
	zend_class_entry ce, *class_entry;

	INIT_NS_CLASS_ENTRY(ce, "Vips", "Image", class_Vips_Image_methods);
	class_entry = zend_register_internal_class_with_flags(&ce, NULL, ZEND_ACC_FINAL|ZEND_ACC_NO_DYNAMIC_PROPERTIES|ZEND_ACC_NOT_SERIALIZABLE);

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
