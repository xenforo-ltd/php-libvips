--TEST--
Image::writeToFile() over an existing file closes its descriptors on a Zend bailout during the save
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (getenv('VIPS_TEST_REQUIRE_SAVE_COPY_FAILURE') !== '1') {
    die('skip requires a build with PHP_VIPS_TEST_SAVE_COPY_FAILURE');
}
if (!function_exists('proc_open')) {
    die('skip proc_open() is not available');
}
if (!@is_dir('/dev/fd') || @scandir('/dev/fd') === false) {
    die('skip /dev/fd is not available');
}
?>
--FILE--
<?php
require __DIR__ . '/env-marker.inc';
// Replacing a file holds the directory and the target open while the image is encoded. The
// fault-injection build bails out of the save when PHP_VIPS_TEST_SAVE_COPY_BAILOUT=1 (see test 119).
// The child runs its code with -r: a script file would be closed during the bailout and offset the
// count.
$child = <<<'PHP'
[$dir, $name] = array_slice($argv, 1);
$image = Vips\Image::blank(3, 2);
// Warm up, so lazily opened descriptors (libvips modules) are not counted.
$image->writeToFile("$dir/warm.png", Vips\Format::Png);
unlink("$dir/warm.png");
$fds = static fn (): int => count(scandir('/dev/fd'));
$before = $fds();
register_shutdown_function(static function () use ($fds, $before) {
    $leaked = $fds() - $before;
    echo $leaked === 0 ? "no descriptor leak\n" : "descriptors: $leaked\n";
});
putenv('PHP_VIPS_TEST_SAVE_COPY_BAILOUT=1');
$image->writeToFile("$dir/$name", Vips\Format::Png);
echo "unexpected return\n";
PHP;
$dir = sys_get_temp_dir() . '/vips-119b-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);
file_put_contents("$dir/existing.png", 'original');
foreach (['existing.png', 'new.png'] as $name) {
    echo "$name: ", vips_test_child($child, [], [], [$dir, $name], ['libvips.cache_max_ops' => '0']);
}
var_dump(file_get_contents("$dir/existing.png"));
echo implode(' ', array_diff(scandir($dir), ['.', '..'])), "\n";
unlink("$dir/existing.png");
rmdir($dir);
?>
--EXPECT--
existing.png: no descriptor leak
new.png: no descriptor leak
string(8) "original"
existing.png
