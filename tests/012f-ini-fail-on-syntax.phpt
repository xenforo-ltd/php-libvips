--TEST--
libvips.fail_on rejects a value with trailing bytes after a NUL
--EXTENSIONS--
libvips
--FILE--
<?php
var_dump(ini_set('libvips.fail_on', "warning\0extra"));
var_dump(ini_get('libvips.fail_on'));
var_dump(ini_set('libvips.fail_on', 'warning'));
var_dump(ini_get('libvips.fail_on'));
?>
--EXPECT--
bool(false)
string(4) "none"
string(4) "none"
string(7) "warning"
