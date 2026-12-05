--TEST--
A forked child refuses inherited Image getters and can exit with the Image alive
--EXTENSIONS--
libvips
pcntl
--FILE--
<?php
require __DIR__ . '/env-marker.inc';
// The child intentionally leaves inherited native references for process exit. Keep
// the fork in a subprocess so the main PHPT remains covered by the leak check.
$env = [];
if (($asan = getenv('ASAN_OPTIONS')) !== false) {
    $env['ASAN_OPTIONS'] = $asan . ':detect_leaks=0';
}
echo vips_test_child(<<<'PHP'
$image = Vips\Image::blank(3, 2);
$pid = pcntl_fork();
if ($pid === -1) {
    exit(2);
}
if ($pid === 0) {
    pcntl_alarm(5);
    try {
        $image->width();
        echo "child read inherited image\n";
    } catch (Vips\Exception $e) {
        echo $e->getMessage(), "\n";
    }
    ob_start();
    phpinfo(INFO_MODULES);
    $info = ob_get_clean();
    echo str_contains($info, 'libvips concurrency') ? "child reported native state\n" : "child skipped native state\n";
    exit(0);
}
pcntl_alarm(10);
pcntl_waitpid($pid, $status);
echo pcntl_wifexited($status) ? pcntl_wexitstatus($status) : 'signalled', "\n";
echo $image->width(), "\n";
PHP, $env, status: $status);
if ($status !== 0) {
    echo "Subprocess exited with status $status\n";
}
--EXPECT--
libvips was started in a parent process; it cannot be used after fork()
child skipped native state
0
3
