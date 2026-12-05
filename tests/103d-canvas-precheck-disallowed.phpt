--TEST--
The canvas pre-check skips formats libvips.loaders does not allow, so they fail as unsupported, not over the limits
--EXTENSIONS--
libvips
--INI--
libvips.loaders=jpeg,png
--FILE--
<?php
use Vips\Image;
use Vips\Vips;

// A simple-format lossless WebP (VP8L, no VP8X) declaring $w x $h; its image data is for 1x1.
function webp_lossless(int $w, int $h): string
{
    $vp8l = "\x2f" . pack('V', ($w - 1) | (($h - 1) << 14)) . "\x07\x10\x11\xfd\x0f\x44\x44\xff\x03";
    return 'RIFF' . pack('V', 12 + strlen($vp8l)) . 'WEBPVP8L' . pack('V', strlen($vp8l)) . $vp8l;
}

// A GIF with a logical screen of $w x $h and one 1x1 frame at the origin.
function gif(int $w, int $h): string
{
    return 'GIF89a' . pack('vvCCC', $w, $h, 0x80, 0, 0) . "\0\0\0\xff\xff\xff"
        . "\x2c" . pack('vvvvC', 0, 0, 1, 1, 0) . "\x02\x02\x44\x01\x00\x3b";
}

Vips::memoryStats();
foreach ([
    'WebP 16383x16383' => fn () => Image::fromString(webp_lossless(16383, 16383)),
    'GIF 2000x2000, maxPixels option' => fn () => Image::fromString(gif(2000, 2000), ['maxPixels' => 1000]),
] as $name => $load) {
    $before = Vips::memoryStats()['memoryHighwater'];
    try {
        $load();
        echo "$name: loaded\n";
    } catch (\Vips\Exception $e) {
        echo "$name: ", get_class($e), "\n";
    }
    $rise = Vips::memoryStats()['memoryHighwater'] - $before;
    echo $rise < 1024 * 1024 ? "highwater rose under 1 MB\n" : "highwater rose $rise bytes\n";
}
?>
--EXPECT--
WebP 16383x16383: Vips\UnsupportedFormatException
highwater rose under 1 MB
GIF 2000x2000, maxPixels option: Vips\UnsupportedFormatException
highwater rose under 1 MB
