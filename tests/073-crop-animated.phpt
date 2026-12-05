--TEST--
Image::crop() cuts the same rectangle out of every frame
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

foreach (['anim.gif', 'anim.webp'] as $name) {
    $a = Image::fromFile(__DIR__ . "/images/$name");
    $c = $a->crop(5, 5, 20, 10);
    echo $name, ' ', info($c), "\n";
    // The rectangle is within one frame: the bottom-right corner of a frame is allowed.
    echo $name, ' ', info($a->crop(39, 29, 1, 1)), "\n";
    echo $name, ' ', info($c->crop(10, 5, 10, 5)), "\n";
    echo $name, ' ', info(Image::fromString($c->writeToString(Format::Webp))), "\n";
}
--EXPECT--
anim.gif 20x10 frames=3 delays=[100,200,300] loop=0
anim.gif 1x1 frames=3 delays=[100,200,300] loop=0
anim.gif 10x5 frames=3 delays=[100,200,300] loop=0
anim.gif 20x10 frames=3 delays=[100,200,300] loop=0
anim.webp 20x10 frames=3 delays=[100,200,300] loop=0
anim.webp 1x1 frames=3 delays=[100,200,300] loop=0
anim.webp 10x5 frames=3 delays=[100,200,300] loop=0
anim.webp 20x10 frames=3 delays=[100,200,300] loop=0
