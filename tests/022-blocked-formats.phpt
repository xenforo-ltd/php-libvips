--TEST--
Formats outside the allowlist are rejected
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;

foreach (['blocked.tif', 'blocked.svg'] as $name) {
    try {
        Image::fromString(file_get_contents(__DIR__ . '/images/' . $name));
        echo "$name: loaded\n";
    } catch (Vips\UnsupportedFormatException $e) {
        echo "$name: ", get_class($e), ': ', $e->getMessage(), "\n";
    }
}
--EXPECT--
blocked.tif: Vips\UnsupportedFormatException: No allowed loader recognises this data
blocked.svg: Vips\UnsupportedFormatException: No allowed loader recognises this data
