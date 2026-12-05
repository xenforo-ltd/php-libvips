--TEST--
A library that defines only environ, not the __environ libc reads, does not stop libvips from starting
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (PHP_OS_FAMILY !== 'Linux') {
    die('skip needs LD_PRELOAD (Linux)');
}
if (!function_exists('proc_open')) {
    die('skip proc_open() is not available');
}
require __DIR__ . '/env-marker.inc';
$home = sys_get_temp_dir() . '/php-libvips-108e-skip-' . getmypid();
mkdir($home);
$standin = vips_test_build_environ_standin($home, 'environ.so', true);
$works = $standin === null ? '' : trim(vips_test_child('echo getenv("PROBE") === "1" ? "ok" : "no";',
    ['PROBE' => '1'] + vips_test_preload_env($standin, false)));
vips_test_rmdir($home);
if ($standin === null) {
    die('skip no working C compiler');
}
if ($works !== 'ok') {
    die('skip PHP does not run with the library preloaded');
}
?>
--FILE--
<?php
require __DIR__ . '/env-marker.inc';
$home = sys_get_temp_dir() . '/php-libvips-108e-' . getmypid();
mkdir($home);
$standin = (string) vips_test_build_environ_standin($home, 'environ.so', true);
// glibc and musl's getenv() read __environ; environ is only an alias of it in libc. A library (or
// a preload) that defines environ alone shadows the alias in the global scope, so the extension must
// look up __environ, or it swaps a variable libc never reads and has to refuse initialisation.
// PHP code sets a variable the startup environment does not have. (Changing one it has would leave,
// with this preload and without the extension's involvement, an entry in libc's array pointing at the
// string PHP frees at the end of the request: PHP finds the previous value through the stand-in
// environ, which libc's array has left behind. Any library that calls getenv() at exit, as GnuTLS
// does, then reads freed memory, which valgrind reports.)
$child = <<<'PHP'
putenv('VIPS_DISC_THRESHOLD=1k');
try {
    echo Vips\Image::blank(3, 2)->width(), "\n";
    // libvips started under the startup environment, not the request's: its default threshold.
    ob_start();
    phpinfo(INFO_MODULES);
    preg_match('/^libvips disc threshold => (\d+)$/m', ob_get_clean(), $m);
    echo $m[1] ?? 'no disc threshold row', "\n";
} catch (Vips\Exception $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
echo getenv('VIPS_DISC_THRESHOLD'), "\n";
PHP;
echo vips_test_child($child, vips_test_preload_env($standin, false), ['VIPS_DISC_THRESHOLD']);
vips_test_rmdir($home);
?>
--EXPECT--
3
104857600
1k
