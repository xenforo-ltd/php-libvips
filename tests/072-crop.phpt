--TEST--
Image::crop() cuts out a rectangle
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;

$q = Image::fromFile(__DIR__ . '/images/quad.png');
$c = $q->crop(32, 0, 32, 24);
echo $c->width(), 'x', $c->height(), ' ', json_encode($c->pixelAt(0, 0)), "\n";
$c = $q->crop(0, 24, 32, 24);
echo $c->width(), 'x', $c->height(), ' ', json_encode($c->pixelAt(31, 23)), "\n";
$c = $q->crop(63, 47, 1, 1);
echo $c->width(), 'x', $c->height(), ' ', json_encode($c->pixelAt(0, 0)), "\n";
$c = $q->crop(0, 0, 64, 48);
echo $c->width(), 'x', $c->height(), ' ', json_encode($c->pixelAt(63, 0)), "\n";
// Crops of crops.
$c = $q->crop(16, 12, 32, 24)->crop(16, 0, 16, 12);
echo $c->width(), 'x', $c->height(), ' ', json_encode($c->pixelAt(0, 0)), "\n";
--EXPECT--
32x24 {"red":0,"green":255,"blue":0,"alpha":255}
32x24 {"red":0,"green":0,"blue":255,"alpha":255}
1x1 {"red":255,"green":255,"blue":255,"alpha":255}
64x48 {"red":0,"green":255,"blue":0,"alpha":255}
16x12 {"red":0,"green":255,"blue":0,"alpha":255}
