--TEST--
.user.ini (per-directory config) can tighten but never loosen libvips.max_eval_time / libvips.fail_on
--SKIPIF--
<?php
if (!extension_loaded('libvips')) die('skip libvips not loaded');
if (!is_executable(dirname(PHP_BINARY) . '/php-cgi')) die('skip php-cgi not available');
--INI--
libvips.max_eval_time=10
libvips.fail_on=error
--FILE--
<?php
$cgi = dirname(PHP_BINARY) . '/php-cgi';
// A fresh directory per run (PIDs get reused); --CLEAN-- finds it through the marker file.
$dir = sys_get_temp_dir() . '/vips-userini-' . bin2hex(random_bytes(8));
mkdir($dir);
file_put_contents(__DIR__ . '/012b-ini-user-ini-cannot-loosen.dir', $dir);
file_put_contents("$dir/t.php", '<?php
echo ini_get("libvips.max_eval_time"), " ", ini_get("libvips.fail_on"), "\n";
var_dump(ini_set("libvips.max_eval_time", "20"), ini_set("libvips.fail_on", "none"));
');
$run = function (string $userIni) use ($cgi, $dir) {
    file_put_contents("$dir/.user.ini", $userIni);
    $cmd = 'env -i REDIRECT_STATUS=1 REQUEST_METHOD=GET DOCUMENT_ROOT=' . escapeshellarg($dir) . ' SCRIPT_FILENAME=' . escapeshellarg("$dir/t.php") . ' ' . escapeshellarg($cgi) . ' -q -n'
        . ' -d extension_dir=' . escapeshellarg(ini_get('extension_dir'))
        . ' -d extension=libvips -d libvips.max_eval_time=10 -d libvips.fail_on=error'
        . ' -d user_ini.cache_ttl=0' . ' 2>&1';
    echo preg_replace('/\A.*?\r?\n\r?\n/s', '', (string) shell_exec($cmd));
};
echo "loosen:\n";
$run("libvips.max_eval_time=0\nlibvips.fail_on=none\n");
echo "tighten:\n";
$run("libvips.max_eval_time=5\nlibvips.fail_on=warning\n");
// Not a plain decimal number: refused, so the master value stays. NaN in particular must never get
// past the tighten-only check (every comparison with it is false).
echo "nan:\n";
$run("libvips.max_eval_time=nan\n");
echo "exponent:\n";
$run("libvips.max_eval_time=5e0\n");
--CLEAN--
<?php
$marker = __DIR__ . '/012b-ini-user-ini-cannot-loosen.dir';
$dir = @file_get_contents($marker);
if (is_string($dir) && str_starts_with($dir, sys_get_temp_dir() . '/vips-userini-') && is_dir($dir)) {
    @unlink("$dir/.user.ini");
    @unlink("$dir/t.php");
    @rmdir($dir);
}
@unlink($marker);
?>
--EXPECT--
loosen:
10 error
bool(false)
bool(false)
tighten:
5 warning
bool(false)
bool(false)
nan:
10 error
bool(false)
bool(false)
exponent:
10 error
bool(false)
bool(false)
