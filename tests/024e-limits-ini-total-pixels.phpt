--TEST--
libvips.max_total_pixels limits pixels over all frames
--EXTENSIONS--
libvips
--INI--
libvips.max_total_pixels=3599
--FILE--
<?php
try {
    Vips\Image::fromString(file_get_contents(__DIR__ . '/images/anim.gif'));
    echo "loaded\n";
} catch (Vips\LimitExceededException $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
--EXPECT--
Vips\LimitExceededException: Image total pixel count (all frames) exceeds the limit of 3599
