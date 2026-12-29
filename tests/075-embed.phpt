--TEST--
Image::embed() places the image on a canvas of any size and fills the rest with the background
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

require __DIR__ . '/gif-frames.inc';

function info(Image $i): string {
    return sprintf('%dx%d %s bands=%d', $i->width(), $i->height(), $i->colourspace(), $i->bands());
}
function rgba(Image $i, int $x, int $y): string {
    return implode(',', $i->pixelAt($x, $y));
}

// 64x48: red, green / blue, white.
$q = Image::fromFile(__DIR__ . '/images/quad.png');
$e = $q->embed(10, 20, 100, 80, 'black');
echo 'padded: ', info($e), ' ', $e->format()->value, ' outside ', rgba($e, 9, 19), ' ', rgba($e, 74, 68),
    ' inside ', vips_test_colour_name($e->pixelAt(10, 20)), ' ', vips_test_colour_name($e->pixelAt(73, 67)), "\n";

// Transparent by default, with an alpha band for it. An opaque background needs none.
$e = $q->embed(1, 1, 66, 50);
echo 'default: ', info($e), ' ', rgba($e, 0, 0), ' ', $e->pixelAt(1, 1)['alpha'], "\n";
$e = $q->embed(1, 1, 66, 50, '#33669980');
echo 'translucent: ', info($e), ' ', rgba($e, 0, 0), "\n";

// The parts beyond the canvas are cut off, on any side.
$e = $q->embed(-32, -24, 40, 40, 'black');
echo 'shifted: ', info($e), ' ', vips_test_colour_name($e->pixelAt(0, 0)), ' ', rgba($e, 35, 30), "\n";
$e = $q->embed(-32, 0, 32, 24, 'black');
echo 'inside: ', info($e), ' ', vips_test_colour_name($e->pixelAt(0, 0)), ' ', vips_test_colour_name($e->pixelAt(31, 23)), "\n";
foreach ([[-64, 0], [0, -48], [30, 0], [0, 20], [PHP_INT_MIN, PHP_INT_MAX]] as [$x, $y]) {
    $e = $q->embed($x, $y, 30, 20, '#336699');
    echo "outside ($x, $y): ", info($e), ' ', rgba($e, 0, 0), ' ', rgba($e, 29, 19), "\n";
}

// The image's own transparency is kept: the background only fills what it does not cover.
$t = Image::blank(10, 10, '#ff000040')->embed(5, 5, 20, 20, 'white');
echo 'own alpha: ', info($t), ' ', rgba($t, 0, 0), ' ', rgba($t, 10, 10), "\n";
$t = Image::blank(10, 10, 'transparent')->embed(5, 5, 20, 20, [1, 2, 3]);
echo 'own transparency: ', rgba($t, 0, 0), ' ', rgba($t, 10, 10), "\n";

// The same size and place: the same image.
$s = $q->embed(0, 0, 64, 48);
echo 'same: ', info($s), "\n";

// The canvas is 8-bit sRGB, or grey when the image and the background both are.
foreach (['grey.png' => ['white', '#ff0000'], 'grey-alpha.png' => ['white'], 'rgb16.png' => ['white'], 'cmyk.jpg' => ['white']] as $name => $colours) {
    foreach ($colours as $colour) {
        $i = Image::fromFile(__DIR__ . "/images/$name");
        $e = $i->embed(2, 2, 70, 60, $colour);
        $near = max(array_map(fn ($a, $b) => abs($a - $b), $i->pixelAt(5, 5), $e->pixelAt(7, 7))) <= 1;
        echo "$name $colour: ", info($e), ' ', rgba($e, 0, 0), ' ', $near ? 'kept' : 'changed', "\n";
    }
}

foreach ([[0, 0, 0, 10], [0, 0, 10, 0], [0, 0, -1, 10], [0, 0, 100, 100, 'purple'], [0, 0, 64, 48, 'purple']] as $args) {
    try {
        $q->embed(...$args);
        echo 'accepted ', json_encode($args), "\n";
    } catch (ValueError $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}
echo 'input: ', info($q), "\n";
--EXPECT--
padded: 100x80 srgb bands=3 png outside 0,0,0,255 0,0,0,255 inside red white
default: 66x50 srgb bands=4 0,0,0,0 255
translucent: 66x50 srgb bands=4 51,102,153,128
shifted: 40x40 srgb bands=3 white 0,0,0,255
inside: 32x24 srgb bands=3 green green
outside (-64, 0): 30x20 srgb bands=3 51,102,153,255 51,102,153,255
outside (0, -48): 30x20 srgb bands=3 51,102,153,255 51,102,153,255
outside (30, 0): 30x20 srgb bands=3 51,102,153,255 51,102,153,255
outside (0, 20): 30x20 srgb bands=3 51,102,153,255 51,102,153,255
outside (-9223372036854775808, 9223372036854775807): 30x20 srgb bands=3 51,102,153,255 51,102,153,255
own alpha: 20x20 srgb bands=4 255,255,255,255 255,0,0,64
own transparency: 1,2,3,255 0,0,0,0
same: 64x48 srgb bands=3
grey.png white: 70x60 b-w bands=1 255,255,255,255 kept
grey.png #ff0000: 70x60 srgb bands=3 255,0,0,255 kept
grey-alpha.png white: 70x60 b-w bands=2 255,255,255,255 kept
rgb16.png white: 70x60 srgb bands=3 255,255,255,255 kept
cmyk.jpg white: 70x60 srgb bands=3 255,255,255,255 kept
ValueError: Vips\Image::embed(): Argument #3 ($width) must be greater than 0
ValueError: Vips\Image::embed(): Argument #4 ($height) must be greater than 0
ValueError: Vips\Image::embed(): Argument #3 ($width) must be greater than 0
ValueError: Vips\Image::embed(): Argument #5 ($background) must be white, black, transparent, #rgb, #rrggbb, #rrggbbaa, or a list of 3 or 4 integers between 0 and 255
ValueError: Vips\Image::embed(): Argument #5 ($background) must be white, black, transparent, #rgb, #rrggbb, #rrggbbaa, or a list of 3 or 4 integers between 0 and 255
input: 64x48 srgb bands=3
