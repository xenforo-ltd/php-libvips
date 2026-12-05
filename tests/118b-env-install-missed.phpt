--TEST--
A swap that does not reach the environment libc reads is detected: initialisation is refused
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (getenv('VIPS_TEST_REQUIRE_ENV_INSTALL_FAILURE') !== '1') {
    die('skip requires a build with PHP_VIPS_TEST_ENV_INSTALL_FAILURE');
}
?>
--ENV--
PHP_VIPS_TEST_ENV_MISSED=1
--FILE--
<?php
// The administrator's log says why.
$log = sys_get_temp_dir() . '/php-libvips-' . basename(__FILE__, '.php') . '-' . getmypid() . '.log';
ini_set('error_log', $log);
// The fault-injection build installs the startup environment into a variable libc does not read
// (as a copy-relocated environ under RTLD_DEEPBIND would), so the sentinel check fails. PHP code
// cannot make it pass: the sentinel's name and value are both random (a guess at the old fixed name).
putenv('PHP_VIPS_ENV_SENTINEL=guess');
putenv('PHP_VIPS_TEST_ENV_MISSED=0');
for ($i = 0; $i < 2; $i++) {
    try {
        Vips\Image::blank(3, 2);
        echo "initialised\n";
    } catch (Vips\Exception $e) {
        echo $e->getMessage(), "\n";
    }
}
echo getenv('PHP_VIPS_ENV_SENTINEL'), '/', getenv('PHP_VIPS_TEST_ENV_MISSED'), "\n";
foreach (file($log, FILE_IGNORE_NEW_LINES) as $line) {
    echo preg_replace('/^\[[^]]*\] /', '', $line), "\n";
}
unlink($log);
?>
--EXPECT--
Unable to install the libvips startup environment: the environment libc reads did not change
Unable to install the libvips startup environment: the environment libc reads did not change
guess/0
php-libvips: Unable to install the libvips startup environment: the environment libc reads did not change; refusing to use libvips
