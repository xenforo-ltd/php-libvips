--TEST--
LIBHEIF_PLUGIN_PATH set by PHP code is refused even when libheif's first initialisation failed
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (!function_exists('proc_open')) {
    die('skip proc_open() is not available');
}
require __DIR__ . '/env-marker.inc';
$dir = sys_get_temp_dir() . '/php-libvips-109b-skip-' . getmypid();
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
// The administrator's plugin directory holds a library that is not a libheif plugin, so libheif's
// first heif_init() fails. libheif then does not count itself as initialised and runs heif_init()
// again, reading LIBHEIF_PLUGIN_PATH again, at the next AVIF operation.
require __DIR__ . '/env-marker.inc';
$work = sys_get_temp_dir() . '/php-libvips-109b-' . getmypid();
mkdir($work);
mkdir("$work/admin");
mkdir("$work/tenant");
vips_test_build_marker("$work/admin", 'not-a-plugin.so');
vips_test_build_marker("$work/tenant", 'marker.so');
$out = "$work/out.txt";

$child = <<<'PHP'
[, $work, $out, $avif] = $argv;
Vips\Vips::loadableFormats();
$admin = getenv('LIBHEIF_PLUGIN_PATH');
putenv("LIBHEIF_PLUGIN_PATH=$work/tenant");
putenv("MARKER_OUT=$out");
try {
    Vips\Image::fromString(file_get_contents($avif))->writeToString(Vips\Format::Png);
    echo "decoded\n";
} catch (Vips\Exception $e) {
    echo get_class($e), ': ', strstr($e->getMessage(), '. ', true), "\n";
}
putenv("LIBHEIF_PLUGIN_PATH=$admin");
try {
    Vips\Image::fromString(file_get_contents($avif))->writeToString(Vips\Format::Png);
} catch (Vips\Exception $e) {
    // AVIF may not decode at all with libheif uninitialised; only the marker matters here.
}
PHP;
$output = vips_test_child($child, ['LIBHEIF_PLUGIN_PATH' => "$work/admin"], [], [$work, $out,
    __DIR__ . '/images/quad.avif']);
// libheif reports the library that is not a plugin on stderr.
echo implode("\n", array_filter(explode("\n", $output), fn ($l) => !str_contains($l, 'plugin_info'))), "\n";
var_dump(is_file($out));
vips_test_rmdir($work);
--EXPECT--
Vips\Exception: Environment variable LIBHEIF_PLUGIN_PATH differs from its value at startup; refusing to run libvips

bool(false)
