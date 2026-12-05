--TEST--
Default limits reject a huge declared size (from the header, quickly) and too many frames
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;

// Start libvips first: its one-time initialisation (which includes an AV1 encode and decode) is not
// what is timed here, and takes seconds under valgrind.
Vips\Vips::memoryStats();
$start = hrtime(true);
try {
    Image::fromString(file_get_contents(__DIR__ . '/images/huge-header.png'));
    echo "loaded\n";
} catch (Vips\LimitExceededException $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
var_dump((hrtime(true) - $start) / 1e9 < 1.0);

try {
    Image::fromString(file_get_contents(__DIR__ . '/images/many-frames.gif'));
    echo "loaded\n";
} catch (Vips\LimitExceededException $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}

// Loading only the first frame does not count the others.
echo Image::fromString(file_get_contents(__DIR__ . '/images/many-frames.gif'), ['allFrames' => false])->frames(), "\n";
--EXPECT--
Vips\LimitExceededException: Image width 30000 exceeds the limit of 16384
bool(true)
Vips\LimitExceededException: Image frame count 1500 exceeds the limit of 1000
1
