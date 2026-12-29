--TEST--
libvips' orc JIT stays off where libvips uses orc: no code is ever mapped from an orcexec temporary file
--EXTENSIONS--
libvips
--SKIPIF--
<?php
// orc (libvips before 8.15, and later releases built without highway) compiles its SIMD code into a
// file it creates in $XDG_RUNTIME_DIR, $HOME, $TMPDIR or /tmp and maps executable (orcexec.XXXXXX):
// another process of the same user can write code into it. The
// Debian 12 (libvips 8.14) and Ubuntu 22.04 (8.12) images set VIPS_TEST_REQUIRE_ORC_CHECK=1: there
// the test must run.
if (getenv('VIPS_TEST_REQUIRE_ORC_CHECK') !== '1') {
    if (!is_readable('/proc/self/maps')) {
        die('skip needs /proc/self/maps (Linux)');
    }
    Vips\Image::blank(2, 2)->writeToString(Vips\Format::Png);
    if (!str_contains(file_get_contents('/proc/self/maps'), 'liborc')) {
        die('skip this libvips does not use orc');
    }
}
?>
--FILE--
<?php
use Vips\Crop;
use Vips\Format;
use Vips\Image;

$orcexec = fn (): int => count(array_filter(file('/proc/self/maps'), fn ($l) => str_contains($l, 'orcexec')));
$work = function (): string {
    try {
        // Operations that libvips runs through orc when its SIMD support is on: reducev and reduceh
        // (the shrinks resize() makes) and the integer convolution sharpen() and blur() build. And the attention
        // search, whose vips_abs() compiles orc programs whether SIMD is on or not (8.12 to 8.14).
        $big = Image::fromString(file_get_contents(__DIR__ . '/images/big.png'));
        $big->resize(301, 211)->sharpen()->writeToString(Format::Png);
        $quad = Image::fromString(file_get_contents(__DIR__ . '/images/quad.jpg'));
        $quad->resize(200, 150)->sharpen()->writeToString(Format::Png);
        $quad->blur(2)->writeToString(Format::Png);
        $quad->thumbnail(50, 50, Crop::Attention)->writeToString(Format::Png);
        $big->thumbnail(64, 48, Crop::Attention)->writeToString(Format::Png);
        return 'ok';
    } catch (Vips\Exception $e) {
        return get_class($e) . ': ' . strstr($e->getMessage(), '. ', true);
    }
};

echo $work(), "\n";
var_dump($orcexec());

// libvips reads VIPS_VECTOR and VIPS_NOVECTOR (and IM_NOVECTOR) only while it starts, and that is over.
// Changing them is refused anyway, and the JIT does not come back once they are put back either.
foreach (['VIPS_VECTOR=1', 'VIPS_VECTOR=0', 'VIPS_NOVECTOR=', 'IM_NOVECTOR='] as $setting) {
    $name = strstr($setting, '=', true);
    $start = getenv($name);
    putenv($setting);
    echo $work(), "\n";
    putenv($start === false ? $name : "$name=$start");
    echo $work(), "\n";
}
var_dump($orcexec());

// orc picks the directory for its code file when it first needs one, from XDG_RUNTIME_DIR, HOME and
// TMPDIR as they are then, so PHP code can point HOME or XDG_RUNTIME_DIR at a directory it watches
// (TMPDIR is guarded). In a fresh process, where orc has not needed one yet: nothing is ever written there.
require __DIR__ . '/env-marker.inc';
$dir = sys_get_temp_dir() . '/php-libvips-120-' . getmypid();
mkdir($dir);
$child = <<<'PHP'
[, $dir, $images] = $argv;
Vips\Image::blank(2, 2)->writeToString(Vips\Format::Png);
putenv("HOME=$dir");
putenv("XDG_RUNTIME_DIR=$dir");
$quad = Vips\Image::fromString(file_get_contents("$images/quad.jpg"));
echo strlen($quad->thumbnail(50, 50, Vips\Crop::Attention)->writeToString(Vips\Format::Png)) > 0 ? "ok\n" : "empty\n";
$orc = array_filter(file('/proc/self/maps'), fn ($l) => str_contains($l, 'orcexec'));
// orc unlinks the file once it has mapped it: the mappings still name it.
echo count($orc), ' mapped, ', count(array_filter($orc, fn ($l) => str_contains($l, $dir))), " from the tenant's directory\n";
PHP;
echo vips_test_child($child, [], [], [$dir, __DIR__ . '/images']);
vips_test_rmdir($dir);

// An ORC_CODE in the administrator's environment that would let orc compile ("backup" falls back to
// compiling where a program has no backup function, as none of libvips' have; "debug" compiles with
// debugging) is replaced by "emulate" for libvips: the attention crop works and maps no code.
$orc_code = <<<'PHP'
$quad = Vips\Image::fromString(file_get_contents("{$argv[1]}/quad.jpg"));
echo strlen($quad->thumbnail(50, 50, Vips\Crop::Attention)->writeToString(Vips\Format::Png)) > 0 ? 'ok' : 'empty';
echo ', ', count(array_filter(file('/proc/self/maps'), fn ($l) => str_contains($l, 'orcexec'))), " mapped\n";
PHP;
foreach (['backup', 'debug'] as $mode) {
    echo "ORC_CODE=$mode: ", vips_test_child($orc_code, ['ORC_CODE' => $mode], [], [__DIR__ . '/images']);
}

ob_start();
phpinfo(INFO_MODULES);
$info = ob_get_clean();
echo preg_match('/^SIMD JIT \(orc\) => disabled \(/m', $info) ? "phpinfo: disabled\n" : "phpinfo: missing\n";
?>
--EXPECT--
ok
int(0)
Vips\Exception: Environment variable VIPS_VECTOR differs from its value at startup; refusing to run libvips
ok
Vips\Exception: Environment variable VIPS_VECTOR differs from its value at startup; refusing to run libvips
ok
Vips\Exception: Environment variable VIPS_NOVECTOR differs from its value at startup; refusing to run libvips
ok
Vips\Exception: Environment variable IM_NOVECTOR differs from its value at startup; refusing to run libvips
ok
int(0)
ok
0 mapped, 0 from the tenant's directory
ORC_CODE=backup: ok, 0 mapped
ORC_CODE=debug: ok, 0 mapped
phpinfo: disabled
