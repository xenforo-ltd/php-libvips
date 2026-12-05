--TEST--
Atomic replacement applies the target's mode as it is after encoding, read beside its ACL (fault injection)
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
PHP_VIPS_TEST_TARGET_CHMOD=0600
--FILE--
<?php
require __DIR__ . '/acl.inc';

// The fault-injection build changes the target's mode to PHP_VIPS_TEST_TARGET_CHMOD while the image
// is encoded, as an administrator revoking access (chmod g-r) would. The replacement must have the new
// mode, not the one seen before encoding. On Linux the mode's group bits are the ACL mask, so the
// copied ACL must not open up again either.
$dir = sys_get_temp_dir() . '/vips-046j-' . bin2hex(random_bytes(8));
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

$plain = "$dir/plain.png";
file_put_contents($plain, 'original');
chmod($plain, 0644);
$image->writeToFile($plain, \Vips\Format::Png);
$show('plain', $plain);

$shared = "$dir/shared.png";
file_put_contents($shared, 'original');
chmod($shared, 0640);
vips_test_acl_grant_daemon_read($shared);
$image->writeToFile($shared, \Vips\Format::Png);
$show('shared', $shared);
?>
--EXPECT--
plain: 3, none, 0600
shared: 3, daemon read, 0600
