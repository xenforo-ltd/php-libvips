--TEST--
Image::blank() makes a plain image and enforces the INI limits
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;

$b = Image::blank(10, 5);
var_dump($b->width(), $b->height(), $b->frames(), $b->format(), $b->hasAlpha(), $b->bands(), $b->colourspace());
$t = Image::blank(3, 2, 'transparent');
var_dump($t->hasAlpha(), $t->bands());
var_dump(Image::blank(3, 2, [1, 2, 3, 4])->hasAlpha());
var_dump(Image::blank(3, 2, [1, 2, 3])->hasAlpha());

foreach ([[0, 5], [5, -1], [-3, -3]] as [$w, $h]) {
    try {
        Image::blank($w, $h);
    } catch (ValueError $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}
foreach ([[20000, 10], [10, 20000], [16000, 16000]] as [$w, $h]) {
    try {
        Image::blank($w, $h);
    } catch (Vips\LimitExceededException $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}
echo "done\n";
--EXPECTF--
int(10)
int(5)
int(1)
NULL
bool(false)
int(3)
string(4) "srgb"
bool(true)
int(4)
bool(true)
bool(false)
ValueError: Vips\Image::blank(): Argument #1 ($width) must be greater than 0
ValueError: Vips\Image::blank(): Argument #2 ($height) must be greater than 0
ValueError: Vips\Image::blank(): Argument #1 ($width) must be greater than 0
Vips\LimitExceededException: %s
Vips\LimitExceededException: %s
Vips\LimitExceededException: %s
done
