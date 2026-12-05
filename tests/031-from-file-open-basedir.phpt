--TEST--
Image::fromFile() obeys open_basedir
--EXTENSIONS--
libvips
--INI--
open_basedir={PWD}/images-none
--FILE--
<?php
try {
    Vips\Image::fromFile(__DIR__ . '/images/quad.jpg');
    echo "loaded\n";
} catch (Vips\Exception $e) {
    echo get_class($e), ': ', $e->getMessage() === "Unable to open '" . __DIR__ . "/images/quad.jpg'" ? 'ok' : $e->getMessage(), "\n";
}
--EXPECTF--
%AVips\Exception: ok
