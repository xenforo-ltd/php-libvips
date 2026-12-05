--TEST--
Image::autoOrient() turns a tagged image upright and drops the tag
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Direction;
use Vips\Image;

require __DIR__ . '/gif-frames.inc';

function corners(Image $i): array {
    $w = $i->width();
    $h = $i->height();
    return array_map(fn (array $p) => $i->pixelAt($p[0], $p[1]),
        [[0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1]]);
}
// The largest difference of any channel of any corner.
function diff(array $a, array $b): int {
    $max = 0;
    foreach ($a as $i => $p) {
        foreach ($p as $k => $v) {
            $max = max($max, abs($v - $b[$i][$k]));
        }
    }
    return $max;
}

// The fixtures hold the quad pixels as stored, tagged 2-8: upright, each is the quad turned or
// mirrored as the EXIF specification says. Built here from rotate() and flip() on the untagged quad.
$quad = Image::fromFile(__DIR__ . '/images/quad.jpg');
$expect = [
    2 => $quad->flip(Direction::Horizontal),
    3 => $quad->rotate(180),
    4 => $quad->flip(Direction::Vertical),
    5 => $quad->rotate(90)->flip(Direction::Horizontal), // transpose
    6 => $quad->rotate(90),
    7 => $quad->rotate(90)->flip(Direction::Vertical), // transverse
    8 => $quad->rotate(270),
];
for ($n = 2; $n <= 8; $n++) {
    $o = Image::fromFile(__DIR__ . "/images/orient-$n.jpg");
    $u = $o->autoOrient();
    printf("orient-%d: %dx%d o=%d -> %dx%d o=%d %s %s\n", $n, $o->width(), $o->height(), $o->orientation(),
        $u->width(), $u->height(), $u->orientation(),
        implode(',', array_map('vips_test_colour_name', corners($u))),
        diff(corners($u), corners($expect[$n])) <= 16 ? 'ok' : 'WRONG');
    // Once upright, nothing changes.
    $again = $u->autoOrient();
    echo '  again: ', diff(corners($again), corners($u)) === 0 ? 'same' : 'WRONG', ' o=', $again->orientation(), "\n";
}
$u = $quad->autoOrient();
printf("quad.jpg: %dx%d o=%d %s\n", $u->width(), $u->height(), $u->orientation(),
    diff(corners($u), corners($quad)) === 0 ? 'same' : 'WRONG');
$u = Image::blank(3, 2)->autoOrient();
printf("blank: %dx%d o=%d\n", $u->width(), $u->height(), $u->orientation());
--EXPECT--
orient-2: 64x48 o=2 -> 64x48 o=1 green,red,white,blue ok
  again: same o=1
orient-3: 64x48 o=3 -> 64x48 o=1 white,blue,green,red ok
  again: same o=1
orient-4: 64x48 o=4 -> 64x48 o=1 blue,white,red,green ok
  again: same o=1
orient-5: 64x48 o=5 -> 48x64 o=1 red,blue,green,white ok
  again: same o=1
orient-6: 64x48 o=6 -> 48x64 o=1 blue,red,white,green ok
  again: same o=1
orient-7: 64x48 o=7 -> 48x64 o=1 white,green,blue,red ok
  again: same o=1
orient-8: 64x48 o=8 -> 48x64 o=1 green,white,red,blue ok
  again: same o=1
quad.jpg: 64x48 o=1 same
blank: 3x2 o=1
