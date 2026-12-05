--TEST--
libvips.max_width limits the width
--EXTENSIONS--
libvips
--INI--
libvips.max_width=63
--FILE--
<?php
try {
    Vips\Image::fromString(file_get_contents(__DIR__ . '/images/quad.png'));
    echo "loaded\n";
} catch (Vips\LimitExceededException $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
--EXPECT--
Vips\LimitExceededException: Image width 64 exceeds the limit of 63
