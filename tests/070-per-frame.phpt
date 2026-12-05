--TEST--
Per-frame transforms keep every frame and the animation timing
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

function info(Image $i): string {
    return sprintf('%dx%d frames=%d delays=%s loop=%d', $i->width(), $i->height(), $i->frames(),
        json_encode($i->frameDelays()), $i->loopCount());
}

$c = Image::fromFile(__DIR__ . '/images/anim.gif')->crop(0, 0, 10, 10);
echo info($c), "\n";
echo info(Image::fromString($c->writeToString(Format::Gif))), "\n";
--EXPECT--
10x10 frames=3 delays=[100,200,300] loop=0
10x10 frames=3 delays=[100,200,300] loop=0
