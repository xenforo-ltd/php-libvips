--TEST--
Image::resize() scales to exactly the size given, frame by frame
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

$q = Image::fromFile(__DIR__ . '/images/quad.png');
$r = $q->resize(32, 10);
echo $r->width(), 'x', $r->height(), ' ', json_encode($r->pixelAt(0, 0)), "\n";
// Upscaling is allowed.
$u = $q->resize(128, 96);
echo $u->width(), 'x', $u->height(), "\n";
// Sizes that do not divide evenly still come out exact.
foreach ([[1, 1], [63, 47], [7, 300], [100, 3]] as [$w, $h]) {
    $s = $q->resize($w, $h);
    echo $s->width(), 'x', $s->height(), "\n";
}
// The input is unchanged.
echo $q->width(), 'x', $q->height(), "\n";

foreach (['anim.gif', 'anim.webp'] as $name) {
    $a = Image::fromFile(__DIR__ . "/images/$name");
    echo $name, ' ', info($a->resize(20, 20)), "\n";
    echo $name, ' ', info($a->resize(13, 7)), "\n";
    echo $name, ' ', info($a->resize(80, 45)), "\n";
    echo $name, ' ', info(Image::fromString($a->resize(13, 7)->writeToString(Format::Gif))), "\n";
}
--EXPECT--
32x10 {"red":255,"green":0,"blue":0,"alpha":255}
128x96
1x1
63x47
7x300
100x3
64x48
anim.gif 20x20 frames=3 delays=[100,200,300] loop=0
anim.gif 13x7 frames=3 delays=[100,200,300] loop=0
anim.gif 80x45 frames=3 delays=[100,200,300] loop=0
anim.gif 13x7 frames=3 delays=[100,200,300] loop=0
anim.webp 20x20 frames=3 delays=[100,200,300] loop=0
anim.webp 13x7 frames=3 delays=[100,200,300] loop=0
anim.webp 80x45 frames=3 delays=[100,200,300] loop=0
anim.webp 13x7 frames=3 delays=[100,200,300] loop=0
