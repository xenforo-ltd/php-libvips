--TEST--
Image::thumbnail() resizes every frame of an animation and keeps the timing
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
    echo $name, ' ', info($a->thumbnail(20)), "\n";
    echo $name, ' ', info($a->thumbnail(80, 10)), "\n";
    // Derived input: vips_thumbnail_image() on the whole animation.
    echo $name, ' ', info($a->thumbnail(30)->thumbnail(20)), "\n";
    // Saved and reloaded.
    $f = $name === 'anim.gif' ? Format::Gif : Format::Webp;
    echo $name, ' ', info(Image::fromString($a->thumbnail(20)->writeToString($f))), "\n";
    // Only the first frame was loaded.
    echo $name, ' ', info(Image::fromFile(__DIR__ . "/images/$name", ['allFrames' => false])->thumbnail(20)), "\n";
}
// Each frame keeps its own colour.
$t = Image::fromFile(__DIR__ . '/images/anim.gif')->thumbnail(20);
$g = Image::fromString($t->writeToString(Format::Gif));
echo json_encode($g->pixelAt(5, 5)), "\n";
--EXPECT--
anim.gif 20x15 frames=3 delays=[100,200,300] loop=0
anim.gif 13x10 frames=3 delays=[100,200,300] loop=0
anim.gif 20x15 frames=3 delays=[100,200,300] loop=0
anim.gif 20x15 frames=3 delays=[100,200,300] loop=0
anim.gif 20x15 frames=1 delays=[] loop=0
anim.webp 20x15 frames=3 delays=[100,200,300] loop=0
anim.webp 13x10 frames=3 delays=[100,200,300] loop=0
anim.webp 20x15 frames=3 delays=[100,200,300] loop=0
anim.webp 20x15 frames=3 delays=[100,200,300] loop=0
anim.webp 20x15 frames=1 delays=[] loop=0
{"red":255,"green":0,"blue":0,"alpha":255}
