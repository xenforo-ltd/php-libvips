--TEST--
Image::embed() pads or cuts every frame of an animation and keeps its timing
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

require __DIR__ . '/gif-frames.inc';

function info(Image $i): string {
    return sprintf('%dx%d frames=%d delays=%s loop=%d', $i->width(), $i->height(), $i->frames(),
        json_encode($i->frameDelays()), $i->loopCount());
}

// 40x30: solid red, green and blue frames.
foreach (['anim.gif', 'anim.webp'] as $name) {
    $a = Image::fromFile(__DIR__ . "/images/$name");
    $e = $a->embed(5, 10, 60, 50, 'white');
    echo $name, ' ', info($e), "\n";
    echo $name, ' ', info(Image::fromString($e->writeToString(Format::Webp))), "\n";
    // Unchanged pixels are transparent in a saved frame, so only the first shows the background.
    foreach (vips_test_frames($e) as $k => $f) {
        $f = Image::fromString($f);
        echo "  frame $k: ", implode(',', array_map(fn ($p) => vips_test_colour_name($f->pixelAt(...$p)),
            [[5, 10], [44, 39], [25, 25]]));
        echo $k === 0 ? ' around: ' . implode(',', array_map(fn ($p) => vips_test_colour_name($f->pixelAt(...$p)),
            [[4, 10], [5, 9], [45, 39], [44, 40], [59, 49]])) : '', "\n";
    }
    echo $name, ' cut: ', info($a->embed(-30, -20, 20, 20)), "\n";
    $o = $a->embed(40, 0, 20, 20, '#0000ff');
    echo $name, ' outside: ', info($o), ' ', vips_test_colour_name($o->pixelAt(10, 10)), "\n";
    echo $name, ' twice: ', info($e->embed(1, 1, 62, 52)), "\n";
}
--EXPECT--
anim.gif 60x50 frames=3 delays=[100,200,300] loop=0
anim.gif 60x50 frames=3 delays=[100,200,300] loop=0
  frame 0: red,red,red around: white,white,white,white,white
  frame 1: green,green,green
  frame 2: blue,blue,blue
anim.gif cut: 20x20 frames=3 delays=[100,200,300] loop=0
anim.gif outside: 20x20 frames=3 delays=[100,200,300] loop=0 blue
anim.gif twice: 62x52 frames=3 delays=[100,200,300] loop=0
anim.webp 60x50 frames=3 delays=[100,200,300] loop=0
anim.webp 60x50 frames=3 delays=[100,200,300] loop=0
  frame 0: red,red,red around: white,white,white,white,white
  frame 1: green,green,green
  frame 2: blue,blue,blue
anim.webp cut: 20x20 frames=3 delays=[100,200,300] loop=0
anim.webp outside: 20x20 frames=3 delays=[100,200,300] loop=0 blue
anim.webp twice: 62x52 frames=3 delays=[100,200,300] loop=0
