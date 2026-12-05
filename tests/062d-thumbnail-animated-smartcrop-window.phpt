--TEST--
Image::thumbnail() cuts every frame of an animation at the window chosen for the first frame
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Crop;
use Vips\Image;

require __DIR__ . '/gif-frames.inc';
require __DIR__ . '/gif-make.inc';

/*
 * Three 60x20 frames on grey, each with a red square somewhere else: right, left, middle. Searched one
 * at a time, each frame would be cut where its own square is, and the picture would jump. The bottom
 * row is a marker, the same in every frame, that tells the column it came from: column x is grey
 * 98 + x.
 */
$w = 60;
$h = 20;
$palette = [[128, 128, 128], [255, 0, 0]];
$frames = [];
// The first frame's square is on the right, so a window that defaulted to the left would show.
foreach ([46, 2, 24] as $left) {
    $pixels = '';
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            if ($y === $h - 1) {
                $index = 2 + $x;
                $palette[$index] = [98 + $x, 98 + $x, 98 + $x];
            } elseif ($y >= 4 && $y < 16 && $x >= $left && $x < $left + 12) {
                $index = 1;
            } else {
                $index = 0;
            }
            $pixels .= chr($index);
        }
    }
    $frames[] = $pixels;
}
$a = Image::fromString(vips_test_gif_make($w, $h, $palette, $frames, [10, 20, 30]));
printf("input %dx%d frames=%d delays=%s\n", $a->width(), $a->height(), $a->frames(), json_encode($a->frameDelays()));

foreach ([Crop::Centre, Crop::Attention, Crop::Entropy] as $crop) {
    $t = $a->thumbnail(20, 20, crop: $crop);
    $lefts = [];
    $square = [];
    $marker = [];
    foreach (vips_test_frames($t) as $f) {
        $frame = Image::fromString($f);
        // The column each frame was cut from, read at both ends of the marker row. The GIF saver
        // leaves out (makes transparent) what did not change since the frame before: that pixel is
        // the one the frame before had.
        foreach ([0, 19] as $x) {
            $p = $frame->pixelAt($x, 19);
            if ($p['alpha'] !== 0) {
                $marker[$x] = $p['red'] - 98;
            }
        }
        $lefts[] = $marker[19] === $marker[0] + 19 ? $marker[0] : "?$marker[0]..$marker[19]";
        $square[] = vips_test_colour_name($frame->pixelAt(12, 10));
    }
    printf("%s %dx%d frames=%d same window=%s first frame red=%s\n", $crop->name, $t->width(), $t->height(),
        $t->frames(), count(array_unique($lefts)) === 1 ? "yes ($lefts[0])" : 'no ' . implode(',', $lefts),
        $crop === Crop::Centre ? '-' : ($square[0] === 'red' ? 'yes' : 'no'));
}
--EXPECT--
input 60x20 frames=3 delays=[100,200,300]
Centre 20x20 frames=3 same window=yes (20) first frame red=-
Attention 20x20 frames=3 same window=yes (40) first frame red=yes
Entropy 20x20 frames=3 same window=yes (40) first frame red=yes
