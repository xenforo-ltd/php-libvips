--TEST--
libvips.max_eval_time=0 lets a slow save finish, and an image that timed out saves again afterwards
--EXTENSIONS--
libvips
zlib
--INI--
libvips.max_eval_time=0
--FILE--
<?php
use Vips\Format;
use Vips\Image;
use Vips\TimeoutException;

require __DIR__ . '/noise-png.inc';
$img = Image::fromString(vips_test_noise_png(1200, 1200));

$first = $img->writeToString(Format::Png, ['compression' => 9]);
var_dump(Image::fromString($first)->width());

// The startup value is 0 (no limit), so the script may set a limit and remove it again.
var_dump(ini_set('libvips.max_eval_time', '0.05'));
try {
    $img->writeToString(Format::Png, ['compression' => 9]);
    echo "completed\n";
} catch (TimeoutException $e) {
    echo get_class($e), "\n";
}

var_dump(ini_set('libvips.max_eval_time', '0'));
var_dump($img->writeToString(Format::Png, ['compression' => 9]) === $first);
?>
--EXPECT--
int(1200)
string(1) "0"
Vips\TimeoutException
string(4) "0.05"
bool(true)
