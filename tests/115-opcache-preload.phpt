--TEST--
libvips cannot be used during opcache.preload, and requests after it use it normally
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (!function_exists('proc_open')) {
    die('skip proc_open() is not available');
}
if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
    die('skip preloading as root needs opcache.preload_user');
}
require __DIR__ . '/env-marker.inc';
// opcache is built in from PHP 8.5 and a shared Zend extension before.
$ini = PHP_VERSION_ID >= 80500 ? [] : ['zend_extension' => PHP_EXTENSION_DIR . '/opcache.so'];
if (trim(vips_test_child('echo function_exists("opcache_get_status") ? "yes" : "no";', [], [], [], $ini)) !== 'yes') {
    die('skip opcache is not available');
}
--FILE--
<?php
// The FPM master runs the preload script, in a request of its own, before it forks the workers:
// libvips must not start there, and the environment there is the master's, not a pool's.
require __DIR__ . '/env-marker.inc';
$dir = sys_get_temp_dir() . '/php-libvips-115-' . getmypid();
mkdir($dir);
file_put_contents("$dir/preload.php", <<<'PHP'
<?php
try {
    Vips\Vips::memoryStats();
    $result = 'libvips started';
} catch (Throwable $e) {
    $result = get_class($e) . ': ' . $e->getMessage();
}
file_put_contents(getenv('PRELOAD_OUT'), $result);
function vips_test_preloaded(): bool
{
    return true;
}
PHP);
$ini = ['opcache.enable_cli' => '1', 'opcache.preload' => "$dir/preload.php"];
if (PHP_VERSION_ID < 80500) {
    $ini = ['zend_extension' => PHP_EXTENSION_DIR . '/opcache.so'] + $ini;
}
echo vips_test_child(<<<'PHP'
var_dump(function_exists('vips_test_preloaded'));
echo file_get_contents(getenv('PRELOAD_OUT')), "\n";
echo Vips\Image::blank(3, 2)->width(), "\n";
PHP, ['PRELOAD_OUT' => "$dir/out.txt"], [], [], $ini);
vips_test_rmdir($dir);
--EXPECT--
bool(true)
Vips\Exception: Vips is not available during opcache.preload; use it from requests only
3
