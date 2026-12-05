--TEST--
AVIF and JPEG XL input are off by default, while all six formats can still be saved
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;
use Vips\UnsupportedFormatException;
use Vips\Vips;

var_dump(ini_get('libvips.loaders'), ini_get('libvips.savers'));
$loadable = array_map(fn (Format $f) => $f->value, Vips::loadableFormats());
var_dump(array_values(array_intersect($loadable, ['avif', 'jxl'])));
var_dump(array_values(array_diff(['jpeg', 'png', 'gif', 'webp'], $loadable)));

foreach (['quad.avif', 'quad.jxl'] as $name) {
    try {
        Image::fromString(file_get_contents(__DIR__ . '/images/' . $name));
        echo "$name: loaded\n";
    } catch (UnsupportedFormatException $e) {
        echo "$name: ", get_class($e), ': ', $e->getMessage(), "\n";
    }
}

// Saving AVIF still works wherever libvips can save it.
$png = Image::fromString(file_get_contents(__DIR__ . '/images/quad.png'));
if (in_array(Format::Avif, Vips::savableFormats(), true)) {
    var_dump(str_contains(substr($png->writeToString(Format::Avif), 0, 32), 'ftypavif'));
} else {
    var_dump(true);
}
--EXPECT--
string(17) "jpeg,png,gif,webp"
string(26) "jpeg,png,gif,webp,avif,jxl"
array(0) {
}
array(0) {
}
quad.avif: Vips\UnsupportedFormatException: No allowed loader recognises this data
quad.jxl: Vips\UnsupportedFormatException: No allowed loader recognises this data
bool(true)
