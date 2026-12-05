--TEST--
The extension reports its own version, and Vips\Vips::version() returns the libvips version
--EXTENSIONS--
libvips
--FILE--
<?php
var_dump(phpversion('libvips'));
$v = Vips\Vips::version();
var_dump(is_string($v));
var_dump(preg_match('/^\d+\.\d+\.\d+$/', $v));
var_dump(version_compare($v, '8.12.0', '>='));
--EXPECT--
string(5) "0.1.0"
bool(true)
int(1)
bool(true)
