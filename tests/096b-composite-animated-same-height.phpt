--TEST--
Image::composite() of an animation onto a still of the same height as its frames gives a still that can be resized
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

$a = Image::fromFile(__DIR__ . '/images/anim.gif');
printf("overlay: %dx%d frames=%d\n", $a->width(), $a->height(), $a->frames());

// The overlay's frame height must not stay on the result: a taller copy of it would then count as
// several frames, or as a strip that does not divide into frames.
$b = Image::blank(40, 30, 'black')->composite($a, 0, 0);
foreach ([1, 1.5, 3, 0.5] as $scale) {
    $r = $b->resize((int) (40 * $scale), (int) (30 * $scale));
    printf("x%s: %dx%d frames=%d\n", $scale, $r->width(), $r->height(), $r->frames());
}
$s = Image::fromString($b->resize(120, 90)->writeToString(Format::Png));
printf("saved: %dx%d frames=%d\n", $s->width(), $s->height(), $s->frames());
--EXPECT--
overlay: 40x30 frames=3
x1: 40x30 frames=1
x1.5: 60x45 frames=1
x3: 120x90 frames=1
x0.5: 20x15 frames=1
saved: 120x90 frames=1
