--TEST--
autoOrient() turns every frame of a tagged animation upright on its own; rotate() keeps the tag
--EXTENSIONS--
libvips
--SKIPIF--
<?php
// libvips 8.12's WebP loader does not read the EXIF orientation (orientation() is 1 there), and no
// other allowed animated format carries one.
if (version_compare(Vips\Vips::version(), '8.13.0', '<')) die('skip libvips 8.12 does not read WebP orientation');
--FILE--
<?php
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

$o = Image::fromFile(__DIR__ . '/images/anim-orient-6.webp');
$u = $o->autoOrient();
echo 'autoOrient ', info($o), ' -> ', info($u), ' ', colours($u, 0, 0), "\n";
echo 'webp rotate(270) ', info($o->rotate(270)), "\n";
--EXPECT--
autoOrient 40x30 frames=3 delays=[100,200,300] loop=0 o=6 -> 30x40 frames=3 delays=[100,200,300] loop=0 o=1 red,green,blue
webp rotate(270) 30x40 frames=3 delays=[100,200,300] loop=0 o=6
