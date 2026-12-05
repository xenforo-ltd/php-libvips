--TEST--
The variables libimagequant's thread pool (rayon) and GLib's sysprof collector read after startup are guarded
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (!in_array(Vips\Format::Gif, Vips\Vips::savableFormats(), true)) {
    die('skip no GIF saver');
}
if (!function_exists('proc_open')) {
    die('skip proc_open() is not available');
}
?>
--FILE--
<?php
use Vips\Format;
use Vips\Image;

require __DIR__ . '/env-marker.inc';

// libimagequant 4 (GIF, and PNG with a palette) quantises on a rayon thread pool that it creates at
// its first use: rayon reads RAYON_NUM_THREADS and RAYON_RS_NUM_CPUS then (3000 made 3,011 threads),
// and Rust's std RUST_MIN_STACK at the first thread it spawns (99999999999999 made rayon panic, which
// aborts the worker). GLib's sysprof collector reads SYSPROF_CONTROL_FD in each new thread.
$vars = [
    'RAYON_NUM_THREADS' => '3000',
    'RAYON_RS_NUM_CPUS' => '3000',
    'RUST_MIN_STACK' => '99999999999999',
    'SYSPROF_CONTROL_FD' => '1',
];
$try = function (callable $f): string {
    try {
        $f();
        return 'ok';
    } catch (\Vips\Exception $e) {
        return get_class($e) . ': ' . strstr($e->getMessage(), '. ', true);
    }
};
$gif = fn () => Image::blank(2, 2)->writeToString(Format::Gif);
$palette = fn () => Image::blank(2, 2)->writeToString(Format::Png, ['palette' => true]);

echo 'start: ', $try($gif), "\n";
foreach ($vars as $name => $value) {
    $start = getenv($name);
    putenv("$name=$value");
    echo "$name gif: ", $try($gif), "\n";
    echo "$name palette: ", $try($palette), "\n";
    putenv($start === false ? $name : "$name=$start");
    echo "$name restored: ", $try($gif), "\n";
}

// Set by PHP code before libvips has started in the process: refused, and the worker survives.
$child = <<<'PHP'
[, $name, $value] = $argv;
putenv("$name=$value");
try {
    Vips\Image::blank(2, 2)->writeToString(Vips\Format::Gif);
    echo "saved\n";
} catch (Vips\Exception $e) {
    echo strstr($e->getMessage(), '. ', true), "\n";
}
putenv($name);
echo strlen(Vips\Image::blank(2, 2)->writeToString(Vips\Format::Gif)) > 0 ? "saved after restoring\n" : "empty\n";
PHP;
foreach ($vars as $name => $value) {
    echo vips_test_child($child, [], array_keys($vars), [$name, $value], [], $status), "exit $status\n";
}
?>
--EXPECT--
start: ok
RAYON_NUM_THREADS gif: Vips\Exception: Environment variable RAYON_NUM_THREADS differs from its value at startup; refusing to run libvips
RAYON_NUM_THREADS palette: Vips\Exception: Environment variable RAYON_NUM_THREADS differs from its value at startup; refusing to run libvips
RAYON_NUM_THREADS restored: ok
RAYON_RS_NUM_CPUS gif: Vips\Exception: Environment variable RAYON_RS_NUM_CPUS differs from its value at startup; refusing to run libvips
RAYON_RS_NUM_CPUS palette: Vips\Exception: Environment variable RAYON_RS_NUM_CPUS differs from its value at startup; refusing to run libvips
RAYON_RS_NUM_CPUS restored: ok
RUST_MIN_STACK gif: Vips\Exception: Environment variable RUST_MIN_STACK differs from its value at startup; refusing to run libvips
RUST_MIN_STACK palette: Vips\Exception: Environment variable RUST_MIN_STACK differs from its value at startup; refusing to run libvips
RUST_MIN_STACK restored: ok
SYSPROF_CONTROL_FD gif: Vips\Exception: Environment variable SYSPROF_CONTROL_FD differs from its value at startup; refusing to run libvips
SYSPROF_CONTROL_FD palette: Vips\Exception: Environment variable SYSPROF_CONTROL_FD differs from its value at startup; refusing to run libvips
SYSPROF_CONTROL_FD restored: ok
Environment variable RAYON_NUM_THREADS differs from its value at startup; refusing to run libvips
saved after restoring
exit 0
Environment variable RAYON_RS_NUM_CPUS differs from its value at startup; refusing to run libvips
saved after restoring
exit 0
Environment variable RUST_MIN_STACK differs from its value at startup; refusing to run libvips
saved after restoring
exit 0
Environment variable SYSPROF_CONTROL_FD differs from its value at startup; refusing to run libvips
saved after restoring
exit 0
