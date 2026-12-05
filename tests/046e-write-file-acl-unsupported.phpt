--TEST--
Atomic replacement on a filesystem without ACLs keeps the mode-only behaviour
--EXTENSIONS--
libvips
--SKIPIF--
<?php
// VIPS_TEST_NOACL_DIR names a writable directory on a filesystem without ACL support (a tmpfs built
// without CONFIG_TMPFS_POSIX_ACL, FAT, some network mounts). The test is skipped without one.
$dir = getenv('VIPS_TEST_NOACL_DIR');
if ($dir === false || $dir === '' || !is_dir($dir) || !is_writable($dir)) {
    die('skip VIPS_TEST_NOACL_DIR does not name a writable directory');
}
if (!function_exists('exec')) {
    die('skip exec() is not available');
}
require __DIR__ . '/acl.inc';
if (vips_test_acl_unavailable_reason($dir) !== "the filesystem of $dir does not support ACLs") {
    die('skip the filesystem of VIPS_TEST_NOACL_DIR supports ACLs, or the ACL tools are missing');
}
?>
--FILE--
<?php
$dir = getenv('VIPS_TEST_NOACL_DIR') . '/vips-046e-' . bin2hex(random_bytes(8));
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
// Some such filesystems (FAT) have a fixed mode: compare with the mode the target had.
foreach ([0600, 0640] as $mode) {
    $target = sprintf('%s/target-%04o.png', $dir, $mode);
    file_put_contents($target, 'original');
    chmod($target, $mode);
    clearstatcache();
    $before = fileperms($target) & 0777;
    $image->writeToFile($target, \Vips\Format::Png);
    clearstatcache();
    printf("%04o: %d, mode kept: %s\n", $mode, getimagesize($target)[0],
        var_export((fileperms($target) & 0777) === $before, true));
}
$image->writeToFile("$dir/new.png", \Vips\Format::Png);
var_dump(getimagesize("$dir/new.png")[0]);
// macOS keeps extended attributes on FAT in "._" files.
echo implode(' ', array_filter(array_diff(scandir($dir), ['.', '..']), fn ($f) => !str_starts_with($f, '._'))), "\n";
?>
--EXPECT--
0600: 3, mode kept: true
0640: 3, mode kept: true
int(3)
new.png target-0600.png target-0640.png
