--TEST--
libvips.max_input_bytes=10 rejects a buffered wrapper
--EXTENSIONS--
libvips
--INI--
libvips.max_input_bytes=10
--FILE--
<?php
try {
    Vips\Image::fromFile('data://image/png;base64,' . base64_encode(file_get_contents(__DIR__ . '/images/quad.png')));
    echo "loaded\n";
} catch (Vips\LimitExceededException $e) {
    echo get_class($e), "\n";
}
--EXPECT--
Vips\LimitExceededException
