--TEST--
Image::rotate() and autoOrient() check the turned size against the limits first
--EXTENSIONS--
libvips
--INI--
libvips.max_height=60
--FILE--
<?php
use Vips\Direction;
use Vips\Image;
use Vips\LimitExceededException;

// 64x48, tagged to turn upright to 48x64.
$o = Image::fromFile(__DIR__ . '/images/orient-6.jpg');
$tries = [
    'rotate(90)' => fn () => $o->rotate(90),
    'rotate(-90)' => fn () => $o->rotate(-90),
    'rotate(180)' => fn () => $o->rotate(180),
    'rotate(10)' => fn () => $o->rotate(10),
    'rotate(20)' => fn () => $o->rotate(20),
    'flip' => fn () => $o->flip(Direction::Both),
    'autoOrient' => fn () => $o->autoOrient(),
];
foreach ($tries as $name => $fn) {
    try {
        $r = $fn();
        printf("%s: %dx%d\n", $name, $r->width(), $r->height());
    } catch (LimitExceededException $e) {
        echo "$name: ", get_class($e), ': ', $e->getMessage(), "\n";
    }
}
--EXPECTF--
rotate(90): Vips\LimitExceededException: %s
rotate(-90): Vips\LimitExceededException: %s
rotate(180): 64x48
rotate(10): 71x58
rotate(20): Vips\LimitExceededException: %s
flip: 64x48
autoOrient: Vips\LimitExceededException: %s
