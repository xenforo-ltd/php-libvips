--TEST--
A WebP canvas over the limits is refused from its VP8X, VP8L or VP8 header, before libvips allocates it
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;
use Vips\LimitExceededException;
use Vips\Vips;

// libvips' WebP loader allocates the whole canvas (4 bytes a pixel) when it reads the header of any
// WebP, so a 16383x16383 canvas cost about 1 GB before the limits were checked.

// An animated WebP: a VP8X canvas of $w x $h and $frames frames, each a 1x1 lossless image.
function webp_anim(int $w, int $h, int $frames): string
{
    $le24 = fn (int $v) => substr(pack('V', $v), 0, 3);
    $chunk = fn (string $type, string $data) => $type . pack('V', strlen($data)) . $data;
    $pixel = $chunk('VP8L', "\x2f\x00\x00\x00\x00\x07\x10\x11\xfd\x0f\x44\x44\xff\x03");
    $body = $chunk('VP8X', "\x02\0\0\0" . $le24($w - 1) . $le24($h - 1)) . $chunk('ANIM', "\0\0\0\0\0\0");
    for ($i = 0; $i < $frames; $i++) {
        $body .= $chunk('ANMF', $le24(0) . $le24(0) . $le24(0) . $le24(0) . $le24(100) . "\0" . $pixel);
    }
    return 'RIFF' . pack('V', 4 + strlen($body)) . 'WEBP' . $body;
}

// A simple-format lossless WebP (VP8L, no VP8X) declaring $w x $h; its image data is for 1x1.
function webp_lossless(int $w, int $h): string
{
    $vp8l = "\x2f" . pack('V', ($w - 1) | (($h - 1) << 14)) . "\x07\x10\x11\xfd\x0f\x44\x44\xff\x03";
    return 'RIFF' . pack('V', 12 + strlen($vp8l)) . 'WEBPVP8L' . pack('V', strlen($vp8l)) . $vp8l;
}

// A simple-format lossy WebP (VP8 , no VP8X): libvips' 16x16 lossy WebP with the frame size in its
// key frame header changed to $w x $h.
function webp_lossy(int $w, int $h): string
{
    static $vp8 = null;
    if ($vp8 === null) {
        $d = Image::blank(16, 16)->writeToString(\Vips\Format::Webp);
        for ($pos = 12; $pos + 8 <= strlen($d); $pos += 8 + $n + ($n & 1)) {
            $n = unpack('V', substr($d, $pos + 4, 4))[1];
            if (substr($d, $pos, 4) === 'VP8 ') {
                $vp8 = substr($d, $pos + 8, $n);
            }
        }
    }
    // 3-byte frame tag, start code 9d 01 2a, then width and height (14 bits each, 16-bit LE).
    $v = substr_replace($vp8, pack('vv', $w, $h), 6, 4);
    $pad = strlen($v) & 1 ? "\0" : '';
    return 'RIFF' . pack('V', 12 + strlen($v) + strlen($pad)) . 'WEBPVP8 ' . pack('V', strlen($v)) . $v . $pad;
}

Vips::memoryStats();
$data = webp_anim(16383, 16383, 3);
var_dump(strlen($data) < 200);
$path = __DIR__ . '/103b-canvas.webp';
file_put_contents($path, $data);

foreach ([
    'fromString' => fn () => Image::fromString($data),
    'fromFile' => fn () => Image::fromFile($path),
    'first frame only' => fn () => Image::fromString($data, ['allFrames' => false]),
    'maxWidth option' => fn () => Image::fromString(webp_anim(2000, 10, 3), ['maxWidth' => 1999]),
    'maxPixels option' => fn () => Image::fromString(webp_anim(100, 100, 3), ['maxPixels' => 9999]),
    // 500 MB, then 1 GB: each raised the high-water mark before the pre-check read these formats.
    'lossy (VP8 ) 16383x8000' => fn () => Image::fromString(webp_lossy(16383, 8000)),
    'lossless (VP8L) 16383x16383' => fn () => Image::fromString(webp_lossless(16383, 16383)),
    'lossless (VP8L), maxHeight option' => fn () => Image::fromString(webp_lossless(1, 3000), ['maxHeight' => 2999]),
] as $name => $load) {
    $before = Vips::memoryStats()['memoryHighwater'];
    try {
        $load();
        echo "$name: loaded\n";
    } catch (LimitExceededException $e) {
        echo "$name: ", get_class($e), ': ', $e->getMessage(), "\n";
    }
    $rise = Vips::memoryStats()['memoryHighwater'] - $before;
    echo $rise < 1024 * 1024 ? "highwater rose under 1 MB\n" : "highwater rose $rise bytes\n";
}

// Within the limits the same file loads.
$img = Image::fromString(webp_anim(2000, 10, 3), ['maxWidth' => 2000]);
echo $img->width(), 'x', $img->height(), ' ', $img->frames(), "\n";
foreach ([webp_lossy(16, 16), webp_lossless(1, 1)] as $d) {
    $img = Image::fromString($d);
    echo $img->width(), 'x', $img->height(), "\n";
}
--CLEAN--
<?php
@unlink(__DIR__ . '/103b-canvas.webp');
--EXPECT--
bool(true)
fromString: Vips\LimitExceededException: Image size 16383x16383 exceeds the limit of 50000000 pixels
highwater rose under 1 MB
fromFile: Vips\LimitExceededException: Image size 16383x16383 exceeds the limit of 50000000 pixels
highwater rose under 1 MB
first frame only: Vips\LimitExceededException: Image size 16383x16383 exceeds the limit of 50000000 pixels
highwater rose under 1 MB
maxWidth option: Vips\LimitExceededException: Image width 2000 exceeds the limit of 1999
highwater rose under 1 MB
maxPixels option: Vips\LimitExceededException: Image size 100x100 exceeds the limit of 9999 pixels
highwater rose under 1 MB
lossy (VP8 ) 16383x8000: Vips\LimitExceededException: Image size 16383x8000 exceeds the limit of 50000000 pixels
highwater rose under 1 MB
lossless (VP8L) 16383x16383: Vips\LimitExceededException: Image size 16383x16383 exceeds the limit of 50000000 pixels
highwater rose under 1 MB
lossless (VP8L), maxHeight option: Vips\LimitExceededException: Image height 3000 exceeds the limit of 2999
highwater rose under 1 MB
2000x10 3
16x16
1x1
