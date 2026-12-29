--TEST--
A decode failure that libvips reports without any text is a DecodeException with a message, not an empty EncodeException
--EXTENSIONS--
libvips
--SKIPIF--
<?php
// Some PNG loaders refuse the damaged data at the header already, so they never get to the textless
// failure this test is about: libvips 8.12 (libpng) without failOn, with text; 8.14 (libpng,
// Debian 12) with failOn: 'warning', without text; libspng-based loaders (Ubuntu 24.04, Debian 13)
// with the checksum error. Any other failure here runs the test, and fails it.
$data = file_get_contents(__DIR__ . '/images/alpha.png');
$data[32] = "\xd9";
$header_refusals = [
    'Unable to read image header: png2vips: unable to read source source',
    'Unable to read image header',
    'Unable to read image header: pngload_source: invalid chunk checksum',
];
try {
    Vips\Image::fromString($data)->crop(0, 0, 4, 4)->width();
    Vips\Image::fromString($data, ['failOn' => 'warning']);
} catch (Vips\DecodeException $e) {
    if (in_array($e->getMessage(), $header_refusals, true)) {
        die('skip this libvips refuses the damaged PNG at the header: ' . $e->getMessage());
    }
}
--FILE--
<?php
use Vips\Format;
use Vips\Image;

// One byte of alpha.png's IDAT changed: libpng only warns about it, and with failOn: 'warning' the
// loader stops on that warning without setting any libvips error text (the warning itself goes to
// the discarded log). In a pipeline the saver then says nothing but that its input failed.
$data = file_get_contents(__DIR__ . '/images/alpha.png');
$data[32] = "\xd9";
echo Image::fromString($data)->crop(0, 0, 4, 4)->width(), " (loads and decodes without failOn)\n";

$ops = [
    'crop' => fn (Image $i) => $i->crop(0, 0, 4, 4),
    'sharpen' => fn (Image $i) => $i->sharpen(),
    'blur' => fn (Image $i) => $i->blur(2),
    'rotate' => fn (Image $i) => $i->rotate(90),
];
foreach ($ops as $name => $op) {
    foreach ([Format::Png, Format::Jpeg, Format::Webp] as $f) {
        try {
            $op(Image::fromString($data, ['failOn' => 'warning']))->writeToString($f);
            echo "$name {$f->value}: written\n";
        } catch (Vips\Exception $e) {
            echo "$name {$f->value}: ", get_class($e), ': ', $e->getMessage(), "\n";
        }
    }
}
// embed() reads the image again after it failed, and libvips 8.18 then has something to say.
try {
    Image::fromString($data, ['failOn' => 'warning'])->embed(1, 1, 40, 40)->writeToString(Format::Png);
    echo "embed: written\n";
} catch (Vips\Exception $e) {
    echo 'embed: ', get_class($e), ': ', substr($e->getMessage(), 0, 22), "\n";
}
--EXPECT--
4 (loads and decodes without failOn)
crop png: Vips\DecodeException: Unable to decode image: image data could not be decoded
crop jpeg: Vips\DecodeException: Unable to decode image: image data could not be decoded
crop webp: Vips\DecodeException: Unable to decode image: image data could not be decoded
sharpen png: Vips\DecodeException: Unable to decode image: image data could not be decoded
sharpen jpeg: Vips\DecodeException: Unable to decode image: image data could not be decoded
sharpen webp: Vips\DecodeException: Unable to decode image: image data could not be decoded
blur png: Vips\DecodeException: Unable to decode image: image data could not be decoded
blur jpeg: Vips\DecodeException: Unable to decode image: image data could not be decoded
blur webp: Vips\DecodeException: Unable to decode image: image data could not be decoded
rotate png: Vips\DecodeException: Unable to decode image: image data could not be decoded
rotate jpeg: Vips\DecodeException: Unable to decode image: image data could not be decoded
rotate webp: Vips\DecodeException: Unable to decode image: image data could not be decoded
embed: Vips\DecodeException: Unable to decode image
