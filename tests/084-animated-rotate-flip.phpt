--TEST--
rotate() and flip() act on every frame of an animation on its own
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Direction;
use Vips\Format;
use Vips\Image;

require __DIR__ . '/gif-frames.inc';

function info(Image $i): string {
    return sprintf('%dx%d frames=%d delays=%s loop=%d o=%d', $i->width(), $i->height(), $i->frames(),
        json_encode($i->frameDelays()), $i->loopCount(), $i->orientation());
}
// The colour at (x, y) of every frame, in order.
function colours(Image $i, int $x, int $y): string {
    return implode(',', array_map(
        fn (string $f) => vips_test_colour_name(Image::fromString($f)->pixelAt($x, $y)),
        vips_test_frames($i)
    ));
}

$a = Image::fromFile(__DIR__ . '/images/anim.gif');
$r = $a->rotate(90);
echo 'rotate(90) ', info($r), ' ', colours($r, 0, 0), "\n";
$r = $a->rotate(-90);
echo 'rotate(-90) ', info($r), ' ', colours($r, 0, 0), "\n";
$r = $a->rotate(180);
echo 'rotate(180) ', info($r), ' ', colours($r, 0, 0), "\n";
$r = $a->rotate(45, 'white');
// The GIF saver makes pixels that did not change since the last frame transparent: look at the
// corner of the first frame only.
$first = Image::fromString($r->writeToString(Format::Gif), ['allFrames' => false]);
echo 'rotate(45) ', info($r), ' ', colours($r, intdiv($r->width(), 2), intdiv($r->height(), 2)), ' corner=',
    vips_test_colour_name($first->pixelAt(0, 0)), "\n";
foreach (Direction::cases() as $d) {
    $f = $a->flip($d);
    echo "flip($d->name) ", info($f), ' ', colours($f, 0, 0), "\n";
    // Frame order survives a round trip: the first frame of the saved GIF is the first frame.
    $first = Image::fromString($f->writeToString(Format::Gif), ['allFrames' => false]);
    echo '  first=', vips_test_colour_name($first->pixelAt(0, 0)), "\n";
}
--EXPECT--
rotate(90) 30x40 frames=3 delays=[100,200,300] loop=0 o=1 red,green,blue
rotate(-90) 30x40 frames=3 delays=[100,200,300] loop=0 o=1 red,green,blue
rotate(180) 40x30 frames=3 delays=[100,200,300] loop=0 o=1 red,green,blue
rotate(45) 49x49 frames=3 delays=[100,200,300] loop=0 o=1 red,green,blue corner=white
flip(Horizontal) 40x30 frames=3 delays=[100,200,300] loop=0 o=1 red,green,blue
  first=red
flip(Vertical) 40x30 frames=3 delays=[100,200,300] loop=0 o=1 red,green,blue
  first=red
flip(Both) 40x30 frames=3 delays=[100,200,300] loop=0 o=1 red,green,blue
  first=red
