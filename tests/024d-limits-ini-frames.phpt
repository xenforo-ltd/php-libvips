--TEST--
libvips.max_frames limits the frame count
--EXTENSIONS--
libvips
--INI--
libvips.max_frames=2
--FILE--
<?php
try {
    Vips\Image::fromString(file_get_contents(__DIR__ . '/images/anim.gif'));
    echo "loaded\n";
} catch (Vips\LimitExceededException $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
--EXPECT--
Vips\LimitExceededException: Image frame count 3 exceeds the limit of 2
