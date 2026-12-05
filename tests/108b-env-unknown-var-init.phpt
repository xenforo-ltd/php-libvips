--TEST--
A variable nobody has listed, set by PHP code before first use, is not what libvips' initialisation sees
--EXTENSIONS--
libvips
--SKIPIF--
<?php
// The Linux images where the logger is known to work set VIPS_TEST_REQUIRE_GETENV_LOGGER=1: there the
// test must run.
if (getenv('VIPS_TEST_REQUIRE_GETENV_LOGGER') === '1') {
    return;
}
if (!function_exists('proc_open')) {
    die('skip proc_open() is not available');
}
require __DIR__ . '/env-marker.inc';
$dir = sys_get_temp_dir() . '/php-libvips-108b-skip-' . getmypid();
mkdir($dir);
$logger = vips_test_build_getenv_logger($dir, 'getenv-logger.so');
if ($logger === null) {
    vips_test_rmdir($dir);
    die('skip no working C compiler');
}
// The logger must see libvips' own read of VIPSHOME during vips_init(); otherwise preloading is
// blocked here (SIP, say), or does not reach the libraries the extension loads.
$seen = vips_test_getenv_logger_env($logger, $dir) !== null;
vips_test_rmdir($dir);
if (!$seen) {
    die('skip a getenv() logger preloaded into PHP does not see libvips\' reads here');
}
--FILE--
<?php
require __DIR__ . '/env-marker.inc';
$dir = sys_get_temp_dir() . '/php-libvips-108b-' . getmypid();
mkdir($dir);
$logger = vips_test_build_getenv_logger($dir, 'getenv-logger.so');
// Preloaded as works here: with the extension where PHP uses RTLD_DEEPBIND, without it under the
// valgrind job (which runs children under valgrind too).
$preload = $logger !== null ? vips_test_getenv_logger_env($logger, $dir) : null;
var_dump($preload !== null);
$log = "$dir/log.txt";

// Tenant code sets a variable the extension has never heard of, then starts libvips. The logger reads
// that variable itself whenever libvips reads VIPSHOME (during vips_init()), as a library would.
$child = <<<'PHP'
putenv('PHP_VIPS_PROBE_VAR=tenant');
echo count(Vips\Vips::loadableFormats()) > 0 ? "formats\n" : "no formats\n";
getenv('PHP_VIPS_PROBE_END');
// PHP code still sees its own value afterwards.
var_dump(getenv('PHP_VIPS_PROBE_VAR'));
PHP;
echo vips_test_child($child, ['VIPS_TEST_GETENV_LOG' => $log] + ($preload ?? []),
    ['PHP_VIPS_PROBE_VAR']);

$lines = is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : [];
$probes = array_values(array_filter($lines, fn ($l) => str_starts_with($l, 'probe ')));
// libvips' initialisation read VIPSHOME, so the probe ran.
var_dump(count($probes) > 0);
// Neither the probe nor any library during initialisation saw the tenant's value.
var_dump(array_values(array_filter($lines, fn ($l) => str_ends_with($l, 'PHP_VIPS_PROBE_VAR=tenant'))));

vips_test_rmdir($dir);
--EXPECT--
bool(true)
formats
string(6) "tenant"
bool(true)
array(0) {
}
