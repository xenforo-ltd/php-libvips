--TEST--
libvips.max_eval_time stops a slow save with TimeoutException, from writeToString() and writeToFile()
--EXTENSIONS--
libvips
zlib
--INI--
libvips.max_eval_time=0.05
--FILE--
<?php
use Vips\Format;
use Vips\Image;
use Vips\TimeoutException;

require __DIR__ . '/noise-png.inc';
// VIPS_TEST_TIME_FACTOR scales the absolute bounds for slow (ASan, valgrind) builds.
$factor = (float)(getenv('VIPS_TEST_TIME_FACTOR') ?: 1);
$img = Image::fromString(vips_test_noise_png(1200, 1200));

$t = microtime(true);
try {
    $img->writeToString(Format::Png, ['compression' => 9]);
    echo "completed\n";
} catch (TimeoutException $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
var_dump(microtime(true) - $t < 5 * $factor);

$p = sys_get_temp_dir() . '/vips-047-' . bin2hex(random_bytes(8)) . '.png';
$t = microtime(true);
try {
    $img->writeToFile($p, Format::Png, ['compression' => 9]);
    echo "completed\n";
} catch (TimeoutException $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
var_dump(microtime(true) - $t < 5 * $factor);
var_dump(file_exists($p));
@unlink($p);
?>
--EXPECT--
Vips\TimeoutException: Image processing exceeded libvips.max_eval_time
bool(true)
Vips\TimeoutException: Image processing exceeded libvips.max_eval_time
bool(true)
bool(false)
