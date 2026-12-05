--TEST--
The startup environment reaches libc even when the extension's environ is not the one libc reads
--EXTENSIONS--
libvips
--SKIPIF--
<?php
// The Ubuntu 22.04 image (PHP 8.1, which loads extensions with RTLD_DEEPBIND) sets
// VIPS_TEST_REQUIRE_ENVIRON_STANDIN=1: there the test must run.
if (getenv('VIPS_TEST_REQUIRE_ENVIRON_STANDIN') !== '1') {
    if (PHP_OS_FAMILY !== 'Linux') {
        die('skip needs LD_PRELOAD (Linux)');
    }
    if (!function_exists('proc_open')) {
        die('skip proc_open() is not available');
    }
    require __DIR__ . '/env-marker.inc';
    $home = sys_get_temp_dir() . '/php-libvips-108d-skip-' . getmypid();
    mkdir($home);
    $marker = vips_test_build_marker($home, 'marker.so');
    $standin = vips_test_build_environ_standin($home, 'environ.so');
    if ($marker === null || $standin === null) {
        vips_test_rmdir($home);
        die('skip no working C compiler');
    }
    // As test 108: only a libvips that loads modules from $VIPSHOME can show the difference.
    vips_test_plant_marker($home, $marker);
    $out = "$home/out.txt";
    $works = trim(vips_test_child('echo getenv("PROBE") === "1" ? "ok" : "no";',
        ['PROBE' => '1'] + vips_test_preload_env($standin, false)));
    vips_test_child('Vips\Vips::memoryStats();', ['VIPSHOME' => $home, 'MARKER_OUT' => $out]);
    $loaded = is_file($out);
    vips_test_rmdir($home);
    if ($works !== 'ok') {
        die('skip PHP does not run with a preloaded environ');
    }
    if (!$loaded) {
        die('skip this libvips does not load modules from $VIPSHOME');
    }
}
--FILE--
<?php
require __DIR__ . '/env-marker.inc';
$home = sys_get_temp_dir() . '/php-libvips-108d-' . getmypid();
mkdir($home);
$marker = vips_test_build_marker($home, 'marker.so');
$standin = vips_test_build_environ_standin($home, 'environ.so');
var_dump($marker !== null && $standin !== null);
vips_test_plant_marker($home, (string) $marker);
$out = "$home/out.txt";
// environ is defined ahead of libc's: libc and PHP use that variable, while an extension loaded with
// RTLD_DEEPBIND would bind its own reference to libc's unused one, and swap nothing.
$preload = vips_test_preload_env((string) $standin, false);

$reference = vips_test_child('echo implode(",", array_map(fn ($f) => $f->name, Vips\Vips::loadableFormats()));',
    $preload, ['VIPSHOME']);

$child = <<<'PHP'
[, $home, $out] = $argv;
putenv("VIPSHOME=$home");
putenv("MARKER_OUT=$out");
try {
    echo implode(",", array_map(fn ($f) => $f->name, Vips\Vips::loadableFormats())), "\n";
} catch (Vips\Exception $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
var_dump(getenv('VIPSHOME') === $home);
PHP;
$lines = explode("\n", trim(vips_test_child($child, ['MARKER_OUT' => $out] + $preload, ['VIPSHOME'], [$home, $out])));
// libvips started under the startup environment: the same formats, and the tenant's module never loaded.
var_dump($reference !== '' && $lines[0] === $reference);
echo $lines[1], "\n";
var_dump(is_file($out));

vips_test_rmdir($home);
--EXPECT--
bool(true)
bool(true)
bool(true)
bool(false)
