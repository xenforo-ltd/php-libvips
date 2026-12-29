--TEST--
Image::blur() blurs every frame on its own, keeps the image's format, and does not bleed hidden colours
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

$q = Image::fromFile(__DIR__ . '/images/quad.png');
$b = $q->blur(3);
echo 'quad.png: ', info($b), ' ', $b->format()->value, "\n";

// A step from black to white becomes a ramp: half way at the edge, unchanged far from it, and wider
// for a larger sigma. The borders do not darken.
$step = Image::blank(64, 16, 'black')->composite(Image::blank(32, 16, 'white'), 32, 0);
$at = fn (float $sigma, int $x) => $step->blur($sigma)->pixelAt($x, 8)['red'];
printf("edge: %s, far: %d %d\n", abs(($at(2, 31) + $at(2, 32)) / 2 - 127.5) <= 2 ? 'half' : 'off', $at(2, 0), $at(2, 63));
printf("wider: %s\n", var_export($at(6, 26) > $at(2, 26), true));
printf("corner: %d\n", $step->blur(6)->pixelAt(63, 0)['red']);

// Red beside fully transparent green: the green must not show in the soft edge.
$half = Image::blank(40, 20, '#00ff0000')->embed(0, 0, 40, 40, '#ff0000')->blur(3)->pixelAt(20, 19);
printf("hidden green: red=%d green=%d blue=%d, alpha %s\n", $half['red'], $half['green'], $half['blue'],
    $half['alpha'] > 60 && $half['alpha'] < 195 ? 'partial' : $half['alpha']);

// Each frame is one solid colour: any bleed between frames shows at their top and bottom rows.
$a = Image::fromFile(__DIR__ . '/images/anim.gif');
$b = $a->blur(5);
printf("anim.gif: %s frames=%d delays=%s loop=%d\n", info($b), $b->frames(), json_encode($b->frameDelays()),
    $b->loopCount());
foreach (vips_test_frames($b) as $f) {
    $f = Image::fromString($f);
    echo '  ', implode(',', array_map(fn ($y) => vips_test_colour_name($f->pixelAt(20, $y)), [0, 15, 29])), "\n";
}

foreach (['grey.png', 'grey-alpha.png', 'alpha.png', 'rgb16.png', 'cmyk.jpg'] as $name) {
    $i = Image::fromFile(__DIR__ . "/images/$name");
    $b = $i->blur(1.5);
    $r = Image::fromString($b->writeToString(Format::Png));
    echo "$name: ", info($b), ' saved ', info($r), "\n";
}
// Solid colours, 16-bit and translucent ones too, come through unchanged.
foreach (['#336699', '#33669980'] as $colour) {
    foreach (['srgb', 'rgb16', 'scrgb'] as $space) {
        $s = Image::blank(20, 20, $colour)->toColourspace($space);
        $x = $s->pixelAt(10, 10);
        $y = $s->blur(2)->pixelAt(10, 10);
        printf("%s %s: %s\n", $colour, $space, max(array_map(fn ($m, $n) => abs($m - $n), $x, $y)) <= 1
            ? 'unchanged' : json_encode([$x, $y]));
    }
}

// Nothing to blur, and the ends of the range.
echo '0: ', $q->blur(0)->writeToString(Format::Png) === $q->writeToString(Format::Png) ? 'unchanged' : 'changed', "\n";
foreach ([0.000001, 0.1, 100] as $sigma) {
    echo "$sigma: ", info($q->blur($sigma)), ' ', strlen($q->blur($sigma)->writeToString(Format::Png)) > 0 ? 'ok' : 'empty', "\n";
}
foreach ([-1, -0.000001, 100.000001, NAN, INF, -INF] as $sigma) {
    try {
        $q->blur($sigma);
        echo 'accepted ', $sigma, "\n";
    } catch (ValueError $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}
echo 'input: ', info($q), "\n";
--EXPECT--
quad.png: 64x48 srgb bands=3 png
edge: half, far: 0 255
wider: true
corner: 255
hidden green: red=255 green=0 blue=0, alpha partial
anim.gif: 40x30 srgb bands=3 frames=3 delays=[100,200,300] loop=0
  red,red,red
  green,green,green
  blue,blue,blue
grey.png: 32x32 b-w bands=1 saved 32x32 b-w bands=1
grey-alpha.png: 32x32 b-w bands=2 saved 32x32 b-w bands=2
alpha.png: 32x32 srgb bands=4 saved 32x32 srgb bands=4
rgb16.png: 32x32 rgb16 bands=3 saved 32x32 srgb bands=3
cmyk.jpg: 64x48 cmyk bands=4 saved 64x48 srgb bands=3
#336699 srgb: unchanged
#336699 rgb16: unchanged
#336699 scrgb: unchanged
#33669980 srgb: unchanged
#33669980 rgb16: unchanged
#33669980 scrgb: unchanged
0: unchanged
1.0E-6: 64x48 srgb bands=3 ok
0.1: 64x48 srgb bands=3 ok
100: 64x48 srgb bands=3 ok
ValueError: Vips\Image::blur(): Argument #1 ($sigma) must be between 0 and 100
ValueError: Vips\Image::blur(): Argument #1 ($sigma) must be between 0 and 100
ValueError: Vips\Image::blur(): Argument #1 ($sigma) must be between 0 and 100
ValueError: Vips\Image::blur(): Argument #1 ($sigma) must be between 0 and 100
ValueError: Vips\Image::blur(): Argument #1 ($sigma) must be between 0 and 100
ValueError: Vips\Image::blur(): Argument #1 ($sigma) must be between 0 and 100
input: 64x48 srgb bands=3
