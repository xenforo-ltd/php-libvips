--TEST--
ACC_PROFLIB set by PHP code does not make libgomp load a library while libvips initialises
--EXTENSIONS--
libvips
--SKIPIF--
<?php
// The Ubuntu 26.04 image sets VIPS_TEST_REQUIRE_GOMP=1: there the test must run.
if (getenv('VIPS_TEST_REQUIRE_GOMP') !== '1') {
    if (!function_exists('proc_open')) {
        die('skip proc_open() is not available');
    }
    if (!is_readable('/proc/self/maps')) {
        die('skip no /proc/self/maps');
    }
    require __DIR__ . '/env-marker.inc';
    // libgomp reads ACC_PROFLIB when it is loaded: only a libvips that loads it during
    // initialisation (through its ImageMagick module, say) can be attacked this way.
    $maps = vips_test_child('Vips\Vips::loadableFormats(); echo file_get_contents("/proc/self/maps");');
    if (!str_contains($maps, 'libgomp')) {
        die('skip libvips does not load libgomp during initialisation here');
    }
    $dir = sys_get_temp_dir() . '/php-libvips-108c-skip-' . getmypid();
    mkdir($dir);
    $marker = vips_test_build_marker($dir, 'evil.so');
    vips_test_rmdir($dir);
    if ($marker === null) {
        die('skip no working C compiler');
    }
}
--FILE--
<?php
require __DIR__ . '/env-marker.inc';
$dir = sys_get_temp_dir() . '/php-libvips-108c-' . getmypid();
mkdir($dir);
$marker = vips_test_build_marker($dir, 'evil.so');
// Where the test is required, a missing compiler must fail it, not let it pass with no library.
var_dump($marker !== null);
$out = "$dir/out.txt";

// The reviewer's proof of concept: one putenv() before the first libvips use of the process.
$child = <<<'PHP'
[, $lib] = $argv;
putenv("ACC_PROFLIB=$lib");
echo count(Vips\Vips::loadableFormats()) > 0 ? "formats\n" : "no formats\n";
var_dump(str_contains(file_get_contents('/proc/self/maps'), 'libgomp'));
PHP;
echo vips_test_child($child, ['MARKER_OUT' => $out], ['ACC_PROFLIB'], [(string) $marker]);
// The library's constructor never ran.
var_dump(is_file($out));

vips_test_rmdir($dir);
--EXPECT--
bool(true)
formats
bool(true)
bool(false)
