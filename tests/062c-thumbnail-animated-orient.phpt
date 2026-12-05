--TEST--
Image::thumbnail() turns every frame of a tagged animation upright on its own
--EXTENSIONS--
libvips
--SKIPIF--
<?php
// libvips 8.12's WebP loader does not read the EXIF orientation (orientation() is 1 there), and no
// other allowed animated format carries one.
if (version_compare(Vips\Vips::version(), '8.13.0', '<')) die('skip libvips 8.12 does not read WebP orientation');
--FILE--
<?php
use Vips\Crop;
use Vips\Image;

require __DIR__ . '/gif-frames.inc';

function info(Image $i): string {
    return sprintf('%dx%d frames=%d delays=%s o=%d', $i->width(), $i->height(), $i->frames(),
        json_encode($i->frameDelays()), $i->orientation());
}
function colours(Image $i): string {
    return implode(',', array_map(
        fn (string $f) => vips_test_colour_name(Image::fromString($f)->pixelAt(2, 2)),
        vips_test_frames($i)
    ));
}

$a = Image::fromFile(__DIR__ . '/images/anim-orient-6.webp');
echo info($a), "\n";
// Not turned unless asked.
echo info($a->thumbnail(20)), "\n";
// Turned: the box applies to the upright 30x40 frames.
$t = $a->thumbnail(30, 40, autoOrient: true);
echo info($t), ' ', colours($t), "\n";
$t = $a->thumbnail(15, autoOrient: true);
echo info($t), ' ', colours($t), "\n";
// Turned, then cut.
$t = $a->thumbnail(12, 12, crop: Crop::Centre, autoOrient: true);
echo info($t), ' ', colours($t), "\n";
// Derived input.
$t = $a->crop(0, 0, 40, 20)->thumbnail(20, autoOrient: true);
echo info($t), ' ', colours($t), "\n";
--EXPECT--
40x30 frames=3 delays=[100,200,300] o=6
20x15 frames=3 delays=[100,200,300] o=6
30x40 frames=3 delays=[100,200,300] o=1 red,green,blue
15x20 frames=3 delays=[100,200,300] o=1 red,green,blue
12x12 frames=3 delays=[100,200,300] o=1 red,green,blue
20x40 frames=3 delays=[100,200,300] o=1 red,green,blue
