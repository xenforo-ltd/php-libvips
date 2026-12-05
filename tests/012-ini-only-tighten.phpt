--TEST--
Runtime INI changes may only tighten
--EXTENSIONS--
libvips
--INI--
libvips.max_eval_time=10
libvips.fail_on=error
--FILE--
<?php
var_dump(ini_set('libvips.max_eval_time', '5'));
var_dump(ini_set('libvips.max_eval_time', '20'));
var_dump(ini_set('libvips.max_eval_time', '0'));
var_dump(ini_get('libvips.max_eval_time'));
var_dump(ini_set('libvips.fail_on', 'warning'));
var_dump(ini_set('libvips.fail_on', 'none'));
var_dump(ini_set('libvips.fail_on', 'bogus'));
var_dump(ini_get('libvips.fail_on'));
var_dump(ini_set('libvips.max_width', '10'));
--EXPECT--
string(2) "10"
bool(false)
bool(false)
string(1) "5"
string(5) "error"
bool(false)
bool(false)
string(7) "warning"
bool(false)
