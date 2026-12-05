--TEST--
Image::thumbnail() requires a height with Size::Force
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;
use Vips\Size;

$image = Image::blank(40, 40, 'black');
try {
    $image->thumbnail(64, null, size: Size::Force);
    echo "accepted\n";
} catch (ValueError | Vips\LimitExceededException $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
--EXPECT--
ValueError: Vips\Image::thumbnail(): Argument #2 ($height) is required when $size is Size::Force
