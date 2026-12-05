--TEST--
Image::sharpen() sharpens every frame and validates its parameters to the ranges libvips accepts
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

function info(Image $i): string {
    return sprintf('%dx%d %s bands=%d', $i->width(), $i->height(), $i->colourspace(), $i->bands());
}

$q = Image::fromFile(__DIR__ . '/images/quad.png');
$s = $q->sharpen();
echo 'quad.png: ', info($s), ' ', $s->format()->value, "\n";

// A soft edge gets steeper: sharpen a blurred step from black to light grey; its dark side gets
// darker and its light side lighter.
$soft = Image::fromString(Image::blank(64, 8, 'black')->composite(Image::blank(32, 8, '#c0c0c0'), 32, 0)
    ->resize(16, 2)->resize(64, 8)->writeToString(Format::Png));
$s = $soft->sharpen(2.0, 0.0, 1.0, 5.0);
printf("dark side darker %s, light side lighter %s\n",
    var_export($s->pixelAt(31, 4)['red'] < $soft->pixelAt(31, 4)['red'], true),
    var_export($s->pixelAt(35, 4)['red'] > $soft->pixelAt(35, 4)['red'], true));
// The defaults (libvips' own) are gentler: a mask of a pixel or two.
$j = Image::fromFile(__DIR__ . '/images/quad.jpg');
echo 'defaults change pixels: ', var_export($j->sharpen()->writeToString(Format::Png) !== $j->writeToString(Format::Png), true), "\n";

$a = Image::fromFile(__DIR__ . '/images/anim.gif');
$s = $a->sharpen();
printf("anim.gif: %s frames=%d delays=%s loop=%d\n", info($s), $s->frames(), json_encode($s->frameDelays()),
    $s->loopCount());

foreach (['grey.png', 'grey-alpha.png', 'alpha.png', 'rgb16.png', 'cmyk.jpg'] as $name) {
    $s = Image::fromFile(__DIR__ . "/images/$name")->sharpen();
    $r = Image::fromString($s->writeToString(Format::Png));
    echo "$name: ", info($s), ' saved ', info($r), "\n";
}

// The ends of every range.
foreach ([[0.000001, 0, 0, 0], [10, 1000000, 1000000, 1000000]] as $args) {
    $s = $q->sharpen(...$args);
    echo 'sharpen(', implode(', ', $args), '): ', strlen($s->writeToString(Format::Png)) > 0 ? 'ok' : 'empty', "\n";
}

$bad = [
    [-1], [0], [0.0000001], [10.000001], [NAN], [INF], [-INF],
    [0.5, -1], [0.5, 1000001], [0.5, NAN], [0.5, INF],
    [0.5, 2, -0.5], [0.5, 2, 1e7], [0.5, 2, NAN],
    [0.5, 2, 0, -3], [0.5, 2, 0, 1000000.5], [0.5, 2, 0, -INF],
];
foreach ($bad as $args) {
    try {
        $q->sharpen(...$args);
        echo 'accepted ', json_encode($args), "\n";
    } catch (ValueError $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}
echo 'input: ', info($q), "\n";
--EXPECT--
quad.png: 64x48 srgb bands=3 png
dark side darker true, light side lighter true
defaults change pixels: true
anim.gif: 40x30 srgb bands=3 frames=3 delays=[100,200,300] loop=0
grey.png: 32x32 b-w bands=1 saved 32x32 b-w bands=1
grey-alpha.png: 32x32 b-w bands=2 saved 32x32 b-w bands=2
alpha.png: 32x32 srgb bands=4 saved 32x32 srgb bands=4
rgb16.png: 32x32 rgb16 bands=3 saved 32x32 srgb bands=3
cmyk.jpg: 64x48 cmyk bands=4 saved 64x48 srgb bands=3
sharpen(1.0E-6, 0, 0, 0): ok
sharpen(10, 1000000, 1000000, 1000000): ok
ValueError: Vips\Image::sharpen(): Argument #1 ($sigma) must be between 0.000001 and 10
ValueError: Vips\Image::sharpen(): Argument #1 ($sigma) must be between 0.000001 and 10
ValueError: Vips\Image::sharpen(): Argument #1 ($sigma) must be between 0.000001 and 10
ValueError: Vips\Image::sharpen(): Argument #1 ($sigma) must be between 0.000001 and 10
ValueError: Vips\Image::sharpen(): Argument #1 ($sigma) must be between 0.000001 and 10
ValueError: Vips\Image::sharpen(): Argument #1 ($sigma) must be between 0.000001 and 10
ValueError: Vips\Image::sharpen(): Argument #1 ($sigma) must be between 0.000001 and 10
ValueError: Vips\Image::sharpen(): Argument #2 ($x1) must be between 0 and 1000000
ValueError: Vips\Image::sharpen(): Argument #2 ($x1) must be between 0 and 1000000
ValueError: Vips\Image::sharpen(): Argument #2 ($x1) must be between 0 and 1000000
ValueError: Vips\Image::sharpen(): Argument #2 ($x1) must be between 0 and 1000000
ValueError: Vips\Image::sharpen(): Argument #3 ($m1) must be between 0 and 1000000
ValueError: Vips\Image::sharpen(): Argument #3 ($m1) must be between 0 and 1000000
ValueError: Vips\Image::sharpen(): Argument #3 ($m1) must be between 0 and 1000000
ValueError: Vips\Image::sharpen(): Argument #4 ($m2) must be between 0 and 1000000
ValueError: Vips\Image::sharpen(): Argument #4 ($m2) must be between 0 and 1000000
ValueError: Vips\Image::sharpen(): Argument #4 ($m2) must be between 0 and 1000000
input: 64x48 srgb bands=3
