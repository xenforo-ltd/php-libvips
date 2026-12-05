--TEST--
Image::composite() draws onto every frame of an animation, and draws only the first frame of an animated overlay
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;

require __DIR__ . '/gif-frames.inc';

// The colour at (x, y) of every frame. The GIF saver leaves pixels that did not change since the last
// frame transparent: "same".
function colours(Image $i, int $x, int $y): string {
    return implode(',', array_map(function (string $f) use ($x, $y) {
        $p = Image::fromString($f)->pixelAt($x, $y);
        return $p['alpha'] === 0 ? 'same' : vips_test_colour_name($p);
    }, vips_test_frames($i)));
}

$a = Image::fromFile(__DIR__ . '/images/anim.gif');
$c = $a->composite(Image::blank(5, 5, 'white'), 0, 0);
printf("%dx%d frames=%d delays=%s loop=%d\n", $c->width(), $c->height(), $c->frames(),
    json_encode($c->frameDelays()), $c->loopCount());
echo 'corner: ', colours($c, 0, 0), ' centre: ', colours($c, 20, 15), "\n";
// 255 * (1 - 128 / 255) = 127.
$c = $a->composite(Image::blank(10, 10, '#00000080'), 15, 10);
printf("half black: frames=%d centres=%s\n", $c->frames(), json_encode(array_map(
    fn (string $f) => array_values(array_slice(Image::fromString($f)->pixelAt(20, 15), 0, 3)),
    vips_test_frames($c)
)));
// Beyond the bottom of the first frame: still clipped to one frame.
$c = $a->composite(Image::blank(40, 30, 'white'), 0, 25);
echo 'low overlay: ', colours($c, 20, 2), ' / ', vips_test_colour_name($c->pixelAt(20, 27)), "\n";

// An animated overlay draws its first frame only, not the whole strip of frames.
$b = Image::blank(50, 100, 'black')->composite($a, 0, 0);
printf("animated overlay: %dx%d frames=%d %s %s\n", $b->width(), $b->height(), $b->frames(),
    vips_test_colour_name($b->pixelAt(0, 0)), implode(',', $b->pixelAt(0, 35)));
// An animation onto itself: each frame gets the first frame, offset.
$s = $a->composite($a, 20, 15);
echo 'self: frames=', $s->frames(), ' ', colours($s, 30, 25), ' outside: ', colours($s, 5, 5), "\n";
--EXPECT--
40x30 frames=3 delays=[100,200,300] loop=0
corner: white,same,same centre: red,green,blue
half black: frames=3 centres=[[127,0,0],[0,127,0],[0,0,127]]
low overlay: red,green,blue / white
animated overlay: 50x100 frames=1 red 0,0,0,255
self: frames=3 red,same,same outside: red,green,blue
