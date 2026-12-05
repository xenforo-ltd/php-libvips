--TEST--
VIPSHOME set by PHP code does not make libvips load modules from that directory
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (!function_exists('proc_open')) {
    die('skip proc_open() is not available');
}
require __DIR__ . '/env-marker.inc';
// The marker must load when the administrator's environment points VIPSHOME at it; otherwise this
// libvips does not load modules (built without them) and there is nothing to test.
$home = sys_get_temp_dir() . '/php-libvips-108-skip-' . getmypid();
mkdir($home);
$marker = vips_test_build_marker($home, 'marker.so');
if ($marker === null) {
    vips_test_rmdir($home);
    die('skip no working C compiler');
}
vips_test_plant_marker($home, $marker);
$out = "$home/out.txt";
vips_test_child('Vips\Vips::memoryStats();', ['VIPSHOME' => $home, 'MARKER_OUT' => $out]);
$loaded = is_file($out);
vips_test_rmdir($home);
if (!$loaded) {
    die('skip this libvips does not load modules from $VIPSHOME');
}
--FILE--
<?php
require __DIR__ . '/env-marker.inc';
$home = sys_get_temp_dir() . '/php-libvips-108-' . getmypid();
mkdir($home);
$marker = vips_test_build_marker($home, 'marker.so');
vips_test_plant_marker($home, $marker);
$out = "$home/out.txt";

// The reference: the formats this libvips offers when nothing is changed.
$reference = vips_test_child('echo implode(",", array_map(fn ($f) => $f->name, Vips\Vips::loadableFormats()));',
    [], ['VIPSHOME']);

// PHP code points VIPSHOME at the marker before the first libvips call of the process.
$child = <<<'PHP'
[, $home, $out] = $argv;
putenv("VIPSHOME=$home");
putenv("MARKER_OUT=$out");
echo implode(",", array_map(fn ($f) => $f->name, Vips\Vips::loadableFormats())), "\n";
// PHP code still sees the value it set; libvips' own setting of VIPSHOME was taken back too.
var_dump(getenv('VIPSHOME') === $home);
PHP;
$lines = explode("\n", trim(vips_test_child($child, ['MARKER_OUT' => $out], ['VIPSHOME'], [$home, $out])));
var_dump($lines[0] === $reference);
echo $lines[1], "\n";
var_dump(is_file($out));

// And when VIPSHOME was unset at startup, libvips' guessed prefix does not leak into getenv().
echo vips_test_child('Vips\Vips::memoryStats(); var_dump(getenv("VIPSHOME"));', [], ['VIPSHOME']);

vips_test_rmdir($home);
--EXPECT--
bool(true)
bool(true)
bool(false)
bool(false)
