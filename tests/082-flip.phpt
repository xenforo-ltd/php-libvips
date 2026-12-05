--TEST--
Image::flip() mirrors the image
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Direction;
use Vips\Image;

require __DIR__ . '/gif-frames.inc';

function corners(Image $i): string {
    $w = $i->width();
    $h = $i->height();
    return sprintf('%dx%d %s', $w, $h, implode(',', array_map(
        fn (array $p) => vips_test_colour_name($i->pixelAt($p[0], $p[1])),
        [[0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1]]
    )));
}

$q = Image::fromFile(__DIR__ . '/images/quad.png');
foreach (Direction::cases() as $d) {
    echo $d->name, ' ', corners($q->flip($d)), "\n";
}
echo 'twice ', corners($q->flip(Direction::Horizontal)->flip(Direction::Horizontal)), "\n";
// Both is a half turn.
echo 'both=180 ', corners($q->flip(Direction::Both)) === corners($q->rotate(180)) ? 'yes' : 'no', "\n";
try {
    $q->flip('Horizontal');
} catch (TypeError $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
--EXPECT--
Horizontal 64x48 green,red,white,blue
Vertical 64x48 blue,white,red,green
Both 64x48 white,blue,green,red
twice 64x48 red,green,blue,white
both=180 yes
TypeError: Vips\Image::flip(): Argument #1 ($direction) must be of type Vips\Direction, string given
