--TEST--
Image::thumbnail() leaves EXIF orientation alone unless autoOrient is set
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Crop;
use Vips\Format;
use Vips\Image;

require __DIR__ . '/gif-frames.inc';

function dims(Image $i): string { return $i->width() . 'x' . $i->height() . ' o=' . $i->orientation(); }

$o = Image::fromFile(__DIR__ . '/images/orient-6.jpg');
$t = $o->thumbnail(32);
echo dims($t), "\n";
echo dims(Image::fromString($t->writeToString(Format::Jpeg, ['stripMetadata' => false]))), "\n";

$r = $o->thumbnail(32, autoOrient: true);
echo dims($r), ' ', vips_test_colour_name($r->pixelAt(1, 1)), "\n";
echo dims(Image::fromString($r->writeToString(Format::Jpeg, ['stripMetadata' => false]))), "\n";
// The box applies to the upright image (48x64 for orientation 6).
echo dims($o->thumbnail(32, 24, autoOrient: true)), "\n";
echo dims($o->thumbnail(24, 32, autoOrient: true)), "\n";
echo dims($o->thumbnail(24, 24, crop: Crop::Centre, autoOrient: true)), "\n";
// Derived input.
echo dims($o->thumbnail(48)->thumbnail(32, autoOrient: true)), "\n";
// Every orientation comes out upright: the stored top-left quadrant (red) moves where the tag says.
foreach (range(2, 8) as $n) {
    $u = Image::fromFile(__DIR__ . "/images/orient-$n.jpg")->thumbnail(32, 32, autoOrient: true);
    echo $n, ' ', dims($u), ' ', vips_test_colour_name($u->pixelAt(1, 1)), "\n";
}
--EXPECT--
32x24 o=6
32x24 o=6
32x43 o=1 blue
32x43 o=1
18x24 o=1
24x32 o=1
24x24 o=1
32x43 o=1
2 32x24 o=1 green
3 32x24 o=1 white
4 32x24 o=1 blue
5 24x32 o=1 red
6 24x32 o=1 blue
7 24x32 o=1 white
8 24x32 o=1 green
