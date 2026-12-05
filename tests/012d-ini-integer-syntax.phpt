--TEST--
Integer INI settings take a non-negative integer with an optional K/M/G suffix, nothing else
--SKIPIF--
<?php
if (!extension_loaded('libvips')) die('skip libvips not loaded');
--FILE--
<?php
// Each value runs in its own process: an invalid one must warn at startup and keep the default.
$run = function (string $value): void {
    $cmd = escapeshellarg(PHP_BINARY) . ' -n'
        . ' -d extension_dir=' . escapeshellarg(ini_get('extension_dir')) . ' -d extension=libvips'
        . ' -d display_errors=1 -d html_errors=0 -d log_errors=0'
        . ' -d ' . escapeshellarg('libvips.max_width=' . $value)
        . ' -r ' . escapeshellarg('echo ini_get("libvips.max_width"), "\n";') . ' 2>&1';
    echo '[', $value, '] ', trim((string) shell_exec($cmd)), "\n";
};
foreach (['abc', '16x', '-1', '', '1.5', '99999999999999999999', '9999999999G', '16k', '2M', '0'] as $v) {
    $run($v);
}
--EXPECT--
[abc] Warning: PHP Startup: libvips.max_width: invalid value "abc" ignored, using the default in Unknown on line 0
16384
[16x] Warning: PHP Startup: libvips.max_width: invalid value "16x" ignored, using the default in Unknown on line 0
16384
[-1] Warning: PHP Startup: libvips.max_width: invalid value "-1" ignored, using the default in Unknown on line 0
16384
[] Warning: PHP Startup: libvips.max_width: invalid value "" ignored, using the default in Unknown on line 0
16384
[1.5] Warning: PHP Startup: libvips.max_width: invalid value "1.5" ignored, using the default in Unknown on line 0
16384
[99999999999999999999] Warning: PHP Startup: libvips.max_width: invalid value "99999999999999999999" ignored, using the default in Unknown on line 0
16384
[9999999999G] Warning: PHP Startup: libvips.max_width: invalid value "9999999999G" ignored, using the default in Unknown on line 0
16384
[16k] 16k
[2M] 2M
[0] 0