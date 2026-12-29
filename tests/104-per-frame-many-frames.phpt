--TEST--
Chains of per-frame operations on a many-frame animation build in linear time, and the time limit stops one between frames
--EXTENSIONS--
libvips
--INI--
libvips.max_eval_time=0
--FILE--
<?php
use Vips\Direction;
use Vips\Format;
use Vips\Image;
use Vips\Vips;

require __DIR__ . '/gif-make.inc';
require __DIR__ . '/gif-frames.inc';

// Timing bounds are checked by growth, not by absolute times (machines and sanitizer builds
// differ): building a chain for three times the frames must take less than 5 times as long (linear
// is about 3, the old quadratic build about 9 or more). VIPS_TEST_TIME_FACTOR scales the absolute
// backstop for slow (ASan, valgrind) builds. The INI section lifts the default time limit, which
// valgrind on amd64 exceeds while building the first chain; the rounds below set their own.
$factor = (float)(getenv('VIPS_TEST_TIME_FACTOR') ?: 1);
// libvips 8.14 to 8.16 themselves take quadratic time to create many images from one (900 extract_area
// calls on a strip: 0.27 s against 0.01 s on 8.12 and 8.18, measured in C), so growth says nothing
// about this extension there; the absolute backstop still applies.
$quadratic_libvips = version_compare(Vips::version(), '8.14.0', '>=') && version_compare(Vips::version(), '8.17.0', '<');
// 300 and 900 frames, or 100 and 300 on the slowest builds (valgrind's factor is 20): under valgrind
// the full counts take over 13 minutes, and the smaller ones run the same code.
$frames = $factor >= 10 ? 100 : 300;

// Frames of 2x2 that alternate between two patterns (red/blue checks, then blue/red), so a frame
// out of place shows. One per-frame operation built on another one's join used to cost O(frames^2)
// or worse, before evaluation and so outside the time limit (sharpen twice: 61 s for 900 frames).
function animation(int $n): Image
{
    $frames = [];
    for ($i = 0; $i < $n; $i++) {
        $frames[] = $i % 2 === 0 ? "\0\1\1\0" : "\1\0\0\1";
    }
    return Image::fromString(vips_test_gif_make(2, 2, [[255, 0, 0], [0, 0, 255]], $frames,
        array_fill(0, $n, 2)), ['allFrames' => true]);
}

function colour(array $p): string
{
    return $p['red'] > $p['blue'] + 50 ? 'red' : ($p['blue'] > $p['red'] + 50 ? 'blue' : 'mixed');
}

$dot = Image::blank(1, 1, 'white');
$chains = [
    'sharpen, sharpen' => fn (Image $i) => $i->sharpen()->sharpen(),
    'composite, sharpen' => fn (Image $i) => $i->composite($dot, 0, 0)->sharpen(),
    'embed, blur' => fn (Image $i) => $i->embed(0, 0, 3, 2, 'white')->blur(0.3),
    'crop, rotate(90), flip(Vertical)' => fn (Image $i) => $i->crop(0, 0, 2, 1)->rotate(90)
        ->flip(Direction::Vertical),
    'composite, composite, rotate(90)' => fn (Image $i) => $i->composite($dot, 0, 0)->composite($dot, 1, 0)
        ->rotate(90),
];
$small = animation($frames);
$large = animation(3 * $frames);
var_dump($small->frames() === $frames, $large->frames() === 3 * $frames);
foreach ($chains as $name => $chain) {
    // Results are freed outside the timed parts: freeing a 900-frame pipeline takes a while too.
    $t = hrtime(true);
    $out = $chain($small);
    $out->writeToString(Format::Png);
    $t300 = (hrtime(true) - $t) / 1e9;
    unset($out);
    $t = hrtime(true);
    $out = $chain($large);
    $out->writeToString(Format::Png);
    $t900 = (hrtime(true) - $t) / 1e9;
    // Too fast to time reliably counts as linear.
    $linear = $t900 < 0.25 * $factor || $t900 / $t300 < 5 || $quadratic_libvips;
    // Frames 0 and 1 of the result, through a GIF (pixelAt() reads only the first frame): the
    // bottom-left pixel, which none of the composites covers.
    $gif = vips_test_gif_frames($out->writeToString(Format::Gif));
    $x = 0;
    $y = $out->height() - 1;
    printf("%s: %s frames of %dx%d, frame 0 %s, frame 1 %s, %s, %s\n", $name,
        $out->frames() === $large->frames() ? 'all' : $out->frames(), $out->width(),
        $out->height(), colour(Image::fromString($gif[0])->pixelAt($x, $y)),
        colour(Image::fromString($gif[1])->pixelAt($x, $y)),
        $linear ? 'linear' : sprintf('grew %.1fx (%.2f s / %.2f s)', $t900 / $t300, $t900, $t300),
        $t900 < 15 * $factor ? 'within the backstop' : sprintf('took %.2f s', $t900));
    unset($out, $gif);
}

// A limit that passes while the frames are being built: TimeoutException, well before the same
// work finishes without a limit, and nothing is left behind. Each round builds a fresh image on a
// per-frame join, so whether its first evaluation (the unnest checkpoint) completed does not matter.
$t = hrtime(true);
$large->sharpen();
$unlimited_sharpen = (hrtime(true) - $t) / 1e9;
$t = hrtime(true);
$large->sharpen()->composite($dot, 0, 0);
$unlimited_both = (hrtime(true) - $t) / 1e9;

$round = function () use ($large, $dot, $unlimited_sharpen, $unlimited_both): array {
    $lines = [];
    $joined = $large->flip(Direction::Vertical);
    ini_set('libvips.max_eval_time', '0.01');
    foreach (['sharpen' => [fn () => $large->sharpen(), $unlimited_sharpen],
        'composite on a join' => [fn () => $joined->composite($dot, 0, 0), $unlimited_both]] as $name => [$op, $unlimited]) {
        $t = hrtime(true);
        try {
            $op();
            $lines[] = "$name: built";
        } catch (\Vips\TimeoutException $e) {
            $elapsed = (hrtime(true) - $t) / 1e9;
            $lines[] = sprintf('%s: %s: %s, %s', $name, get_class($e), $e->getMessage(),
                $elapsed < $unlimited / 2 ? 'early' : sprintf('late (%.3f s of %.3f s)', $elapsed, $unlimited));
        }
    }
    ini_set('libvips.max_eval_time', '0');
    unset($joined);
    return $lines;
};
// libvips' worker threads free their buffers just after the call that used them returns (see test
// 105), so wait for the count to settle before the rounds, and to come back to it after them.
// Bounded: a real leak stays, and fails the comparison.
$round();
gc_collect_cycles();
$base = Vips::memoryStats();
for ($same = 0; $same < 50; $same = $now['allocations'] === $base['allocations'] ? $same + 1 : 0, $base = $now) {
    usleep(10000);
    $now = Vips::memoryStats();
}
for ($i = 0; $i < 3; $i++) {
    echo implode("\n", $round()), "\n";
}
gc_collect_cycles();
$after = Vips::memoryStats();
for ($i = 0; $i < 200 * $factor && $after['allocations'] !== $base['allocations']; $i++) {
    usleep(10000);
    $after = Vips::memoryStats();
}
var_dump($after['allocations'] === $base['allocations'], $after['memory'] <= $base['memory'] + 65536);
// The images are still usable afterwards.
var_dump($large->flip(Direction::Vertical)->composite($dot, 0, 0)->frames() === 3 * $frames);
--EXPECT--
bool(true)
bool(true)
sharpen, sharpen: all frames of 2x2, frame 0 blue, frame 1 red, linear, within the backstop
composite, sharpen: all frames of 2x2, frame 0 blue, frame 1 red, linear, within the backstop
embed, blur: all frames of 3x2, frame 0 blue, frame 1 red, linear, within the backstop
crop, rotate(90), flip(Vertical): all frames of 1x2, frame 0 red, frame 1 blue, linear, within the backstop
composite, composite, rotate(90): all frames of 2x2, frame 0 red, frame 1 blue, linear, within the backstop
sharpen: Vips\TimeoutException: Image processing exceeded libvips.max_eval_time, early
composite on a join: Vips\TimeoutException: Image processing exceeded libvips.max_eval_time, early
sharpen: Vips\TimeoutException: Image processing exceeded libvips.max_eval_time, early
composite on a join: Vips\TimeoutException: Image processing exceeded libvips.max_eval_time, early
sharpen: Vips\TimeoutException: Image processing exceeded libvips.max_eval_time, early
composite on a join: Vips\TimeoutException: Image processing exceeded libvips.max_eval_time, early
bool(true)
bool(true)
bool(true)
