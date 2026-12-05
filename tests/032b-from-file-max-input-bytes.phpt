--TEST--
libvips.max_input_bytes applies to fromFile() for plain files and buffered wrappers
--EXTENSIONS--
libvips
--INI--
libvips.max_input_bytes=170
--FILE--
<?php
use Vips\Image;

// quad.png is 170 bytes, quad.jpg is larger.
$png = __DIR__ . '/images/quad.png';
var_dump(filesize($png));
var_dump(Image::fromFile($png)->width());
var_dump(Image::fromFile('data://image/png;base64,' . base64_encode(file_get_contents($png)))->width());

foreach ([__DIR__ . '/images/quad.jpg', 'data://image/jpeg;base64,' . base64_encode(file_get_contents(__DIR__ . '/images/quad.jpg'))] as $path) {
    try {
        Image::fromFile($path);
        echo "loaded\n";
    } catch (Vips\LimitExceededException $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}
--EXPECTF--
int(170)
int(64)
int(64)
Vips\LimitExceededException: Input size %d bytes exceeds the limit of 170 bytes
Vips\LimitExceededException: Input exceeds the limit of 170 bytes
