--TEST--
The libvips extension is loaded under its own name and exposes the Vips classes
--EXTENSIONS--
libvips
--FILE--
<?php
var_dump(extension_loaded('libvips'), extension_loaded('vips'), class_exists(Vips\Vips::class));
--EXPECT--
bool(true)
bool(false)
bool(true)
