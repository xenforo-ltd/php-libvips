--TEST--
libvips takes its settings from the environment at the process's first request start, not from putenv()
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (!function_exists('proc_open')) {
    die('skip proc_open() is not available');
}
--FILE--
<?php
require __DIR__ . '/env-marker.inc';
$vars = ['VIPS_CONCURRENCY', 'VIPS_DISC_THRESHOLD', 'VIPS_MAX_COORD', 'VIPS_BLOCK_UNTRUSTED', 'VIPS_UNLIMITED',
    'VIPS_MAX_THREADS', 'VIPS_INFO', 'VIPS_WARNING'];

// Prints what libvips uses (from phpinfo()), then whether a 300 x 300 image can be made (it cannot
// with a coordinate limit of 200), then the formats.
$report = <<<'PHP'
function vips_report(): void {
    ob_start();
    phpinfo(INFO_MODULES);
    // Plain string functions: PCRE's JIT reads past the end of the subject, which valgrind reports.
    foreach (explode("\n", ob_get_clean()) as $line) {
        foreach (['concurrency', 'disc threshold', 'max coordinate'] as $k) {
            if (str_starts_with($line, "libvips $k => ")) {
                echo "$k=", substr($line, strlen("libvips $k => ")), "\n";
            }
        }
    }
    try {
        echo 'blank: ', Vips\Image::blank(300, 300)->width(), "\n";
    } catch (Throwable $e) {
        echo 'blank: ', get_class($e), "\n";
    }
    echo 'formats: ', implode(',', array_map(fn ($f) => $f->name, Vips\Vips::loadableFormats())), "\n";
}
PHP;

// Nothing set anywhere.
$plain = vips_test_child("$report Vips\\Vips::memoryStats(); vips_report();", [], $vars);

// PHP code sets every variable before the first libvips call: nothing changes, and getenv() still
// shows PHP code its own values.
$tenant = vips_test_child($report . <<<'PHP'
putenv('VIPS_CONCURRENCY=7');
putenv('VIPS_DISC_THRESHOLD=1k');
putenv('VIPS_MAX_COORD=200');
putenv('VIPS_BLOCK_UNTRUSTED=1');
putenv('VIPS_UNLIMITED=1');
putenv('VIPS_MAX_THREADS=5');
putenv('VIPS_INFO=1');
putenv('VIPS_WARNING=1');
Vips\Vips::memoryStats();
vips_report();
echo getenv('VIPS_CONCURRENCY'), getenv('VIPS_MAX_COORD'), "\n";
PHP, [], $vars);
var_dump($tenant === $plain . "7200\n");

// The administrator's environment is honoured.
$admin = vips_test_child($report . <<<'PHP'
Vips\Vips::memoryStats();
// Set after startup, the coordinate limit (read on every use from libvips 8.16) stays as it was.
putenv('VIPS_MAX_COORD=200');
vips_report();
PHP, ['VIPS_CONCURRENCY' => '3', 'VIPS_DISC_THRESHOLD' => '2m', 'VIPS_MAX_COORD' => '5000'],
    array_diff($vars, ['VIPS_CONCURRENCY', 'VIPS_DISC_THRESHOLD', 'VIPS_MAX_COORD']));
echo $admin;
echo strpos($plain, "disc threshold=104857600\n") !== false ? "plain threshold is the default\n" : $plain;
--EXPECTF--
bool(true)
concurrency=3
disc threshold=2097152
max coordinate=%r(5000|10000000)%r
blank: 300
formats: %s
plain threshold is the default
