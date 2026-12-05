--TEST--
libimagequant's thread pool (rayon) is created while libvips starts, under the startup environment
--EXTENSIONS--
libvips
--SKIPIF--
<?php
// Where libimagequant 4 (written in Rust) is known to work with the logger, VIPS_TEST_REQUIRE_RAYON=1
// makes the test run (and fail rather than skip): the Ubuntu 26.04, ASan, valgrind and
// libvips-8.18-libheif-1.21 images, and CI's native Ubuntu 26.04 test and ZTS jobs.
if (getenv('VIPS_TEST_REQUIRE_RAYON') !== '1') {
    if (PHP_OS_FAMILY !== 'Linux' || !is_readable('/proc/self/status')) {
        die('skip needs /proc/self/status (Linux)');
    }
    if (!function_exists('proc_open')) {
        die('skip proc_open() is not available');
    }
    if (!in_array(Vips\Format::Gif, Vips\Vips::savableFormats(), true)) {
        die('skip no GIF saver');
    }
    Vips\Image::blank(2, 2)->writeToString(Vips\Format::Gif);
    if (!preg_match('~\S*/libimagequant[^\s/]*\.so[^\s]*~', file_get_contents('/proc/self/maps'), $m)
        || !str_contains((string) file_get_contents($m[0]), 'RAYON_NUM_THREADS')) {
        die('skip libimagequant does not use rayon');
    }
    // What rayon reads is seen through a getenv() logger preloaded into a child (as in test 108b). Whether
    // the logger works is decided by libvips' own reads in vips_init(), not by rayon's: a pool that is no
    // longer made at startup must fail the test, not skip it.
    require __DIR__ . '/env-marker.inc';
    $dir = sys_get_temp_dir() . '/php-libvips-111c-skip-' . getmypid();
    mkdir($dir);
    $logger = vips_test_build_getenv_logger($dir, 'getenv-logger.so');
    $works = $logger !== null && vips_test_getenv_logger_env($logger, $dir) !== null;
    vips_test_rmdir($dir);
    if ($logger === null) {
        die('skip no working C compiler for the getenv() logger');
    }
    if (!$works) {
        die('skip a getenv() logger preloaded into PHP does not see libvips\' reads here');
    }
}
?>
--FILE--
<?php
require __DIR__ . '/env-marker.inc';
$dir = sys_get_temp_dir() . '/php-libvips-111c-' . getmypid();
mkdir($dir);
$logger = vips_test_build_getenv_logger($dir, 'getenv-logger.so');
$preload = $logger !== null ? vips_test_getenv_logger_env($logger, $dir) : null;
// Where the test must run (VIPS_TEST_REQUIRE_RAYON=1), a logger that cannot work fails it.
if ($preload === null) {
    echo "the getenv() logger cannot be built or preloaded here\n";
}
$rayon = ['RAYON_NUM_THREADS', 'RAYON_RS_NUM_CPUS', 'RUST_MIN_STACK'];

// What rayon reads when it makes the pool, from a getenv() logger preloaded into a child that starts
// libvips and saves nothing. The log holds, in order: the extension's own read of RAYON_NUM_THREADS
// (and of RAYON_RS_NUM_CPUS right after it, when the first is not a count), made before the warm-up;
// rayon's reads of the same, during the warm-up; and then the guard's reads of every guarded variable
// (src/env.c's list, which starts LIBHEIF_PLUGIN_PATH, TMPDIR, LIBHEIF_SECURITY_LIMITS). So rayon's
// reads are the RAYON_* reads after the extension's and before the guard's. The child saves nothing,
// so they happened while libvips started; with no pool made then, the case prints "not read while
// libvips started" and the test fails. The logger is preloaded as vips_test_getenv_logger_env() finds
// works here (with the extension for PHP builds that use RTLD_DEEPBIND, without it under valgrind).
$reads = function (array $set, array $ini = []) use ($dir, $preload, $rayon): string {
    $log = "$dir/log.txt";
    @unlink($log);
    vips_test_child('Vips\Image::blank(2, 2)->width(); getenv("PHP_VIPS_PROBE_END");',
        ['VIPS_TEST_GETENV_LOG' => $log] + ($preload ?? []) + $set, $rayon, [], $ini);
    $lines = is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : [];
    $guard = count($lines);
    for ($i = count($lines) - 3; $i >= 0; $i--) {
        if (str_starts_with($lines[$i], 'LIBHEIF_PLUGIN_PATH=') && str_starts_with($lines[$i + 1], 'TMPDIR=')
            && str_starts_with($lines[$i + 2], 'LIBHEIF_SECURITY_LIMITS=')) {
            $guard = $i;
            break;
        }
    }
    $found = [];
    for ($i = 0; $i < $guard; $i++) {
        if (preg_match('/^RAYON_(NUM_THREADS|RS_NUM_CPUS)=/', $lines[$i])) {
            $found[] = [$i, $lines[$i]];
        }
    }
    // The extension's own: the first read, and RAYON_RS_NUM_CPUS on the very next line.
    $own = isset($found[1]) && $found[1][0] === $found[0][0] + 1 && str_starts_with($found[1][1], 'RAYON_RS_NUM_CPUS=') ? 2 : 1;
    $rayon_reads = array_column(array_slice($found, $own), 1);
    return $rayon_reads === [] ? 'not read while libvips started' : implode(', ', $rayon_reads);
};
$cases = [
    'libvips.concurrency=3' => [[], ['libvips.concurrency' => '3']],
    'libvips.concurrency=16' => [[], ['libvips.concurrency' => '16']],
    'administrator RAYON_NUM_THREADS=8' => [['RAYON_NUM_THREADS' => '8'], ['libvips.concurrency' => '16']],
    'administrator RAYON_NUM_THREADS=+12' => [['RAYON_NUM_THREADS' => '+12'], ['libvips.concurrency' => '16']],
    'administrator RAYON_RS_NUM_CPUS=6' => [['RAYON_RS_NUM_CPUS' => '6'], ['libvips.concurrency' => '16']],
    'unusable RAYON_NUM_THREADS=abc, RAYON_RS_NUM_CPUS=6' => [['RAYON_NUM_THREADS' => 'abc', 'RAYON_RS_NUM_CPUS' => '6'], ['libvips.concurrency' => '16']],
    'RAYON_NUM_THREADS=0 (rayon\'s default), RAYON_RS_NUM_CPUS=6' => [['RAYON_NUM_THREADS' => '0', 'RAYON_RS_NUM_CPUS' => '6'], ['libvips.concurrency' => '16']],
    'unusable RAYON_NUM_THREADS=" 2"' => [['RAYON_NUM_THREADS' => ' 2'], ['libvips.concurrency' => '16']],
    'unusable RAYON_RS_NUM_CPUS=0' => [['RAYON_RS_NUM_CPUS' => '0'], ['libvips.concurrency' => '16']],
    'PNG saving only, libvips.concurrency=2' => [[], ['libvips.concurrency' => '2', 'libvips.savers' => 'png']],
];
foreach ($cases as $label => [$set, $ini]) {
    echo "$label: ", $reads($set, $ini), "\n";
}
// The value given to rayon was in the environment installed for initialisation only.
echo 'RAYON_NUM_THREADS for PHP code: ',
    vips_test_child('Vips\Image::blank(2, 2)->width(); var_export(getenv("RAYON_NUM_THREADS"));', [], $rayon), "\n";

// The threads themselves, coarsely (libvips' own worker threads come and go by one or two): the
// fewest after startup over three runs, less those with a pool of one thread.
$threads = <<<'PHP'
function vips_threads(): int {
    preg_match('/^Threads:\s+(\d+)/m', file_get_contents('/proc/self/status'), $m);
    return (int) $m[1];
}
PHP;
$count = function (array $set, array $ini) use ($threads, $rayon): int {
    $runs = [];
    for ($i = 0; $i < 3; $i++) {
        $runs[] = (int) vips_test_child($threads . 'Vips\Image::blank(2, 2)->width(); echo vips_threads();', $set, $rayon, [], $ini);
    }
    return min($runs);
};
$base = $count(['RAYON_NUM_THREADS' => '1'], ['libvips.concurrency' => '16']);
$eight = $count(['RAYON_NUM_THREADS' => '8'], ['libvips.concurrency' => '16']) - $base;
$capped = $count([], ['libvips.concurrency' => '16']) - $base;
echo 'threads at startup: ', $eight >= 5 && $eight <= 9 ? 'admin 8 adds about 7' : "admin 8 adds $eight", ', ',
    $capped >= 1 && $capped <= 5 ? 'capped adds about 3' : "capped adds $capped", "\n";

// PHP code sets RAYON_NUM_THREADS before the first call (the snapshot does not have it): refused,
// and the GIF saved once it is put back uses the pool libvips made at startup.
$tenant = $threads . <<<'PHP'
putenv('RAYON_NUM_THREADS=3000');
try {
    Vips\Image::blank(2, 2)->writeToString(Vips\Format::Gif);
    echo "saved\n";
} catch (Vips\Exception $e) {
    echo "refused\n";
}
putenv('RAYON_NUM_THREADS');
Vips\Image::blank(2, 2)->writeToString(Vips\Format::Gif);
echo vips_threads() < 200 ? "below 200 threads\n" : vips_threads() . " threads\n";
PHP;
echo vips_test_child($tenant, [], $rayon);
vips_test_rmdir($dir);
?>
--EXPECT--
libvips.concurrency=3: RAYON_NUM_THREADS=3
libvips.concurrency=16: RAYON_NUM_THREADS=4
administrator RAYON_NUM_THREADS=8: RAYON_NUM_THREADS=8
administrator RAYON_NUM_THREADS=+12: RAYON_NUM_THREADS=+12
administrator RAYON_RS_NUM_CPUS=6: RAYON_NUM_THREADS=(unset), RAYON_RS_NUM_CPUS=6
unusable RAYON_NUM_THREADS=abc, RAYON_RS_NUM_CPUS=6: RAYON_NUM_THREADS=abc, RAYON_RS_NUM_CPUS=6
RAYON_NUM_THREADS=0 (rayon's default), RAYON_RS_NUM_CPUS=6: RAYON_NUM_THREADS=4
unusable RAYON_NUM_THREADS=" 2": RAYON_NUM_THREADS=4
unusable RAYON_RS_NUM_CPUS=0: RAYON_NUM_THREADS=4
PNG saving only, libvips.concurrency=2: RAYON_NUM_THREADS=2
RAYON_NUM_THREADS for PHP code: false
threads at startup: admin 8 adds about 7, capped adds about 3
refused
below 200 threads
