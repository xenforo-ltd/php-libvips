--TEST--
A WebP whose header loads but whose pixels cannot be decoded throws DecodeException when written
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

// One bit of quad.webp's VP8L bitstream flipped: the header still reads, the pixels do not, and
// libvips reports it as "webp2vips: unable to read pixels".
$data = file_get_contents(__DIR__ . '/images/quad.webp');
$data[30] = chr(ord($data[30]) ^ 1);
// libvips 8.14 and 8.15 do not always report a decode failure: they can write the damaged image
// instead (fixed in 8.16). Only there may a case below be written.
$lenient = version_compare(Vips\Vips::version(), '8.14.0', '>=') && version_compare(Vips\Vips::version(), '8.16.0', '<');
$img = Image::fromString($data);
echo $img->width(), 'x', $img->height(), "\n";
foreach ([Format::Png, Format::Jpeg, Format::Webp, Format::Gif] as $f) {
    try {
        Image::fromString($data)->writeToString($f);
        echo "{$f->value}: written", $lenient ? ' (libvips 8.14/8.15)' : '', "\n";
    } catch (Vips\Exception $e) {
        echo "{$f->value}: ", get_class($e), ': ', strtok($e->getMessage(), "\n"), "\n";
    }
}
--EXPECTF--
64x48
png: %r(Vips\\DecodeException: Unable to decode image: webp2vips: unable to read pixels|written \(libvips 8\.14\/8\.15\))%r
jpeg: %r(Vips\\DecodeException: Unable to decode image: webp2vips: unable to read pixels|written \(libvips 8\.14\/8\.15\))%r
webp: %r(Vips\\DecodeException: Unable to decode image: webp2vips: unable to read pixels|written \(libvips 8\.14\/8\.15\))%r
gif: %r(Vips\\DecodeException: Unable to decode image: webp2vips: unable to read pixels|written \(libvips 8\.14\/8\.15\))%r
