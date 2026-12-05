--TEST--
libvips is refused when orc was started in the process before it, unless ORC_CODE=emulate was in force
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (PHP_OS_FAMILY !== 'Linux' || !is_readable('/proc/self/maps')) {
    die('skip needs LD_PRELOAD and /proc/self/maps (Linux)');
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
if (!preg_match('~\S*/liborc-[^\s]*\.so[^\s]*~', file_get_contents('/proc/self/maps'))) {
    die('skip this libvips does not link liborc');
}
if (getenv('VIPS_TEST_REQUIRE_ORC_CHECK') !== '1' && trim((string) @shell_exec('command -v cc')) === '') {
    die('skip no C compiler');
}
?>
--FILE--
<?php
require __DIR__ . '/env-marker.inc';
Vips\Image::blank(2, 2)->writeToString(Vips\Format::Png);
preg_match('~\S*/liborc-[^\s]*\.so[^\s]*~', file_get_contents('/proc/self/maps'), $m);
$dir = sys_get_temp_dir() . '/php-libvips-120b-' . getmypid();
mkdir($dir);
// Another library in the process (another extension, say) that starts orc before libvips does: orc
// reads ORC_CODE only then, so the extension's ORC_CODE=emulate for libvips' initialisation is too late.
file_put_contents("$dir/orc-first.c", <<<'C'
#include <dlfcn.h>
#include <stddef.h>
__attribute__((constructor)) static void orc_first(void)
{
	void *orc = dlopen(ORC_LIBRARY, RTLD_NOW | RTLD_GLOBAL);
	void (*init)(void) = orc != NULL ? (void (*)(void))dlsym(orc, "orc_init") : NULL;
	if (init != NULL) {
		init();
	}
}
C);
$p = proc_open(['cc', '-shared', '-fPIC', '-DORC_LIBRARY="' . $m[0] . '"', '-o', "$dir/orc-first.so", "$dir/orc-first.c", '-ldl'],
    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
echo stream_get_contents($pipes[1]), stream_get_contents($pipes[2]);
var_dump(proc_close($p));

$child = <<<'PHP'
try {
    echo Vips\Image::blank(3, 2)->width(), "\n";
} catch (Vips\Exception $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
PHP;
$preload = vips_test_preload_env("$dir/orc-first.so", false);
// Refused, and the administrator's log says why (the CLI logs to stderr, which the child shares).
echo vips_test_child($child, $preload, ['ORC_CODE']);
// With ORC_CODE=emulate in the process's environment, orc started emulating: libvips is used.
echo vips_test_child($child, ['ORC_CODE' => 'emulate'] + $preload);
vips_test_rmdir($dir);
?>
--EXPECTF--
int(0)
%Sphp-libvips: libvips' SIMD code generator (orc) was started in this process before libvips, without ORC_CODE=emulate; refusing to use libvips. Set ORC_CODE=emulate in the process environment
Vips\Exception: libvips' SIMD code generator (orc) was started in this process before libvips, without ORC_CODE=emulate; refusing to use libvips. Set ORC_CODE=emulate in the process environment
3
