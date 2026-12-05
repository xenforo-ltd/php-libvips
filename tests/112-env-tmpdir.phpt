--TEST--
TMPDIR set by PHP code never receives libvips' temp files
--EXTENSIONS--
libvips
zlib
--SKIPIF--
<?php
if (!function_exists('proc_open')) {
    die('skip proc_open() is not available');
}
--FILE--
<?php
// libvips reads TMPDIR for every temp file it creates, so no snapshot at startup can pin it: the
// extension refuses to run libvips while it differs from the value at the process's first request
// start. The child runs with a 1 MB disc threshold from the administrator's environment, so a 2000 x
// 2000 PNG decodes through a temp file.
require __DIR__ . '/env-marker.inc';
require __DIR__ . '/noise-png.inc';

$work = sys_get_temp_dir() . '/php-libvips-112-' . getmypid();
$admin = "$work/admin";
$tenant = "$work/tenant";
mkdir($work);
mkdir($admin);
mkdir($tenant);
file_put_contents("$work/big.png", vips_test_noise_png(2000, 2000));

$child = <<<'PHP'
[, $work, $tenant] = $argv;
$admin_tmp = getenv('TMPDIR');
$run = function (string $name) use ($work) {
    try {
        $out = Vips\Image::fromFile("$work/big.png")->rotate(90)->writeToString(Vips\Format::Png);
        echo "$name: ", Vips\Image::fromString($out)->width(), "\n";
    } catch (Vips\Exception $e) {
        echo "$name: ", get_class($e), ': ', $e->getMessage(), "\n";
    }
};
$files = fn () => count(array_diff(scandir($tenant), ['.', '..']));
putenv("TMPDIR=$tenant");
$run('before first use');
putenv("TMPDIR=$admin_tmp");
$run('restored');
putenv("TMPDIR=$tenant");
$run('after first use');
echo "files in the tenant's TMPDIR: ", $files(), "\n";
PHP;
// No time limit: under valgrind the rotate and save can take longer than the default time limit.
echo vips_test_child($child, ['TMPDIR' => $admin, 'VIPS_DISC_THRESHOLD' => '1m'], [], [$work, $tenant],
    ['libvips.max_eval_time' => '0']);

vips_test_rmdir($work);
--EXPECT--
before first use: Vips\Exception: Environment variable TMPDIR differs from its value at startup; refusing to run libvips. Restore it, or set it for the process (for example in the FPM pool's env[...]) instead of with putenv()
restored: 2000
after first use: Vips\Exception: Environment variable TMPDIR differs from its value at startup; refusing to run libvips. Restore it, or set it for the process (for example in the FPM pool's env[...]) instead of with putenv()
files in the tenant's TMPDIR: 0
