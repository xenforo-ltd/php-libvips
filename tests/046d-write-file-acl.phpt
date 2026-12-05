--TEST--
Atomic replacement keeps the replaced file's access ACL, and takes no inherited entries when it had none
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (!function_exists('exec')) {
    die('skip exec() is not available');
}
require __DIR__ . '/acl.inc';
$reason = vips_test_acl_unavailable_reason(sys_get_temp_dir());
if ($reason !== null) {
    // VIPS_TEST_REQUIRE_ACL=1 (set in the Linux images that install the acl package): run and fail.
    die((getenv('VIPS_TEST_REQUIRE_ACL') === '1' ? 'fail' : 'skip') . " $reason");
}
?>
--FILE--
<?php
require __DIR__ . '/acl.inc';

$dir = sys_get_temp_dir() . '/vips-046d-' . bin2hex(random_bytes(8));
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
    printf("%s: %s, %04o\n", $label, implode(', ', vips_test_acl_entries($path)) ?: 'none', fileperms($path) & 0777);
};

// New files in this directory get an entry granting nobody read.
vips_test_acl_inherit_nobody_read($dir);

// A private file without an ACL must not gain the directory's entry when it is replaced.
$private = "$dir/private.png";
file_put_contents($private, 'original');
vips_test_acl_clear($private);
chmod($private, 0600);
$show('private before', $private);
$image->writeToFile($private, \Vips\Format::Png);
$show('private after', $private);

// A file with its own ACL keeps it, instead of the directory's.
$shared = "$dir/shared.png";
file_put_contents($shared, 'original');
vips_test_acl_clear($shared);
chmod($shared, 0640);
vips_test_acl_grant_daemon_read($shared);
$show('shared before', $shared);
$image->writeToFile($shared, \Vips\Format::Png);
$show('shared after', $shared);

// A new file inherits from the directory, as with file_put_contents().
$new = "$dir/new.png";
$image->writeToFile($new, \Vips\Format::Png);
file_put_contents("$dir/plain.txt", 'x');
var_dump(vips_test_acl_entries($new) === ['nobody read']);
var_dump(vips_test_acl_entries($new) === vips_test_acl_entries("$dir/plain.txt"));

var_dump(getimagesize($private)[0], getimagesize($shared)[0]);
echo implode(' ', array_diff(scandir($dir), ['.', '..'])), "\n";
?>
--EXPECT--
private before: none, 0600
private after: none, 0600
shared before: daemon read, 0640
shared after: daemon read, 0640
bool(true)
bool(true)
int(3)
int(3)
new.png plain.txt private.png shared.png
