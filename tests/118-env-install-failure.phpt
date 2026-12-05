--TEST--
A failed environment installation leaves the environment unchanged and refuses initialisation
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (getenv('VIPS_TEST_REQUIRE_ENV_INSTALL_FAILURE') !== '1') {
    die('skip requires a build with PHP_VIPS_TEST_ENV_INSTALL_FAILURE');
}
?>
--ENV--
VIPS_MAX_THREADS=4
VIPS_CONCURRENCY=2
--FILE--
<?php
// The administrator's log says why.
$log = sys_get_temp_dir() . '/php-libvips-' . basename(__FILE__, '.php') . '-' . getmypid() . '.log';
ini_set('error_log', $log);
putenv('VIPS_MAX_THREADS=3');
putenv('VIPS_CONCURRENCY=1');
for ($i = 0; $i < 2; $i++) {
    try {
        Vips\Image::blank(3, 2);
        echo "initialised\n";
    } catch (Vips\Exception $e) {
        echo $e->getMessage(), "\n";
    }
}
echo getenv('VIPS_MAX_THREADS'), '/', getenv('VIPS_CONCURRENCY'), "\n";
foreach (file($log, FILE_IGNORE_NEW_LINES) as $line) {
    echo preg_replace('/^\[[^]]*\] /', '', $line), "\n";
}
unlink($log);
?>
--EXPECT--
Unable to install the libvips startup environment: out of memory
Unable to install the libvips startup environment: out of memory
3/1
php-libvips: Unable to install the libvips startup environment: out of memory; refusing to use libvips
