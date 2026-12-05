--TEST--
Image::rotate() by right angles turns clockwise
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;

require __DIR__ . '/gif-frames.inc';

function corners(Image $i): string {
    $w = $i->width();
    $h = $i->height();
    return sprintf('%dx%d bands=%d %s', $w, $h, $i->bands(), implode(',', array_map(
        fn (array $p) => vips_test_colour_name($i->pixelAt($p[0], $p[1])),
        [[0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1]]
    )));
}

$q = Image::fromFile(__DIR__ . '/images/quad.png');
foreach ([0, 90, 180, 270, 360, -90, -180, -270, 450, 720, -360, 90.0, -0.0, 1e6 * 360 + 90] as $deg) {
    echo var_export($deg, true), ' ', corners($q->rotate($deg)), "\n";
}
// The background is ignored for right angles: nothing new is uncovered.
echo corners($q->rotate(90, 'transparent')), "\n";
echo corners($q->rotate(90, '#ff000080')), "\n";
// Turned twice is the same as turned once by the sum.
echo corners($q->rotate(90)->rotate(90)), "\n";
// The orientation tag is left alone: only autoOrient() acts on it.
echo Image::fromFile(__DIR__ . '/images/orient-6.jpg')->rotate(90)->orientation(), "\n";
--EXPECT--
0 64x48 bands=3 red,green,blue,white
90 48x64 bands=3 blue,red,white,green
180 64x48 bands=3 white,blue,green,red
270 48x64 bands=3 green,white,red,blue
360 64x48 bands=3 red,green,blue,white
-90 48x64 bands=3 green,white,red,blue
-180 64x48 bands=3 white,blue,green,red
-270 48x64 bands=3 blue,red,white,green
450 48x64 bands=3 blue,red,white,green
720 64x48 bands=3 red,green,blue,white
-360 64x48 bands=3 red,green,blue,white
90.0 48x64 bands=3 blue,red,white,green
-0.0 64x48 bands=3 red,green,blue,white
360000090.0 48x64 bands=3 blue,red,white,green
48x64 bands=3 blue,red,white,green
48x64 bands=3 blue,red,white,green
64x48 bands=3 white,blue,green,red
6
