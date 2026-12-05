--TEST--
LIBHEIF_PLUGIN_PATH set by PHP code does not make libheif load plugins from that directory
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (!function_exists('proc_open')) {
    die('skip proc_open() is not available');
}
require __DIR__ . '/env-marker.inc';
// The marker must load when the administrator's environment names its directory; otherwise
// libheif is missing or built without plugin loading.
$dir = sys_get_temp_dir() . '/php-libvips-109-skip-' . getmypid();
mkdir($dir);
if (vips_test_build_marker($dir, 'marker.so') === null) {
    vips_test_rmdir($dir);
    die('skip no working C compiler');
}
$out = "$dir/out.txt";
vips_test_child('Vips\Vips::loadableFormats();', ['LIBHEIF_PLUGIN_PATH' => $dir, 'MARKER_OUT' => $out]);
$loaded = is_file($out);
vips_test_rmdir($dir);
if (!$loaded) {
    die('skip libheif does not load plugins from LIBHEIF_PLUGIN_PATH here');
}
--FILE--
<?php
require __DIR__ . '/env-marker.inc';
$dir = sys_get_temp_dir() . '/php-libvips-109-' . getmypid();
mkdir($dir);
vips_test_build_marker($dir, 'marker.so');
$out = "$dir/out.txt";

$child = <<<'PHP'
[, $dir, $out] = $argv;
putenv("LIBHEIF_PLUGIN_PATH=$dir");
putenv("MARKER_OUT=$out");
// libheif's plugins load while libvips starts, so the extension refuses to start it while the
// variable differs from its value at the process's first request start...
try {
    Vips\Vips::loadableFormats();
} catch (Vips\Exception $e) {
    echo get_class($e), ': ', strstr($e->getMessage(), '. ', true), "\n";
}
var_dump(getenv('LIBHEIF_PLUGIN_PATH') === $dir);
// ...and starts it with the startup value once it is back; AVIF work after that, with the variable
// changed again, is refused too.
putenv('LIBHEIF_PLUGIN_PATH');
Vips\Vips::loadableFormats();
putenv("LIBHEIF_PLUGIN_PATH=$dir");
try {
    Vips\Image::fromString(file_get_contents($argv[3]))->writeToString(Vips\Format::Png);
} catch (Vips\Exception $e) {
    echo get_class($e), "\n";
}
PHP;
echo vips_test_child($child, ['MARKER_OUT' => $out], ['LIBHEIF_PLUGIN_PATH'],
    [$dir, $out, __DIR__ . '/images/quad.avif']);
var_dump(is_file($out));
vips_test_rmdir($dir);
--EXPECT--
Vips\Exception: Environment variable LIBHEIF_PLUGIN_PATH differs from its value at startup; refusing to run libvips
bool(true)
Vips\Exception
bool(false)
