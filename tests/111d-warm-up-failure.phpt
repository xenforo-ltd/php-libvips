--TEST--
When the warm-up save that creates libimagequant's thread pool fails, GIF and palette PNG saving are refused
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
if (!in_array(Vips\Format::Gif, Vips\Vips::savableFormats(), true)) {
    die('skip no GIF saver');
}
?>
--FILE--
<?php
require __DIR__ . '/env-marker.inc';
// Otherwise the pool would be made at the first such save, under that request's environment and
// without the size the extension gives it. The fault-injection build treats the warm-up as failed when
// the startup environment has PHP_VIPS_TEST_WARM_UP_FAILURE=1. The CLI logs to stderr, which the child
// shares.
$child = <<<'PHP'
$try = function (string $label, callable $f): void {
    try {
        $result = strlen($f()) > 0 ? 'saved' : 'empty';
    } catch (Vips\Exception $e) {
        $result = get_class($e) . ': ' . $e->getMessage();
    }
    echo "$label: $result\n";
};
$savable = implode(',', array_map(fn ($f) => $f->value, Vips\Vips::savableFormats()));
echo "savable: $savable\n";
$img = Vips\Image::blank(2, 2);
$try('gif', fn () => $img->writeToString(Vips\Format::Gif));
$try('palette png', fn () => $img->writeToString(Vips\Format::Png, ['palette' => true]));
$try('png', fn () => $img->writeToString(Vips\Format::Png));
PHP;
$ini = ['libvips.savers' => 'png,gif,jpeg'];
echo "-- warm-up failed\n", vips_test_child($child, ['PHP_VIPS_TEST_WARM_UP_FAILURE' => '1'], [], [], $ini);
echo "-- warm-up failed, PNG saving only\n",
    vips_test_child($child, ['PHP_VIPS_TEST_WARM_UP_FAILURE' => '1'], [], [], ['libvips.savers' => 'png']);
echo "-- warm-up worked\n", vips_test_child($child, [], ['PHP_VIPS_TEST_WARM_UP_FAILURE'], [], $ini);
?>
--EXPECTF--
-- warm-up failed
%Sphp-libvips: the GIF (or palette PNG) save that creates libimagequant's thread pool during initialisation failed; GIF and palette PNG saving are refused in this process
savable: jpeg,png
gif: Vips\UnsupportedFormatException: Saving gif is not available: libimagequant could not be initialised when libvips started (see the server's error log)
palette png: Vips\UnsupportedFormatException: Saving png with a palette is not available: libimagequant could not be initialised when libvips started (see the server's error log)
png: saved
-- warm-up failed, PNG saving only
%Sphp-libvips: the GIF (or palette PNG) save that creates libimagequant's thread pool during initialisation failed; GIF and palette PNG saving are refused in this process
savable: png
gif: Vips\UnsupportedFormatException: Saving gif is not allowed or not available
palette png: Vips\UnsupportedFormatException: Saving png with a palette is not available: libimagequant could not be initialised when libvips started (see the server's error log)
png: saved
-- warm-up worked
savable: jpeg,png,gif
gif: saved
palette png: saved
png: saved
