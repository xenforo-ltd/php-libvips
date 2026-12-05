--TEST--
macOS: writeToFile() works in a drop directory whose new files deny the writer read access
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (PHP_OS_FAMILY !== 'Darwin') {
    die('skip macOS ACLs only');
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
--FILE--
<?php
require __DIR__ . '/acl.inc';

$dir = sys_get_temp_dir() . '/vips-046i-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);
register_shutdown_function(function () use ($dir) {
    exec('chmod -R -N ' . escapeshellarg($dir) . ' 2>&1; rm -rf ' . escapeshellarg($dir));
});
exec('id -un', $out);
$me = $out[0];
$image = \Vips\Image::blank(3, 2);
$entries = fn (string $path) => str_replace("$me ", 'worker ', implode(', ', vips_test_acl_entries($path)) ?: 'none');

// An existing file from before the directory got its ACL, then new files: they inherit an entry that
// denies the worker read access, as file_put_contents() shows.
$existing = "$dir/existing.png";
file_put_contents($existing, 'original');
exec('chmod +a ' . escapeshellarg("user:$me deny read,file_inherit") . ' ' . escapeshellarg($dir), $o, $status);
if ($status !== 0) {
    throw new RuntimeException("cannot set an ACL on $dir");
}
var_dump(file_put_contents("$dir/plain.bin", 'x'));
echo 'plain.bin: ', $entries("$dir/plain.bin"), "\n";
foreach (['existing.png', 'new.png'] as $name) {
    try {
        $image->writeToFile("$dir/$name", \Vips\Format::Png);
        clearstatcache();
        echo "$name: written, ", filesize("$dir/$name") > 8 ? 'replaced' : 'unchanged', ', ', $entries("$dir/$name"), "\n";
    } catch (\Vips\Exception $e) {
        echo "$name: ", get_class($e), ': ', str_replace($dir, 'DIR', $e->getMessage()), "\n";
    }
}
// The entry denies listing the directory too: remove it to see that no temporary file is left.
exec('chmod -N ' . escapeshellarg($dir));
echo implode(' ', array_diff(scandir($dir), ['.', '..'])), "\n";
?>
--EXPECT--
int(1)
plain.bin: worker deny read
existing.png: written, replaced, none
new.png: written, replaced, worker deny read
existing.png new.png plain.bin
