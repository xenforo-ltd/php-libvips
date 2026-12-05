--TEST--
Image::thumbnail() crops to fill the box
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Crop;
use Vips\Image;
use Vips\Size;

function dims(Image $i): string { return $i->width() . 'x' . $i->height(); }

$q = Image::fromFile(__DIR__ . '/images/quad.jpg');
foreach ([Crop::None, Crop::Centre, Crop::Attention, Crop::Entropy] as $crop) {
    echo $crop->name, ' ', dims($q->thumbnail(32, 32, crop: $crop)), "\n";
}
// Derived input takes the same path through vips_thumbnail_image().
echo dims($q->thumbnail(60)->thumbnail(20, 20, crop: Crop::Centre)), "\n";
// Never larger than the frame unless Size allows it.
echo dims($q->thumbnail(128, 128, crop: Crop::Centre)), "\n";
echo dims($q->thumbnail(128, 128, crop: Crop::Centre, size: Size::Both)), "\n";
echo dims($q->thumbnail(40, 10, crop: Crop::Centre)), "\n";
// A centre crop of a 64x48 quad to 24x24 keeps red top-left and white bottom-right.
$c = $q->thumbnail(24, 24, crop: Crop::Centre);
$tl = $c->pixelAt(1, 1);
$br = $c->pixelAt(22, 22);
var_dump($tl['red'] > 200 && $tl['green'] < 60, $br['red'] > 200 && $br['green'] > 200 && $br['blue'] > 200);
--EXPECT--
None 32x24
Centre 32x32
Attention 32x32
Entropy 32x32
20x20
64x48
128x128
40x10
bool(true)
bool(true)
