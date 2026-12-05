--TEST--
INI defaults
--EXTENSIONS--
libvips
--FILE--
<?php
foreach (['loaders', 'savers', 'max_width', 'max_height', 'max_pixels', 'max_frames', 'max_total_pixels',
    'max_input_bytes', 'concurrency', 'cache_max_ops', 'cache_max_mem', 'cache_max_files',
    'max_eval_time', 'fail_on', 'allow_untrusted_loaders'] as $k) {
    echo $k, '=', var_export(ini_get("libvips.$k"), true), "\n";
}
--EXPECT--
loaders='jpeg,png,gif,webp'
savers='jpeg,png,gif,webp,avif,jxl'
max_width='16384'
max_height='16384'
max_pixels='50000000'
max_frames='1000'
max_total_pixels='50000000'
max_input_bytes='0'
concurrency='0'
cache_max_ops='0'
cache_max_mem='0'
cache_max_files='0'
max_eval_time='60'
fail_on='none'
allow_untrusted_loaders=''
