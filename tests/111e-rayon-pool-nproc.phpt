--TEST--
Under a tight RLIMIT_NPROC, libvips starts and saves a GIF: libimagequant's thread pool is capped
--EXTENSIONS--
libvips
--SKIPIF--
<?php
// The child lowers RLIMIT_NPROC, which counts every task of the real uid, in any process or container:
// only images that give the test user a uid of its own opt in (VIPS_TEST_RUN_NPROC=1).
if (getenv('VIPS_TEST_RUN_NPROC') !== '1') {
    die('skip set VIPS_TEST_RUN_NPROC=1 where the test user has a uid of its own');
}
?>
--CONFLICTS--
all
--FILE--
<?php
require __DIR__ . '/env-marker.inc';
// rayon aborts the worker when it cannot create a thread, and the pool is made while libvips starts.
// The child measures what the kernel counts for its uid: the lowest soft limit at which it can still
// start a process is one more than the uid's tasks now. With room for 16 more, it starts libvips and
// saves a GIF. libvips.concurrency=16 makes the uncapped pool 16 threads, which do not fit beside
// libvips' own; on a runner with fewer CPUs the uncapped default is smaller, so this test cannot tell
// the two apart there (test 111c checks the size itself). --CONFLICTS-- keeps other tests of the same
// uid from starting threads meanwhile; the posix extension is loaded in the child only.
$child = <<<'PHP'
if (!function_exists('posix_setrlimit')) {
    exit("the posix extension is not available\n");
}
$hard = posix_getrlimit()['hard maxproc'];
$hard = $hard === 'unlimited' ? POSIX_RLIMIT_INFINITY : (int) $hard;
$limit = function (int $soft) use ($hard): void {
    if (!posix_setrlimit(POSIX_RLIMIT_NPROC, $soft, $hard)) {
        exit("posix_setrlimit($soft) failed\n");
    }
};
$spawns = function (int $soft) use ($limit): bool {
    $limit($soft);
    $p = @proc_open(['true'], [], $pipes);
    return is_resource($p) && proc_close($p) === 0;
};
$high = 2;
while (!$spawns($high)) {
    $high *= 2;
}
$low = intdiv($high, 2);
while ($high - $low > 1) {
    $mid = intdiv($low + $high, 2);
    $spawns($mid) ? $high = $mid : $low = $mid;
}
$limit($high - 1 + 16);
echo Vips\Image::blank(2, 2)->width(), ' ', strlen(Vips\Image::blank(2, 2)->writeToString(Vips\Format::Gif)) > 0 ? "saved\n" : "empty\n";
PHP;
$rayon = ['RAYON_NUM_THREADS', 'RAYON_RS_NUM_CPUS', 'RUST_MIN_STACK'];
$run = fn (?int &$status): string => vips_test_child($child, [], $rayon, [], ['libvips.concurrency' => '16'], $status);
$out = $run($status);
// Another task of the uid that starts between the probe and the child's threads (a process outside
// the test run) can take the room: retry once when the child died.
if ($status !== 0) {
    $out = $run($status);
}
echo $out, "exit $status\n";
?>
--EXPECT--
2 saved
exit 0
