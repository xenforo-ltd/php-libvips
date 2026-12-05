--TEST--
libvips.max_eval_time takes a plain non-negative decimal number, nothing else, at startup and at runtime
--SKIPIF--
<?php
if (!extension_loaded('libvips')) die('skip libvips not loaded');
--INI--
libvips.max_eval_time=30
--FILE--
<?php
// No NaN or infinity (NaN compares false with everything, so it would slip past the tighten-only
// check), no hex float, no exponent (1e999 is infinity, 1e-400 is 0: unlimited), no sign, no junk.
$invalid = ['nan', 'NAN', 'inf', '-inf', 'INF', 'infinity', '1e999', '1e-400', '1e1', '0x1p3', '0x10', '5abc', '',
    ' ', '.', '-1', '-0', '+5', '5.5.5', '1,5', str_repeat('9', 400), '0.' . str_repeat('0', 400) . '1'];

echo "runtime:\n";
foreach ($invalid as $v) {
    echo '[', strlen($v) > 20 ? substr($v, 0, 8) . '...' : $v, '] ';
    var_dump(ini_set('libvips.max_eval_time', $v));
}
var_dump(ini_get('libvips.max_eval_time'));
foreach (['29.5', '20.', ' 10 ', '.5', '0.001'] as $v) {
    echo '[', $v, '] ', var_export(ini_set('libvips.max_eval_time', $v), true), "\n";
}

// Each startup value runs in its own process: an invalid one must warn and keep the default.
echo "startup:\n";
$run = function (string $value): void {
    $cmd = escapeshellarg(PHP_BINARY) . ' -n'
        . ' -d extension_dir=' . escapeshellarg(ini_get('extension_dir')) . ' -d extension=libvips'
        . ' -d display_errors=1 -d html_errors=0 -d log_errors=0'
        . ' -d ' . escapeshellarg('libvips.max_eval_time=' . $value)
        . ' -r ' . escapeshellarg('echo ini_get("libvips.max_eval_time"), "\n";') . ' 2>&1';
    $out = trim((string) shell_exec($cmd));
    if (strlen($value) > 20) {
        [$value, $out] = [substr($value, 0, 8) . '...', str_replace($value, '<long>', $out)];
    }
    echo '[', $value, '] ', $out, "\n";
};
foreach (['nan', 'inf', '1e999', '1e-400', '1e1', '0x1p3', '5abc', '-1', str_repeat('9', 400),
    '0.' . str_repeat('0', 400) . '1', '2.5', '0', '0.0'] as $v) {
    $run($v);
}
--EXPECT--
runtime:
[nan] bool(false)
[NAN] bool(false)
[inf] bool(false)
[-inf] bool(false)
[INF] bool(false)
[infinity] bool(false)
[1e999] bool(false)
[1e-400] bool(false)
[1e1] bool(false)
[0x1p3] bool(false)
[0x10] bool(false)
[5abc] bool(false)
[] bool(false)
[ ] bool(false)
[.] bool(false)
[-1] bool(false)
[-0] bool(false)
[+5] bool(false)
[5.5.5] bool(false)
[1,5] bool(false)
[99999999...] bool(false)
[0.000000...] bool(false)
string(2) "30"
[29.5] '30'
[20.] '29.5'
[ 10 ] '20.'
[.5] ' 10 '
[0.001] '.5'
startup:
[nan] Warning: PHP Startup: libvips.max_eval_time: invalid value "nan" ignored, using the default in Unknown on line 0
60
[inf] Warning: PHP Startup: libvips.max_eval_time: invalid value "inf" ignored, using the default in Unknown on line 0
60
[1e999] Warning: PHP Startup: libvips.max_eval_time: invalid value "1e999" ignored, using the default in Unknown on line 0
60
[1e-400] Warning: PHP Startup: libvips.max_eval_time: invalid value "1e-400" ignored, using the default in Unknown on line 0
60
[1e1] Warning: PHP Startup: libvips.max_eval_time: invalid value "1e1" ignored, using the default in Unknown on line 0
60
[0x1p3] Warning: PHP Startup: libvips.max_eval_time: invalid value "0x1p3" ignored, using the default in Unknown on line 0
60
[5abc] Warning: PHP Startup: libvips.max_eval_time: invalid value "5abc" ignored, using the default in Unknown on line 0
60
[-1] Warning: PHP Startup: libvips.max_eval_time: invalid value "-1" ignored, using the default in Unknown on line 0
60
[99999999...] Warning: PHP Startup: libvips.max_eval_time: invalid value "<long>" ignored, using the default in Unknown on line 0
60
[0.000000...] Warning: PHP Startup: libvips.max_eval_time: invalid value "<long>" ignored, using the default in Unknown on line 0
60
[2.5] 2.5
[0] 0
[0.0] 0.0
