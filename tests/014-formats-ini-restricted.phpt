--TEST--
libvips.loaders / libvips.savers restrict the format lists
--EXTENSIONS--
libvips
--INI--
libvips.loaders=png,jpeg
libvips.savers=png
--FILE--
<?php
use Vips\Format;
use Vips\Vips;
var_dump(Vips::loadableFormats() === [Format::Jpeg, Format::Png]);
var_dump(Vips::savableFormats() === [Format::Png]);
--EXPECT--
bool(true)
bool(true)
