--TEST--
Operations that end in an exception, repeated, leave libvips' memory, PHP's and the open descriptors where they were
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;
use Vips\Vips;

require __DIR__ . '/leaks.inc';

$dir = __DIR__ . '/images/';
$blocked = file_get_contents($dir . 'blocked.tif');
$huge = file_get_contents($dir . 'huge-header.png');
$quad = file_get_contents($dir . 'quad.png');
$truncated = file_get_contents($dir . 'truncated.jpg');
$anim = file_get_contents($dir . 'anim.gif');
$big = Image::fromFile($dir . 'big.png');
// The timeout case rotates $big, which needs random access: the first pipeline to read its pixels
// decodes the whole PNG into a 16 MB buffer that $big's loader then keeps for as long as $big lives.
// Whether a timed-out save gets that far depends on timing (a slow build can be stopped before the
// first pixel is read), so decode it now: otherwise the warm-up round may leave it out of $base and a
// later round put it in, which looks like a 16 MB leak.
$big->pixelAt(0, 0);

// libvips 8.14's WebP saver leaks its input pipeline when the input fails to decode: write that case
// as PNG there.
$atWrite = version_compare(Vips::version(), '8.14.0', '>=') && version_compare(Vips::version(), '8.15.0', '<')
    ? Format::Png : Format::Webp;
// libvips 8.14 and 8.15 do not always report a decode failure: they can write the damaged image
// instead (fixed in 8.16). Only there may a decode error case end without an exception.
$lenient = version_compare(Vips::version(), '8.14.0', '>=') && version_compare(Vips::version(), '8.16.0', '<');

// Each ends in an exception, some before anything is decoded, some halfway through a pipeline.
$cases = [
    'blocked format' => fn () => Image::fromString($blocked),
    'blocked file' => fn () => Image::fromFile($dir . 'blocked.svg'),
    'missing file' => fn () => Image::fromFile($dir . 'no-such-file.png'),
    'file header limit' => fn () => Image::fromFile($dir . 'bomb-deflate.png'),
    'file decode error' => fn () => Image::fromFile($dir . 'truncated.jpg', ['failOn' => 'truncated'])
        ->rotate(90)->writeToString(Format::Jpeg),
    'header limit' => fn () => Image::fromString($huge),
    'option limit' => fn () => Image::fromString($anim, ['allFrames' => true, 'maxFrames' => 2]),
    'bad load option' => fn () => Image::fromString($quad, ['maxWidth' => -1]),
    'bad save option' => fn () => Image::fromString($quad)->thumbnail(8)->writeToString(Format::Jpeg, ['quality' => 500]),
    'bad geometry' => fn () => Image::fromString($quad)->rotate(90)->crop(40, 40, 30, 30),
    'decode error' => fn () => Image::fromString($truncated, ['failOn' => 'truncated'])->thumbnail(64)
        ->rotate(90)->writeToString(Format::Png),
    'decode error at write' => fn () => Image::fromString($truncated, ['failOn' => 'truncated'])
        ->composite(Image::fromString($quad), 1, 1)->writeToString($atWrite),
    'timeout' => function () use ($big) {
        ini_set('libvips.max_eval_time', '0.01');
        try {
            return $big->rotate(45)->writeToString(Format::Png, ['compression' => 9]);
        } finally {
            ini_set('libvips.max_eval_time', '30');
        }
    },
];

function run_cases(array $cases, int $rounds): array
{
    $seen = [];
    $i = 0;
    while ($i < $rounds) {
        foreach ($cases as $name => $case) {
            if ($i++ >= $rounds) {
                break;
            }
            try {
                $case();
                $seen[$name]['no exception'] = true;
            } catch (\Vips\Exception | ValueError $e) {
                $seen[$name][get_class($e)] = true;
            }
        }
    }
    return $seen;
}

// One warm-up round of every case lets libvips set up its one-time state.
run_cases($cases, count($cases));
$base = settled_stats();
$php = memory_get_usage();
$fds = open_fds();

$seen = run_cases($cases, 200);
$after = settled_stats($base);

// Every round of a case ended the same way.
foreach ($seen as $name => $classes) {
    $classes = array_keys($classes);
    if ($lenient && str_contains($name, 'decode error')) {
        $classes = array_map(fn (string $c) => $c === 'no exception' ? "$c (libvips 8.14/8.15)" : $c, $classes);
        sort($classes);
    }
    echo "$name: ", implode(', ', $classes), "\n";
}
var_dump($after['allocations'] === $base['allocations']);
var_dump(open_fds() === $fds);
var_dump($after['memory'] <= $base['memory'] + 65536);
var_dump(memory_get_usage() <= $php + 65536);
if ($after['allocations'] !== $base['allocations'] || $after['memory'] > $base['memory'] + 65536) {
    echo json_encode($base), "\n", json_encode($after), "\n";
}
--EXPECTF--
blocked format: Vips\UnsupportedFormatException
blocked file: Vips\UnsupportedFormatException
missing file: Vips\Exception
file header limit: Vips\LimitExceededException
file decode error: %r(Vips\\DecodeException(, no exception \(libvips 8\.14\/8\.15\))?|no exception \(libvips 8\.14\/8\.15\))%r
header limit: Vips\LimitExceededException
option limit: Vips\LimitExceededException
bad load option: ValueError
bad save option: ValueError
bad geometry: ValueError
decode error: %r(Vips\\DecodeException(, no exception \(libvips 8\.14\/8\.15\))?|no exception \(libvips 8\.14\/8\.15\))%r
decode error at write: %r(Vips\\DecodeException(, no exception \(libvips 8\.14\/8\.15\))?|no exception \(libvips 8\.14\/8\.15\))%r
timeout: Vips\TimeoutException
bool(true)
bool(true)
bool(true)
bool(true)
