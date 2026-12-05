--TEST--
Image::writeToString() releases its output blob on a Zend allocation bailout
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (getenv('VIPS_TEST_REQUIRE_SAVE_COPY_FAILURE') !== '1') {
    die('skip requires a build with PHP_VIPS_TEST_SAVE_COPY_FAILURE');
}
?>
--INI--
libvips.cache_max_ops=0
--ENV--
PHP_VIPS_TEST_SAVE_COPY_BAILOUT=1
--FILE--
<?php
$image = Vips\Image::blank(3, 2);
$before = Vips\Vips::memoryStats()['allocations'];
register_shutdown_function(static function () use ($before) {
    echo 'Retained allocations: ', Vips\Vips::memoryStats()['allocations'] - $before, "\n";
});
$image->writeToString(Vips\Format::Png);
echo "Unexpected return\n";
?>
--EXPECT--
Retained allocations: 0
