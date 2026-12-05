--TEST--
Image::fromFile() reports paths it cannot open, without a PHP warning
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;

$missing = __DIR__ . '/images/does-not-exist.png';
foreach ([$missing, __DIR__ . '/images', ''] as $path) {
    try {
        Image::fromFile($path);
        echo "loaded\n";
    } catch (Vips\Exception $e) {
        echo get_class($e), ': ', str_replace(__DIR__, 'DIR', $e->getMessage()), "\n";
    }
}

// Long paths are cut to 200 bytes in the message; URLs show only their scheme (a data: URI is
// all payload, a URL may carry credentials).
$long = __DIR__ . '/' . str_repeat('x', 300) . '.png';
$cases = [
    $long => "Unable to open '" . substr($long, 0, 200) . "...'",
    'data:' . str_repeat('A', 5000) => "Unable to open 'data:...'",
    'php://filter/resource=/nonexistent/' . str_repeat('A', 300) => "Unable to open 'php://...'",
];
foreach ($cases as $path => $expected) {
    try {
        Image::fromFile($path);
        echo "loaded\n";
    } catch (Vips\Exception $e) {
        echo $e->getMessage() === $expected ? 'ok' : 'WRONG: ' . $e->getMessage(), "\n";
    }
}

try {
    Image::fromFile("a\0b");
} catch (ValueError $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}

try {
    Image::fromFile(__DIR__ . '/images/quad.png', ['nope' => 1]);
} catch (ValueError $e) {
    echo get_class($e), "\n";
}
--EXPECT--
Vips\Exception: Unable to open 'DIR/images/does-not-exist.png'
Vips\Exception: Unable to open 'DIR/images'
Vips\Exception: Unable to open ''
ok
ok
ok
ValueError: Vips\Image::fromFile(): Argument #1 ($path) must not contain any null bytes
ValueError
