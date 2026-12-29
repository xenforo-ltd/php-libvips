--TEST--
After repeated pipelines, successful and failing, libvips' own leak check finds no live objects at shutdown
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (!function_exists('proc_open')) {
    die('skip proc_open() is not available');
}
$cmd = [PHP_BINARY, '-n', '-d', 'extension_dir=' . ini_get('extension_dir'), '-d', 'extension=libvips', '-r',
    'echo extension_loaded("libvips") ? "ok\n" : "no\n"; Vips\Vips::memoryStats();'];
$env = getenv();
$env['VIPS_LEAK'] = '1';
$p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, null, $env);
if (!is_resource($p)) {
    die('skip cannot start a PHP subprocess');
}
$out = stream_get_contents($pipes[1]);
proc_close($p);
if (!str_starts_with($out, "ok\n")) {
    die('skip the subprocess cannot load the extension');
}
// libvips prints its VIPS_LEAK report from MSHUTDOWN (vips_shutdown()). Under Homebrew's PHP 8.1 CLI
// it never reaches the output, so the gate cannot see anything there. CI can insist on the gate
// with VIPS_TEST_REQUIRE_LEAK_GATE=1: on PHP 8.2 and later the test then runs (and fails) instead.
if (!str_contains($out, 'memory: high-water mark')
    && !(getenv('VIPS_TEST_REQUIRE_LEAK_GATE') === '1' && PHP_VERSION_ID >= 80200)) {
    die('skip libvips\' VIPS_LEAK report does not reach this PHP\'s output at shutdown (seen with PHP 8.1);'
        . ' VIPS_TEST_REQUIRE_LEAK_GATE=1 makes this a failure on PHP 8.2+');
}
--FILE--
<?php
// A child process runs the loops of tests 101 and 102 with VIPS_LEAK=1: at shutdown (vips_shutdown()
// in MSHUTDOWN) libvips then reports every VipsObject still alive, which the tracked-memory checks
// cannot see (an unreleased operation or header-only image holds no pixel memory).
$child = <<<'PHP'
use Vips\Crop;
use Vips\Direction;
use Vips\Format;
use Vips\Image;

$dir = $argv[1] . '/images/';
$overlay = Image::fromFile($dir . 'alpha.png');
for ($k = 0; $k < 20; $k++) {
    foreach (['quad.jpg', 'quad.png', 'quad.webp', 'anim.gif', 'cmyk-icc.jpg', 'orient-6.jpg'] as $f) {
        $img = Image::fromFile($dir . $f, ['allFrames' => true]);
        $img->thumbnail(40, 30, Crop::Attention, autoOrient: true)->crop(2, 2, 20, 20)->rotate(90)
            ->flip(Direction::Vertical)->composite($overlay, 1, 1)->sharpen()->writeToString(Format::Webp);
        $img->blur(2)->embed(-2, 3, 50, 40)->blur(1)->embed(60, 0, 20, 20, 'white')->writeToString(Format::Webp);
        $img->rotate(30)->multiplyAlpha(0.5)->flatten()->stripMetadata()->pixelAt(0, 0);
        Image::fromString(file_get_contents($dir . $f))->thumbnail(8)->writeToString(Format::Gif);
    }
    $failing = [
        fn () => Image::fromFile($dir . 'blocked.tif'),
        fn () => Image::fromFile($dir . 'huge-header.png'),
        fn () => Image::fromFile($dir . 'anim.gif', ['allFrames' => true, 'maxFrames' => 2]),
        fn () => Image::fromFile($dir . 'quad.png')->writeToString(Format::Jpeg, ['quality' => 500]),
        fn () => Image::fromFile($dir . 'truncated.jpg', ['failOn' => 'truncated'])->thumbnail(64)
            ->writeToString(Format::Png),
        // As PNG on libvips 8.14, whose WebP saver leaks its input pipeline when the input fails.
        fn () => Image::fromFile($dir . 'truncated.jpg', ['failOn' => 'truncated'])->sharpen()
            ->composite($overlay, 1, 1)->writeToString(str_starts_with(Vips\Vips::version(), '8.14.')
                ? Format::Png : Format::Webp),
        function () use ($dir) {
            ini_set('libvips.max_eval_time', '0.01');
            try {
                return Image::fromFile($dir . 'big.png')->rotate(45)->writeToString(Format::Png);
            } finally {
                ini_set('libvips.max_eval_time', '30');
            }
        },
    ];
    foreach ($failing as $case) {
        try {
            $case();
        } catch (\Vips\Exception | ValueError $e) {
        }
    }
}
// libvips' worker threads free their cached pixel buffers just after the call that used them returns
// (vips_thread_shutdown() runs once the worker has told the pipeline it is done), and vips_shutdown()
// does not wait for them before its report: let them finish, so the report sees only what never
// comes back. Bounded: a real leak stays and is reported.
unset($img, $overlay, $failing, $case, $e);
gc_collect_cycles();
$polls = 200 * (float)(getenv('VIPS_TEST_TIME_FACTOR') ?: 1);
for ($i = 0; $i < $polls && Vips\Vips::memoryStats()['allocations'] !== 0; $i++) {
    usleep(10000);
}
echo "child done\n";
PHP;
// The code goes on the command line (-r), so there is no script file to clean up, and stderr goes
// into the same pipe as stdout, so a long leak report cannot fill a pipe nobody reads and block the
// child.
$cmd = [PHP_BINARY, '-n', '-d', 'extension_dir=' . ini_get('extension_dir'), '-d', 'extension=libvips',
    '-d', 'display_errors=stderr', '-r', $child, '--', __DIR__];
$env = getenv();
$env['VIPS_LEAK'] = '1';
$p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, null, $env);
$output = stream_get_contents($pipes[1]);
$status = proc_close($p);

echo "exit status $status\n";
// What VIPS_LEAK always prints; anything else besides the child's own line (live objects, leaked
// memory or files, an error buffer left behind) is a leak.
$summary = '/^(memory: high-water mark |vips_threadset_free: peak of )/';
$report = array_filter(explode("\n", $output), fn (string $line) => $line !== ''
    && $line !== 'child done' && !preg_match($summary, $line));
echo str_contains($output, "child done\n") ? "child done\n" : "child did not finish\n";
echo $report ? "leak report:\n" . implode("\n", $report) . "\n" : "no leak report\n";
// The check ran: libvips printed its summary.
var_dump(str_contains($output, 'memory: high-water mark'));
--EXPECT--
exit status 0
child done
no leak report
bool(true)
