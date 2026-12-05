--TEST--
libvips.savers restricts which formats writeToString() may produce
--EXTENSIONS--
libvips
--INI--
libvips.savers=png
--FILE--
<?php
use Vips\Format;
use Vips\Image;

$img = Image::fromString(file_get_contents(__DIR__ . '/images/quad.jpg'));
echo Image::fromString($img->writeToString(Format::Png))->format()->value, "\n";
foreach ([Format::Jpeg, Format::Gif, Format::Webp, Format::Avif, Format::Jxl] as $f) {
    try {
        $img->writeToString($f);
        echo "{$f->value}: written\n";
    } catch (Vips\UnsupportedFormatException $e) {
        echo "{$f->value}: ", get_class($e), ': ', $e->getMessage(), "\n";
    }
}
--EXPECT--
png
jpeg: Vips\UnsupportedFormatException: Saving jpeg is not allowed or not available
gif: Vips\UnsupportedFormatException: Saving gif is not allowed or not available
webp: Vips\UnsupportedFormatException: Saving webp is not allowed or not available
avif: Vips\UnsupportedFormatException: Saving avif is not allowed or not available
jxl: Vips\UnsupportedFormatException: Saving jxl is not allowed or not available
