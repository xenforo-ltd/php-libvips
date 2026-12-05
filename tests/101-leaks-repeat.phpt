--TEST--
Repeating load, thumbnail, crop, rotate, composite and write leaves libvips' memory, PHP's and the open descriptors where they were
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

require __DIR__ . '/leaks.inc';

$dir = __DIR__ . '/images/';
// Strings are loaded with fromString(), paths with fromFile().
$inputs = [];
foreach (['quad.jpg', 'quad.png', 'quad.webp', 'anim.gif', 'cmyk-icc.jpg'] as $f) {
    $inputs[] = file_get_contents($dir . $f);
    $inputs[] = ['path' => $dir . $f];
}
$formats = [Format::Png, Format::Jpeg, Format::Webp, Format::Gif, Format::Png];

function round_trip(array $inputs, array $formats, string $dir): int
{
    $overlay = Image::fromFile($dir . 'alpha.png');
    $bytes = 0;
    foreach ($inputs as $i => $data) {
        $img = is_array($data) ? Image::fromFile($data['path'], ['allFrames' => true])
            : Image::fromString($data, ['allFrames' => true]);
        $out = $img->thumbnail(40)->crop(2, 2, 30, 20)->rotate(90)->composite($overlay, 1, 1)
            ->writeToString($formats[intdiv($i, 2)]);
        $bytes += strlen($out);
        unset($img, $out);
    }
    return $bytes;
}

// One warm-up round lets libvips set up its one-time state (type system, buffer caches, threads).
$expected = round_trip($inputs, $formats, $dir);
$base = settled_stats();
$php = memory_get_usage();
$fds = open_fds();

// 200 rounds, fewer on slow builds (VIPS_TEST_TIME_FACTOR): under valgrind on amd64 CI the full count
// overran run-tests' fixed 300 s limit for valgrind runs, and valgrind checks every round for leaks.
$rounds = (int)max(20, 200 / (float)(getenv('VIPS_TEST_TIME_FACTOR') ?: 1));
$same = true;
for ($k = 0; $k < $rounds; $k++) {
    $same = round_trip($inputs, $formats, $dir) === $expected && $same;
}
$after = settled_stats($base);

var_dump($same);
var_dump($after['allocations'] === $base['allocations']);
var_dump(open_fds() === $fds);
var_dump($after['memory'] <= $base['memory'] + 65536);
var_dump(memory_get_usage() <= $php + 65536);
if ($after['allocations'] !== $base['allocations'] || $after['memory'] > $base['memory'] + 65536) {
    echo json_encode($base), "\n", json_encode($after), "\n";
}
--EXPECT--
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
