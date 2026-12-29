--TEST--
Long chains of operations are evaluated in steps, so evaluating or freeing them never overflows the stack
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Direction;
use Vips\Format;
use Vips\Image;

require __DIR__ . '/gif-frames.inc';

// A watermark composited 2000 times, at offsets that cover some pixels and miss others.
$base = Image::blank(256, 256, 'black');
$wm = Image::blank(32, 32, '#ff0000');
$covered = array_fill(0, 256, array_fill(0, 256, false));
$img = $base;
for ($i = 0; $i < 2000; $i++) {
    $x = ($i * 37) % 180 - 20;
    $y = ($i * 53) % 180 - 20;
    $img = $img->composite($wm, $x, $y);
    for ($yy = max(0, $y); $yy < min(256, $y + 32); $yy++) {
        for ($xx = max(0, $x); $xx < min(256, $x + 32); $xx++) {
            $covered[$yy][$xx] = true;
        }
    }
}
$r = Image::fromString($img->writeToString(Format::Png));
$bad = 0;
$counts = [0, 0];
for ($yy = 0; $yy < 256; $yy += 5) {
    for ($xx = 0; $xx < 256; $xx += 5) {
        $p = $r->pixelAt($xx, $yy);
        $want = $covered[$yy][$xx] ? [255, 0, 0] : [0, 0, 0];
        $counts[(int)$covered[$yy][$xx]]++;
        if ([$p['red'], $p['green'], $p['blue']] !== $want) {
            $bad++;
        }
    }
}
printf("2000 composites: %dx%d bands=%d, %d of %d sampled pixels wrong (%s covered and uncovered)\n",
    $r->width(), $r->height(), $r->bands(), $bad, array_sum($counts), $counts[0] && $counts[1] ? 'both' : 'NOT');
unset($img, $r);
gc_collect_cycles();
echo "freed\n";

// The overlay can be the deep one, too.
$img = $wm;
for ($i = 0; $i < 500; $i++) {
    $img = Image::blank(32, 32, 'black')->composite($img, 0, 0);
}
echo 'deep overlay: ', implode(',', $img->pixelAt(5, 5)), "\n";
unset($img);

// 10000 flips: an even number, so the image is back as it was.
$q = Image::fromFile(__DIR__ . '/images/quad.png');
$img = $q;
for ($i = 0; $i < 10000; $i++) {
    $img = $img->flip(Direction::Horizontal);
}
echo '10000 flips: ', vips_test_colour_name($img->pixelAt(0, 0)), ' ', vips_test_colour_name($img->pixelAt(63, 0)), "\n";
// Freed without being evaluated again.
for ($i = 0; $i < 10001; $i++) {
    $img = $img->flip(Direction::Vertical);
}
echo '10001 vertical flips: ', vips_test_colour_name($img->pixelAt(0, 0)), "\n";
unset($img);
gc_collect_cycles();
echo "freed\n";

// A mixed chain on an animation: frames, delays and pixels survive every checkpoint.
$a = Image::fromFile(__DIR__ . '/images/anim.gif');
$img = $a;
for ($i = 0; $i < 400; $i++) {
    $img = match ($i % 8) {
        0 => $img->rotate(90),
        1 => $img->crop(0, 0, $img->width(), $img->height()),
        2 => $img->rotate(270),
        3 => $img->resize(40, 30),
        4 => $img->flip(Direction::Both),
        5 => $img->composite(Image::blank(4, 4, 'white'), 0, 0),
        6 => $img->stripMetadata(),
        7 => $img->flip(Direction::Both),
    };
}
printf("mixed: %dx%d frames=%d delays=%s loop=%d\n", $img->width(), $img->height(), $img->frames(),
    json_encode($img->frameDelays()), $img->loopCount());
$frames = vips_test_frames($img);
echo 'mixed pixels: ', implode(',', array_map(fn (string $f) => vips_test_colour_name(Image::fromString($f)->pixelAt(20, 15)), $frames)),
    ' corners ', vips_test_colour_name($img->pixelAt(0, 0)), ' ', vips_test_colour_name($img->pixelAt(39, 29)), "\n";

// Every derived Image is still usable after a checkpoint, and so is everything before it.
$s = Image::fromFile(__DIR__ . '/images/quad.png');
$chain = [$s];
for ($i = 0; $i < 30; $i++) {
    $chain[] = end($chain)->sharpen(1.0);
}
echo 'sharpen chain: ', implode(' ', array_map(fn (Image $i) => vips_test_colour_name($i->pixelAt(5, 5)), [$chain[0], $chain[3], $chain[4], $chain[30]])), "\n";

// Solid colours survive any number of blurs, with and without alpha, and shifting back and forth.
foreach (['#ff0000', '#ff0000c0'] as $colour) {
    $img = Image::blank(64, 64, $colour);
    for ($i = 0; $i < 400; $i++) {
        $img = $img->blur(1);
    }
    echo "400 blurs of $colour: ", implode(',', $img->pixelAt(5, 5)), "\n";
}
$img = $q;
for ($i = 0; $i < 3000; $i++) {
    $img = $i % 2 ? $img->embed(-1, 0, 64, 48, 'black') : $img->embed(1, 0, 65, 48, 'black');
}
echo '3000 embeds: ', vips_test_colour_name($img->pixelAt(0, 0)), ' ', vips_test_colour_name($img->pixelAt(63, 0)), "\n";
--EXPECT--
2000 composites: 256x256 bands=3, 0 of 2704 sampled pixels wrong (both covered and uncovered)
freed
deep overlay: 255,0,0,255
10000 flips: red green
10001 vertical flips: blue
freed
mixed: 40x30 frames=3 delays=[100,200,300] loop=0
mixed pixels: red,green,blue corners red white
sharpen chain: red red red red
400 blurs of #ff0000: 255,0,0,255
400 blurs of #ff0000c0: 255,0,0,192
3000 embeds: red green
