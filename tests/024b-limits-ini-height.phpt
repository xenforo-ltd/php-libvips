--TEST--
libvips.max_height limits the (page) height
--EXTENSIONS--
libvips
--INI--
libvips.max_height=47
--FILE--
<?php
try {
    Vips\Image::fromString(file_get_contents(__DIR__ . '/images/quad.png'));
    echo "loaded\n";
} catch (Vips\LimitExceededException $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
--EXPECT--
Vips\LimitExceededException: Image height 48 exceeds the limit of 47
