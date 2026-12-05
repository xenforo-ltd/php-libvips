--TEST--
Image::fromFile() leaks no file descriptors on success or failure
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (!@is_dir('/dev/fd') || @scandir('/dev/fd') === false) {
    die('skip /dev/fd is not available');
}
--FILE--
<?php
use Vips\Image;

function open_fds(): int
{
    return count(scandir('/dev/fd'));
}

$images = __DIR__ . '/images';
$attempts = [
    fn() => Image::fromFile("$images/quad.png"),
    fn() => Image::fromFile("$images/anim.gif"),
    fn() => Image::fromFile("$images/quad.jpg")->width(),
    fn() => Image::fromFile("$images/garbage.bin"),
    fn() => Image::fromFile("$images/quad.png", ['maxWidth' => 1]),
    fn() => Image::fromFile("$images/quad.png", ['nope' => 1]),
    fn() => Image::fromFile("$images/blocked.tif"),
    fn() => Image::fromFile("$images/does-not-exist.png"),
    fn() => Image::fromFile($images),
    fn() => Image::fromFile('data:,garbage'),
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

$loaded = 0;
for ($i = 0; $i < 300; $i++) {
    foreach ($attempts as $attempt) {
        try {
            $result = $attempt();
            $loaded += $result instanceof Image ? 1 : 0;
            unset($result);
        } catch (Throwable) {
        }
    }
}
gc_collect_cycles();
echo 'loaded: ', $loaded, "\n";
echo 'after 300 rounds: ', open_fds() - $before, "\n";

// A loaded Image holds no descriptor: the file is read into memory and closed.
$kept = [];
for ($i = 0; $i < 20; $i++) {
    $kept[] = Image::fromFile("$images/anim.gif");
}
echo 'while 20 are held: ', open_fds() - $before, "\n";
unset($kept);
gc_collect_cycles();
echo 'after freeing them: ', open_fds() - $before, "\n";
--EXPECT--
loaded: 600
after 300 rounds: 0
while 20 are held: 0
after freeing them: 0
