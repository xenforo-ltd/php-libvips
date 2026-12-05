--TEST--
Image::resize() and Image::crop() reject bad geometry and check the limits first
--EXTENSIONS--
libvips
--INI--
libvips.max_total_pixels=10000
--FILE--
<?php
use Vips\Image;

$q = Image::fromFile(__DIR__ . '/images/quad.png');
$a = Image::fromFile(__DIR__ . '/images/anim.gif');
$calls = [
    fn() => $q->crop(60, 0, 10, 10),
    fn() => $q->crop(0, 40, 10, 10),
    fn() => $q->crop(-1, 0, 1, 1),
    fn() => $q->crop(0, -1, 1, 1),
    fn() => $q->crop(64, 0, 1, 1),
    fn() => $q->crop(0, 48, 1, 1),
    fn() => $q->crop(0, 0, 0, 1),
    fn() => $q->crop(0, 0, 1, 0),
    fn() => $q->crop(0, 0, 65, 1),
    fn() => $q->crop(1, 0, PHP_INT_MAX, 1),
    fn() => $q->crop(PHP_INT_MAX, 0, 1, 1),
    fn() => $q->crop(PHP_INT_MIN, 0, 1, 1),
    fn() => $q->crop(0, 0, 1, PHP_INT_MIN),
    // Within the strip of frames, but not within one frame.
    fn() => $a->crop(0, 0, 10, 31),
    fn() => $a->crop(0, 30, 10, 10),
    fn() => $q->resize(0, 5),
    fn() => $q->resize(5, -1),
    fn() => $q->resize(PHP_INT_MIN, 5),
    fn() => $q->resize(20000, 10),
    fn() => $q->resize(10, 20000),
    fn() => $q->resize(PHP_INT_MAX, 1),
    fn() => $q->resize(101, 100),
    // 3600 pixels a frame is fine; 3 frames of them are not.
    fn() => $a->resize(40, 90),
];
foreach ($calls as $call) {
    try {
        $t = $call();
        echo 'accepted ', $t->width(), 'x', $t->height(), "\n";
    } catch (ValueError | Vips\LimitExceededException $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}
// Nothing was allocated for the rejected sizes.
var_dump(Vips\Vips::memoryStats()['memoryHighwater'] < 50000000);
$t = $q->resize(100, 100);
echo $t->width(), 'x', $t->height(), "\n";
$t = $a->resize(40, 80);
echo $t->width(), 'x', $t->height(), ' frames=', $t->frames(), "\n";
--EXPECT--
ValueError: Vips\Image::crop(): Argument #3 ($width) must be between 1 and 4
ValueError: Vips\Image::crop(): Argument #4 ($height) must be between 1 and 8
ValueError: Vips\Image::crop(): Argument #1 ($x) must be between 0 and 63
ValueError: Vips\Image::crop(): Argument #2 ($y) must be between 0 and 47
ValueError: Vips\Image::crop(): Argument #1 ($x) must be between 0 and 63
ValueError: Vips\Image::crop(): Argument #2 ($y) must be between 0 and 47
ValueError: Vips\Image::crop(): Argument #3 ($width) must be between 1 and 64
ValueError: Vips\Image::crop(): Argument #4 ($height) must be between 1 and 48
ValueError: Vips\Image::crop(): Argument #3 ($width) must be between 1 and 64
ValueError: Vips\Image::crop(): Argument #3 ($width) must be between 1 and 63
ValueError: Vips\Image::crop(): Argument #1 ($x) must be between 0 and 63
ValueError: Vips\Image::crop(): Argument #1 ($x) must be between 0 and 63
ValueError: Vips\Image::crop(): Argument #4 ($height) must be between 1 and 48
ValueError: Vips\Image::crop(): Argument #4 ($height) must be between 1 and 30
ValueError: Vips\Image::crop(): Argument #2 ($y) must be between 0 and 29
ValueError: Vips\Image::resize(): Argument #1 ($width) must be greater than 0
ValueError: Vips\Image::resize(): Argument #2 ($height) must be greater than 0
ValueError: Vips\Image::resize(): Argument #1 ($width) must be greater than 0
Vips\LimitExceededException: Image width 20000 exceeds the limit of 16384
Vips\LimitExceededException: Image height 20000 exceeds the limit of 16384
Vips\LimitExceededException: Image size exceeds the largest size libvips supports
Vips\LimitExceededException: Image total pixel count (all frames) exceeds the limit of 10000
Vips\LimitExceededException: Image total pixel count (all frames) exceeds the limit of 10000
bool(true)
100x100
40x80 frames=3
