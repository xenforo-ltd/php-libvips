--TEST--
Atomic replacement goes ahead with the mode alone when the ACL calls report no ACL support (fault injection)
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
PHP_VIPS_TEST_ACL_UNSUPPORTED=1
--FILE--
<?php
require __DIR__ . '/acl.inc';

// The fault-injection build makes reading the target's ACL and clearing the temporary file's fail
// with ENOTSUP when PHP_VIPS_TEST_ACL_UNSUPPORTED=1, as on a filesystem without ACL support (test
// 046e covers a real one). The write must go ahead with the mode alone. The ACL the target really has
// is then not seen, and the replacement does not keep it: what a filesystem whose ACLs the extension
// cannot read (NFSv4 on Linux) would give.
$dir = sys_get_temp_dir() . '/vips-046g-' . bin2hex(random_bytes(8));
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
$show = function (string $label, string $path): void {
    clearstatcache();
    printf("%s: %d, %s, %04o\n", $label, getimagesize($path)[0],
        implode(', ', vips_test_acl_entries($path)) ?: 'none', fileperms($path) & 0777);
};

$private = "$dir/private.png";
file_put_contents($private, 'original');
chmod($private, 0600);
$image->writeToFile($private, \Vips\Format::Png);
$show('private', $private);

$shared = "$dir/shared.png";
file_put_contents($shared, 'original');
chmod($shared, 0640);
vips_test_acl_grant_daemon_read($shared);
$image->writeToFile($shared, \Vips\Format::Png);
$show('shared', $shared);

$image->writeToFile("$dir/new.png", \Vips\Format::Png);
var_dump(getimagesize("$dir/new.png")[0]);
echo implode(' ', array_diff(scandir($dir), ['.', '..'])), "\n";
?>
--EXPECT--
private: 3, none, 0600
shared: 3, none, 0640
int(3)
new.png private.png shared.png
