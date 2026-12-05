--TEST--
A process forked after libvips started refuses to use it; the parent carries on
--EXTENSIONS--
libvips
pcntl
posix
--FILE--
<?php
// libvips' worker threads and locks do not survive fork(): the child has a copy of a libvips whose
// threads do not exist.
$out = sys_get_temp_dir() . '/php-libvips-117-' . getmypid() . '.txt';
echo Vips\Image::blank(3, 2)->writeToString(Vips\Format::Png) !== '' ? "parent started libvips\n" : "WRONG\n";
$pid = pcntl_fork();
if ($pid === 0) {
    try {
        Vips\Image::blank(3, 2);
        $result = 'child used libvips';
    } catch (Vips\Exception $e) {
        $result = get_class($e) . ': ' . $e->getMessage();
    }
    file_put_contents($out, $result);
    // Leave without PHP's shutdown, which would run the parent's shutdown functions and module
    // shutdown in the child: replace the process (valgrind checks leaks at exit, not at exec, and a
    // killed process has its PHP startup allocations reported as lost).
    pcntl_exec(is_file('/usr/bin/true') ? '/usr/bin/true' : '/bin/true');
    posix_kill(getmypid(), SIGKILL);
}
pcntl_waitpid($pid, $status);
echo file_get_contents($out), "\n";
unlink($out);
echo Vips\Image::blank(3, 2)->width(), "\n";
--EXPECT--
parent started libvips
Vips\Exception: libvips was started in a parent process; it cannot be used after fork()
3
