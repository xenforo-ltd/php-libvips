--TEST--
The failOn option may not be less strict than libvips.fail_on
--EXTENSIONS--
libvips
--INI--
libvips.fail_on=error
--FILE--
<?php
use Vips\Image;

$data = file_get_contents(__DIR__ . '/images/quad.png');
foreach (['none', 'truncated', 'error', 'warning'] as $level) {
    try {
        Image::fromString($data, ['failOn' => $level]);
        echo "$level: loaded\n";
    } catch (ValueError $e) {
        echo "$level: ", $e->getMessage(), "\n";
    }
}
--EXPECT--
none: Vips\Image::fromString(): Argument #2 ($options) option "failOn" must not be less strict than libvips.fail_on ("error")
truncated: Vips\Image::fromString(): Argument #2 ($options) option "failOn" must not be less strict than libvips.fail_on ("error")
error: loaded
warning: loaded
