--TEST--
libvips.max_pixels limits pixels per frame
--EXTENSIONS--
libvips
--INI--
libvips.max_pixels=3071
--FILE--
<?php
try {
    Vips\Image::fromString(file_get_contents(__DIR__ . '/images/quad.png'));
    echo "loaded\n";
} catch (Vips\LimitExceededException $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
--EXPECT--
Vips\LimitExceededException: Image size 64x48 exceeds the limit of 3071 pixels
