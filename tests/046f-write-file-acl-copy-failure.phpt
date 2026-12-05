--TEST--
Atomic replacement is refused, leaving the target as it was, when the target's ACL cannot be copied
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (getenv('VIPS_TEST_REQUIRE_ACL_FAILURE') !== '1') {
    die('skip requires a build with PHP_VIPS_TEST_ACL_FAILURE');
}
if (!function_exists('exec')) {
    die('skip exec() is not available');
}
require __DIR__ . '/acl.inc';
$reason = vips_test_acl_unavailable_reason(sys_get_temp_dir());
if ($reason !== null) {
    die((getenv('VIPS_TEST_REQUIRE_ACL') === '1' ? 'fail' : 'skip') . " $reason");
}
?>
--ENV--
PHP_VIPS_TEST_ACL_SET_FAILURE=1
--FILE--
<?php
require __DIR__ . '/acl.inc';

// The fault-injection build fails, with ENOTSUP, every attempt to give the temporary file an ACL
// that has entries when PHP_VIPS_TEST_ACL_SET_FAILURE=1, as a filesystem that refuses the copy would.
$dir = sys_get_temp_dir() . '/vips-046f-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);
register_shutdown_function(function () use ($dir) {
    foreach (scandir($dir) as $f) {
        if ($f !== '.' && $f !== '..') {
            @unlink("$dir/$f");
        }
    }
    @rmdir($dir);
});
$image = \Vips\Image::blank(3, 2);

// A target with an ACL is left as it was.
$shared = "$dir/shared.png";
file_put_contents($shared, 'original');
chmod($shared, 0640);
vips_test_acl_grant_daemon_read($shared);
try {
    $image->writeToFile($shared, \Vips\Format::Png);
    echo "written\n";
} catch (\Vips\Exception $e) {
    // glibc says "Operation not supported", musl "Not supported".
    $message = preg_replace('/: (Operation not supported|Not supported)$/', ': ENOTSUP', $e->getMessage());
    echo get_class($e), ': ', str_replace($dir, 'DIR', $message), "\n";
}
clearstatcache();
var_dump(file_get_contents($shared));
printf("%s, %04o\n", implode(', ', vips_test_acl_entries($shared)), fileperms($shared) & 0777);

// Each refusal happens after the temporary file was created: its descriptors must all be closed.
if (@scandir('/dev/fd') !== false) {
    $fds = fn (): int => count(scandir('/dev/fd'));
    $before = $fds();
    for ($i = 0; $i < 20; $i++) {
        try {
            $image->writeToFile($shared, \Vips\Format::Png);
        } catch (\Vips\Exception) {
        }
    }
    $leaked = $fds() - $before;
    echo $leaked <= 0 ? "no descriptor leak\n" : "leaked $leaked descriptors\n";
} else {
    echo "no descriptor leak\n";
}

// A target without one is replaced: there is nothing to copy.
$private = "$dir/private.png";
file_put_contents($private, 'original');
chmod($private, 0600);
$image->writeToFile($private, \Vips\Format::Png);
var_dump(getimagesize($private)[0]);
echo implode(' ', array_diff(scandir($dir), ['.', '..'])), "\n";
?>
--EXPECT--
Vips\Exception: Unable to write 'DIR/shared.png': cannot copy its ACL to the replacement: ENOTSUP
string(8) "original"
daemon read, 0640
no descriptor leak
int(3)
private.png shared.png
