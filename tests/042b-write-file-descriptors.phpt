--TEST--
Image::writeToFile() leaks no file descriptors or temporary files, with the operation cache on
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (!@is_dir('/dev/fd') || @scandir('/dev/fd') === false) {
    die('skip /dev/fd is not available');
}
--INI--
libvips.cache_max_ops=100
libvips.savers=png,webp,gif
--FILE--
<?php
use Vips\Format;
use Vips\Image;

function open_fds(): int
{
    return count(scandir('/dev/fd'));
}

$dir = sys_get_temp_dir() . '/vips-042b-' . bin2hex(random_bytes(8));
mkdir($dir);
register_shutdown_function(function () use ($dir) {
    foreach (scandir($dir) as $f) {
        if ($f !== '.' && $f !== '..') {
            @unlink("$dir/$f");
        }
    }
    @rmdir($dir);
});

$quad = Image::fromFile(__DIR__ . '/images/quad.png');
$anim = Image::fromFile(__DIR__ . '/images/anim.gif');
$broken = Image::fromFile(__DIR__ . '/images/truncated.jpg', ['failOn' => 'truncated']);
$attempts = [
    fn () => $quad->writeToFile("$dir/a.png"),
    fn () => $quad->writeToFile("$dir/a.png", Format::Webp),
    fn () => $anim->writeToFile("$dir/b.gif"),
    fn () => $quad->writeToFile("$dir/c.jpg", Format::Jpeg),          // not allowed
    fn () => $broken->writeToFile("$dir/d.png", Format::Png),         // fails while encoding
    fn () => $broken->writeToFile("$dir/a.png", Format::Png),         // the same, over an existing file
    fn () => $quad->writeToFile("$dir/missing/e.png", Format::Png),   // no such directory
    fn () => $quad->writeToFile($dir, Format::Png),                   // a directory
    fn () => $quad->writeToFile("compress.zlib://$dir/f.png.gz", Format::Png),
];

// Warm up once so lazily opened descriptors (libvips modules, caches) are not counted.
foreach ($attempts as $attempt) {
    try {
        $attempt();
    } catch (Throwable) {
    }
}
gc_collect_cycles();
$before = open_fds();

$failures = 0;
for ($i = 0; $i < 100; $i++) {
    foreach ($attempts as $attempt) {
        try {
            $attempt();
        } catch (Throwable) {
            $failures++;
        }
    }
}
gc_collect_cycles();
$after = open_fds();
echo "failures: $failures\n";
echo $after <= $before ? "no descriptor leak\n" : "leaked " . ($after - $before) . " descriptors\n";
echo implode(' ', array_diff(scandir($dir), ['.', '..'])), "\n";
--EXPECT--
failures: 500
no descriptor leak
a.png b.gif f.png.gz
