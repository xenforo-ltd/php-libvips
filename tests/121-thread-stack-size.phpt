--TEST--
libvips' threads get a stack of 2 MB at least, whatever the system's default (libvips 8.12 with musl)
--EXTENSIONS--
libvips
--SKIPIF--
<?php
// The Ubuntu 22.04 image (libvips 8.12) sets VIPS_TEST_REQUIRE_STACK_CHECK=1: there the test must run.
$verdict = getenv('VIPS_TEST_REQUIRE_STACK_CHECK') === '1' ? 'fail' : 'skip';
if (PHP_OS_FAMILY !== 'Linux') {
    die("$verdict needs Linux");
}
if (!extension_loaded('ffi') && !is_file(PHP_EXTENSION_DIR . '/ffi.so')) {
    die("$verdict needs the FFI extension");
}
?>
--FILE--
<?php
// libvips raises the default stack size of new threads to 2 MB while it starts, but 8.12 does it only
// when VIPS_MIN_STACK_SIZE is set. With musl's 128 KB, libaom 3.2 and 3.3 overflowed the stack on ARM64
// in the AVIF probe, so any first use of the extension crashed (Alpine 3.15 and 3.16). The child sets
// musl's default first. (Not through RLIMIT_STACK, glibc's source of it: valgrind replaces the limit.)
$child = <<<'PHP'
$libc = FFI::cdef('
    typedef union { char size[128]; long align; } attr_t;
    int pthread_attr_init(attr_t *attr);
    int pthread_attr_setstacksize(attr_t *attr, size_t size);
    int pthread_setattr_default_np(const attr_t *attr);
    int pthread_getattr_default_np(attr_t *attr);
    int pthread_attr_getstacksize(const attr_t *attr, size_t *size);
');
$size = function () use ($libc): int {
    $attr = $libc->new('attr_t');
    $bytes = $libc->new('size_t');
    $libc->pthread_getattr_default_np(FFI::addr($attr));
    $libc->pthread_attr_getstacksize(FFI::addr($attr), FFI::addr($bytes));
    return intdiv($bytes->cdata, 1024);
};
$small = $libc->new('attr_t');
$libc->pthread_attr_init(FFI::addr($small));
$libc->pthread_attr_setstacksize(FFI::addr($small), 128 * 1024);
$libc->pthread_setattr_default_np(FFI::addr($small));
echo $size(), ' KB';
putenv('VIPS_MIN_STACK_SIZE=16m');
Vips\Image::blank(8, 8)->writeToString(Vips\Format::Png);
echo ', then ', $size(), ' KB, ', var_export(getenv('VIPS_MIN_STACK_SIZE'), true), "\n";
PHP;
$run = function (array $set) use ($child): void {
    $env = array_diff_key(getenv(), ['VIPS_MIN_STACK_SIZE' => 1]) + $set;
    $cmd = [PHP_BINARY, '-n', '-d', 'extension_dir=' . ini_get('extension_dir'), '-d', 'extension=libvips'];
    if (!extension_loaded('ffi')) {
        array_push($cmd, '-d', 'extension=' . PHP_EXTENSION_DIR . '/ffi.so');
    }
    array_push($cmd, '-r', $child);
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, null, $env);
    echo stream_get_contents($pipes[1]);
    $status = proc_close($p);
    echo $status === 0 ? '' : "exit $status\n";
};
$run([]);
// An administrator's value is kept; libvips ignores one below 2 MB.
$run(['VIPS_MIN_STACK_SIZE' => '4m']);
?>
--EXPECT--
128 KB, then 2048 KB, '16m'
128 KB, then 4096 KB, '16m'
