--TEST--
A deflate bomb PNG is refused from its header, quickly and without allocating its pixels
--EXTENSIONS--
libvips
zlib
--INI--
libvips.max_pixels=100000000
libvips.max_total_pixels=100000000
--FILE--
<?php
use Vips\Format;
use Vips\Image;
use Vips\LimitExceededException;
use Vips\Vips;

// 20000x20000 1-bit greyscale, all zero: about 50 KB that inflate to 50 MB of rows and 400 MB of
// 8-bit pixels. The limits (16384 wide, 100 megapixels here) refuse it from the header.
// VIPS_TEST_TIME_FACTOR scales the time bounds for slow (ASan, valgrind) builds.
$factor = (float)(getenv('VIPS_TEST_TIME_FACTOR') ?: 1);
$data = file_get_contents(__DIR__ . '/images/bomb-deflate.png');
var_dump(strlen($data) < 100000);
$t = hrtime(true);
foreach ([
    'fromString' => fn () => Image::fromString($data),
    'fromFile' => fn () => Image::fromFile(__DIR__ . '/images/bomb-deflate.png'),
    'allFrames' => fn () => Image::fromString($data, ['allFrames' => true]),
] as $name => $load) {
    try {
        $load()->thumbnail(16)->writeToString(Format::Png);
        echo "$name: decoded\n";
    } catch (LimitExceededException $e) {
        echo "$name: ", get_class($e), ': ', $e->getMessage(), "\n";
    }
}
$elapsed = (hrtime(true) - $t) / 1e9;
echo $elapsed < 1 * $factor ? "under 1 s\n" : "took $elapsed s\n";
$high = Vips::memoryStats()['memoryHighwater'];
echo $high < 10 * 1024 * 1024 ? "highwater under 10 MB\n" : "highwater $high bytes\n";

// The same kind of bomb within the limits (16384x6000, 98 megapixels, 12 KB; the default 50 megapixels
// would refuse it, so this test raises them to 100): thumbnail()
// streams it through a small window instead of holding the 98 MB of pixels. How small depends on
// libvips' PNG decoder: about 25 MB with libpng (bound 64 MB), about 80 MB with libspng, as Ubuntu
// 24.04 and Debian 13 build it (bound 96 MB, still below the frame's own 98 MB). libspng is told
// apart by its message for a PNG whose IHDR checksum is wrong.
$spng = false;
$damaged = file_get_contents(__DIR__ . '/images/alpha.png');
$damaged[32] = "\xd9";
foreach ([[], ['failOn' => 'warning']] as $options) {
    try {
        Image::fromString($damaged, $options)->crop(0, 0, 4, 4)->width();
    } catch (\Vips\Exception $e) {
        $spng = $spng || str_contains($e->getMessage(), 'pngload_source: invalid chunk checksum');
    }
}
$bound = ($spng ? 96 : 64) * 1024 * 1024;
$chunk = fn (string $type, string $data) => pack('N', strlen($data)) . $type . $data
    . pack('N', crc32($type . $data));
$rows = str_repeat("\0", 6000 * (1 + 16384 / 8));
$inside = "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', 16384, 6000, 1, 0, 0, 0, 0))
    . $chunk('IDAT', gzcompress($rows, 9)) . $chunk('IEND', '');
unset($rows);
$t = hrtime(true);
$thumb = Image::fromString($inside)->thumbnail(16);
echo $thumb->width(), 'x', $thumb->height(), ' ', json_encode($thumb->pixelAt(0, 0)), "\n";
$elapsed = (hrtime(true) - $t) / 1e9;
echo $elapsed < 5 * $factor ? "under 5 s\n" : "took $elapsed s\n";
$high = Vips::memoryStats()['memoryHighwater'];
echo $high < $bound ? "highwater under the bound for this PNG decoder\n" : "highwater $high bytes\n";
--EXPECTF--
bool(true)
fromString: Vips\LimitExceededException: %s
fromFile: Vips\LimitExceededException: %s
allFrames: Vips\LimitExceededException: %s
under 1 s
highwater under 10 MB
16x6 {"red":0,"green":0,"blue":0,"alpha":255}
under 5 s
highwater under the bound for this PNG decoder
