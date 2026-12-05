--TEST--
Image::resize() keeps pixels from bleeding between animation frames
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

require __DIR__ . '/gif-make.inc';
require __DIR__ . '/gif-frames.inc';

$black = str_repeat("\0", 40 * 40);
$white = str_repeat("\1", 40 * 40);
$gif = vips_test_gif_make(40, 40, [[0, 0, 0], [255, 255, 255]], [$black, $white, $black], [10, 20, 30]);
$resized = Image::fromString($gif)->resize(20, 13)->writeToString(Format::Gif);
$frames = vips_test_gif_frames($resized);
echo count($frames), " frames\n";
foreach ($frames as $i => $gifFrame) {
    $frame = Image::fromString($gifFrame);
    printf("frame %d: %dx%d\n", $i, $frame->width(), $frame->height());
    $expected = $i === 1 ? 255 : 0;
    for ($y = 0; $y < $frame->height(); $y++) {
        for ($x = 0; $x < $frame->width(); $x++) {
            $pixel = $frame->pixelAt($x, $y);
            foreach (['red', 'green', 'blue'] as $channel) {
                if (abs($pixel[$channel] - $expected) > 2) {
                    printf("pixel (%d, %d): %s is %d, expected %d ±2\n", $x, $y, $channel, $pixel[$channel], $expected);
                    continue 4;
                }
            }
        }
    }
}
--EXPECT--
3 frames
frame 0: 20x13
frame 1: 20x13
frame 2: 20x13
