--TEST--
Unknown names in libvips.loaders warn at startup and are ignored
--EXTENSIONS--
libvips
--INI--
libvips.loaders=png,tiff
--FILE--
<?php
var_dump(Vips\Vips::loadableFormats() === [Vips\Format::Png]);
--EXPECT--
Warning: PHP Startup: libvips.loaders: unknown format "tiff" ignored in Unknown on line 0
bool(true)
