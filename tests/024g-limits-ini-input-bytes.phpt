--TEST--
libvips.max_input_bytes limits the input size
--EXTENSIONS--
libvips
--INI--
libvips.max_input_bytes=169
--FILE--
<?php
try {
    Vips\Image::fromString(file_get_contents(__DIR__ . '/images/quad.png'));
    echo "loaded\n";
} catch (Vips\LimitExceededException $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
--EXPECT--
Vips\LimitExceededException: Input size 170 bytes exceeds the limit of 169 bytes
