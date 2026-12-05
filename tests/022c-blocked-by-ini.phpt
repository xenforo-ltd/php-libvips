--TEST--
libvips.loaders restricts which formats load
--EXTENSIONS--
libvips
--INI--
libvips.loaders=png
--FILE--
<?php
use Vips\Image;

echo Image::fromString(file_get_contents(__DIR__ . '/images/quad.png'))->width(), "\n";
try {
    Image::fromString(file_get_contents(__DIR__ . '/images/quad.jpg'));
    echo "loaded\n";
} catch (Vips\UnsupportedFormatException $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
--EXPECT--
64
Vips\UnsupportedFormatException: No allowed loader recognises this data
