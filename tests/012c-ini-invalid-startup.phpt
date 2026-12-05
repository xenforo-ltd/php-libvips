--TEST--
Invalid startup values warn and keep the safe default
--EXTENSIONS--
libvips
--INI--
libvips.fail_on=Error
libvips.max_eval_time=abc
libvips.max_width=-5
libvips.cache_max_mem=-1
--FILE--
<?php
foreach (['fail_on', 'max_eval_time', 'max_width', 'cache_max_mem'] as $k) {
    echo $k, '=', ini_get("libvips.$k"), "\n";
}
--EXPECT--
Warning: PHP Startup: libvips.max_width: invalid value "-5" ignored, using the default in Unknown on line 0

Warning: PHP Startup: libvips.cache_max_mem: invalid value "-1" ignored, using the default in Unknown on line 0

Warning: PHP Startup: libvips.max_eval_time: invalid value "abc" ignored, using the default in Unknown on line 0

Warning: PHP Startup: libvips.fail_on: invalid value "Error" ignored, using the default in Unknown on line 0
fail_on=none
max_eval_time=60
max_width=16384
cache_max_mem=0
