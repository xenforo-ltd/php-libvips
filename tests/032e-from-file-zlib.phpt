--TEST--
Image::fromFile() reads through compress.zlib://
--EXTENSIONS--
libvips
zlib
--FILE--
<?php
use Vips\Format;
use Vips\Image;

$path = sys_get_temp_dir() . '/php-libvips-032e-' . getmypid() . '.png.gz';
file_put_contents($path, gzencode(file_get_contents(__DIR__ . '/images/quad.png')));
$img = Image::fromFile("compress.zlib://$path");
unlink($path);
var_dump($img->width(), $img->height(), $img->format() === Format::Png);
--EXPECT--
int(64)
int(48)
bool(true)
