--TEST--
A process that used libvips' worker threads exits cleanly: the module stays mapped while they finish
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (!function_exists('proc_open')) {
    die('skip proc_open() is not available');
}
--FILE--
<?php
// Children save an image to every savable format (each save runs a pool of worker threads), then
// exit. PHP unloads shared extensions after MSHUTDOWN; with libvips 8.12, whose vips_shutdown() does
// not wait for its threads, that unmapped code the threads were still unwinding through and the
// child crashed at exit in about a third of the runs.
$child = <<<'PHP'
$img = Vips\Image::fromFile($argv[1] . '/images/p3.jpg');
$loadable = Vips\Vips::loadableFormats();
foreach (Vips\Vips::savableFormats() as $f) {
    $out = $img->writeToString($f);
    if (in_array($f, $loadable, true)) {
        Vips\Image::fromString($out);
    }
}
echo "done\n";
PHP;
$cmd = [PHP_BINARY, '-n', '-d', 'extension_dir=' . ini_get('extension_dir'), '-d', 'extension=libvips',
    '-r', $child, '--', __DIR__];
$results = [];
for ($i = 0; $i < 12; $i++) {
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
    $out = stream_get_contents($pipes[1]);
    $status = proc_close($p);
    $results[] = $status === 0 && $out === "done\n" ? 'ok' : "exit $status: " . trim($out);
}
echo implode("\n", array_unique($results)), "\n";
--EXPECT--
ok
