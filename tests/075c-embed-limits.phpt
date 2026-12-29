--TEST--
Image::embed() checks the canvas against the limits before building anything
--EXTENSIONS--
libvips
--INI--
libvips.max_height=60
libvips.max_total_pixels=9000
--FILE--
<?php
use Vips\Image;
use Vips\LimitExceededException;

$q = Image::fromFile(__DIR__ . '/images/quad.png');
$a = Image::fromFile(__DIR__ . '/images/anim.gif');
$tries = [
    'fits' => fn () => $q->embed(0, 0, 64, 60),
    'too tall' => fn () => $q->embed(0, 0, 64, 61),
    'huge' => fn () => $q->embed(0, 0, PHP_INT_MAX, 10),
    'animation fits' => fn () => $a->embed(0, 0, 60, 50),
    'animation too large in total' => fn () => $a->embed(0, 0, 61, 50),
];
foreach ($tries as $name => $fn) {
    try {
        $r = $fn();
        printf("%s: %dx%d\n", $name, $r->width(), $r->height());
    } catch (LimitExceededException $e) {
        echo "$name: ", get_class($e), "\n";
    }
}
--EXPECT--
fits: 64x60
too tall: Vips\LimitExceededException
huge: Vips\LimitExceededException
animation fits: 60x50
animation too large in total: Vips\LimitExceededException
