--TEST--
Where libvips uses orc and orc's flag check cannot be found, libvips is refused and the log says why
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (getenv('VIPS_TEST_REQUIRE_ENV_INSTALL_FAILURE') !== '1') {
    die('skip requires a build with PHP_VIPS_TEST_ENV_INSTALL_FAILURE');
}
if (!function_exists('proc_open')) {
    die('skip proc_open() is not available');
}
ob_start();
phpinfo(INFO_MODULES);
if (!preg_match('/^SIMD JIT \(orc\) => disabled/m', ob_get_clean())) {
    die('skip this libvips does not use orc');
}
Vips\Image::blank(2, 2)->writeToString(Vips\Format::Png);
if (!is_readable('/proc/self/maps') || !str_contains(file_get_contents('/proc/self/maps'), 'liborc')) {
    die('skip this libvips does not link liborc');
}
?>
--FILE--
<?php
require __DIR__ . '/env-marker.inc';
$child = <<<'PHP'
for ($i = 0; $i < 2; $i++) {
    try {
        echo Vips\Image::blank(3, 2)->width(), "\n";
    } catch (Vips\Exception $e) {
        echo $e->getMessage(), "\n";
    }
}
PHP;
// The fault-injection build treats orc_compiler_flag_check() as not found when the startup environment
// has PHP_VIPS_TEST_ORC_UNRESOLVED=1. The CLI logs to stderr, which the child shares.
echo vips_test_child($child, ['PHP_VIPS_TEST_ORC_UNRESOLVED' => '1']);
// Without it, the same build starts libvips.
echo vips_test_child($child, [], ['PHP_VIPS_TEST_ORC_UNRESOLVED']);
?>
--EXPECTF--
%Sphp-libvips: libvips uses its SIMD code generator (orc), but orc_compiler_flag_check() was not found to confirm that orc is emulating; refusing to use libvips
libvips uses its SIMD code generator (orc), but orc_compiler_flag_check() was not found to confirm that orc is emulating; refusing to use libvips
libvips uses its SIMD code generator (orc), but orc_compiler_flag_check() was not found to confirm that orc is emulating; refusing to use libvips
3
3
