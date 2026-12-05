--TEST--
libvips.max_eval_time still applies when the operation cache holds the pipeline from an earlier save
--EXTENSIONS--
libvips
zlib
--INI--
libvips.max_eval_time=0
libvips.cache_max_ops=1000
libvips.cache_max_mem=1000000000
--FILE--
<?php
use Vips\Format;
use Vips\Image;
use Vips\TimeoutException;

require __DIR__ . '/noise-png.inc';
// VIPS_TEST_TIME_FACTOR scales the absolute bound for slow (ASan, valgrind) builds.
$factor = (float)(getenv('VIPS_TEST_TIME_FACTOR') ?: 1);
$img = Image::fromString(vips_test_noise_png(1200, 1200));

// Saved once without a limit: every cacheable operation of this pipeline is now in the cache.
$first = $img->writeToString(Format::Png, ['compression' => 9]);

ini_set('libvips.max_eval_time', '0.05');
for ($i = 0; $i < 2; $i++) {
    $t = microtime(true);
    try {
        $img->writeToString(Format::Png, ['compression' => 9]);
        echo "completed\n";
    } catch (TimeoutException $e) {
        echo get_class($e), "\n";
    }
    var_dump(microtime(true) - $t < 5 * $factor);
}

ini_set('libvips.max_eval_time', '0');
var_dump($img->writeToString(Format::Png, ['compression' => 9]) === $first);
?>
--EXPECT--
Vips\TimeoutException
bool(true)
Vips\TimeoutException
bool(true)
bool(true)
