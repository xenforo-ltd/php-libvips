--TEST--
Image::thumbnail() rejects bad sizes and checks the output against the limits before resizing
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Crop;
use Vips\Image;
use Vips\Size;

$q = Image::fromFile(__DIR__ . '/images/quad.jpg');
$calls = [
    fn() => $q->thumbnail(0),
    fn() => $q->thumbnail(-5),
    fn() => $q->thumbnail(PHP_INT_MIN),
    fn() => $q->thumbnail(10, 0),
    fn() => $q->thumbnail(10, -1),
    fn() => $q->thumbnail(20000, size: Size::Both),
    fn() => $q->thumbnail(20000, 10, size: Size::Force),
    fn() => $q->thumbnail(10, 20000, size: Size::Force),
    fn() => $q->thumbnail(PHP_INT_MAX, size: Size::Both),
    fn() => $q->thumbnail(16000, 16000, size: Size::Force),
    fn() => $q->thumbnail(16000, 16000, crop: Crop::Centre, size: Size::Both),
    fn() => Image::fromFile(__DIR__ . '/images/anim.gif')->thumbnail(12000, size: Size::Both),
    // A thin strip filling a square box: the 192x192 result is fine, but the resized image it is
    // cut from (3145728x192) is not. Derived and pristine (shrink-on-load) paths.
    fn() => Image::blank(16384, 1, '#ff0000')->thumbnail(192, 192, Crop::Centre, Size::Both),
    fn() => Image::fromString(Image::blank(16384, 1, '#ff0000')->writeToString(Vips\Format::Png))
        ->thumbnail(192, 192, Crop::Centre, Size::Both),
    fn() => Image::fromString(Image::blank(1, 16384, '#ff0000')->writeToString(Vips\Format::Png))
        ->thumbnail(192, 192, Crop::Attention, Size::Both),
];
foreach ($calls as $call) {
    try {
        $t = $call();
        echo 'accepted ', $t->width(), 'x', $t->height(), "\n";
    } catch (ValueError | Vips\LimitExceededException $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}
// Huge boxes are fine when the image only shrinks.
$t = $q->thumbnail(PHP_INT_MAX, PHP_INT_MAX);
echo $t->width(), 'x', $t->height(), "\n";
$t = $q->thumbnail(PHP_INT_MAX, 12);
echo $t->width(), 'x', $t->height(), "\n";
// Nothing was allocated for the rejected strips.
var_dump(Vips\Vips::memoryStats()['memoryHighwater'] < 50000000);
// A strip within the limits still crops.
$t = Image::blank(2000, 1, '#ff0000')->thumbnail(100, 100, Crop::Centre, Size::Both);
echo $t->width(), 'x', $t->height(), "\n";
// Right at the limits.
$t = $q->thumbnail(16384, 3051, size: Size::Force);
echo $t->width(), 'x', $t->height(), "\n";
// Wrong types.
try {
    $q->thumbnail(10, crop: Size::Down);
} catch (TypeError $e) {
    echo get_class($e), "\n";
}
--EXPECT--
ValueError: Vips\Image::thumbnail(): Argument #1 ($width) must be greater than 0
ValueError: Vips\Image::thumbnail(): Argument #1 ($width) must be greater than 0
ValueError: Vips\Image::thumbnail(): Argument #1 ($width) must be greater than 0
ValueError: Vips\Image::thumbnail(): Argument #2 ($height) must be greater than 0
ValueError: Vips\Image::thumbnail(): Argument #2 ($height) must be greater than 0
Vips\LimitExceededException: Image width 20000 exceeds the limit of 16384
Vips\LimitExceededException: Image width 20000 exceeds the limit of 16384
Vips\LimitExceededException: Image height 20000 exceeds the limit of 16384
Vips\LimitExceededException: Image size exceeds the largest size libvips supports
Vips\LimitExceededException: Image size 16000x16000 exceeds the limit of 50000000 pixels
Vips\LimitExceededException: Image size 16000x16000 exceeds the limit of 50000000 pixels
Vips\LimitExceededException: Image size 12000x9000 exceeds the limit of 50000000 pixels
Vips\LimitExceededException: Image size 3145728x192 exceeds the limit of 50000000 pixels
Vips\LimitExceededException: Image size 3145728x192 exceeds the limit of 50000000 pixels
Vips\LimitExceededException: Image size 192x3145728 exceeds the limit of 50000000 pixels
64x48
16x12
bool(true)
100x100
16384x3051
TypeError
