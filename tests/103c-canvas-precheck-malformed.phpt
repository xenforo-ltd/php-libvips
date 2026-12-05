--TEST--
The WebP and GIF canvas pre-check reads truncated and inconsistent headers safely
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;
use Vips\LimitExceededException;

// $vp8x_extra pads the VP8X chunk past its 10 bytes (libwebp's demuxer accepts 10 or more).
function webp_anim(int $w, int $h, int $frames, string $vp8x_extra = ''): string
{
    $le24 = fn (int $v) => substr(pack('V', $v), 0, 3);
    $chunk = fn (string $type, string $data) => $type . pack('V', strlen($data)) . $data;
    $pixel = $chunk('VP8L', "\x2f\x00\x00\x00\x00\x07\x10\x11\xfd\x0f\x44\x44\xff\x03");
    $body = $chunk('VP8X', "\x02\0\0\0" . $le24($w - 1) . $le24($h - 1) . $vp8x_extra)
        . $chunk('ANIM', "\0\0\0\0\0\0");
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

// A simple-format lossy WebP (VP8 , no VP8X): libvips' 16x16 lossy WebP with the 16-bit width and
// height fields of its key frame header (14 bits of size, 2 of scale) set to $w and $h.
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
    $v = substr_replace($vp8, pack('vv', $w, $h), 6, 4);
    $pad = strlen($v) & 1 ? "\0" : '';
    return 'RIFF' . pack('V', 12 + strlen($v) + strlen($pad)) . 'WEBPVP8 ' . pack('V', strlen($v)) . $v . $pad;
}

// A GIF with a logical screen of $w x $h and one 1x1 frame at the origin.
function gif(int $w, int $h, string $magic = 'GIF89a'): string
{
    return $magic . pack('vvCCC', $w, $h, 0x80, 0, 0) . "\0\0\0\xff\xff\xff"
        . "\x2c" . pack('vvvvC', 0, 0, 1, 1, 0) . "\x02\x02\x44\x01\x00\x3b";
}

// "limit" (LimitExceededException), "refused" (any other Vips\Exception) or what loaded.
function outcome(string $data, array $options = []): string
{
    try {
        $img = Image::fromString($data, $options);
        return "loaded {$img->width()}x{$img->height()}";
    } catch (LimitExceededException $e) {
        return 'limit: ' . $e->getMessage();
    } catch (Vips\Exception $e) {
        return 'refused';
    } catch (Throwable $e) {
        return get_class($e);
    }
}

// Runs of equal outcomes over prefix lengths, as "first-last: outcome".
function prefixes(string $data, int $max, array $options = []): void
{
    $runs = [];
    for ($n = 0; $n <= $max; $n++) {
        $o = outcome(substr($data, 0, $n), $options);
        if ($runs && end($runs)[2] === $o) {
            $runs[array_key_last($runs)][1] = $n;
        } else {
            $runs[] = [$n, $n, $o];
        }
    }
    foreach ($runs as [$first, $last, $o]) {
        echo "  $first-$last: $o\n";
    }
}

echo "WebP prefixes (the canvas ends at byte 30):\n";
prefixes(webp_anim(16383, 16383, 1), 40);

$valid = webp_anim(16383, 16383, 1);
$set = fn (string $s, int $at, string $bytes) => substr_replace($s, $bytes, $at, strlen($bytes));
echo "WebP with inconsistent sizes:\n";
foreach ([
    'RIFF size 0' => $set($valid, 4, pack('V', 0)),
    'RIFF size 0xffffffff' => $set($valid, 4, pack('V', 0xffffffff)),
    'VP8X size 0' => $set($valid, 16, pack('V', 0)),
    'VP8X size 9' => $set($valid, 16, pack('V', 9)),
    'VP8X size 0xffffffff' => $set($valid, 16, pack('V', 0xffffffff)),
    'VP8X size 0xffffffff, truncated' => substr($set($valid, 16, pack('V', 0xffffffff)), 0, 29),
    'RIFX' => $set($valid, 0, 'RIFX'),
    'WEBQ' => $set($valid, 8, 'WEBQ'),
    'VP8X at byte 12 renamed VP8Y' => $set($valid, 12, 'VP8Y'),
    'largest 24-bit canvas' => webp_anim(1 << 24, 1 << 24, 1),
    'canvas 16385x1' => webp_anim(16385, 1, 1),
    'canvas 1x16385' => webp_anim(1, 16385, 1),
] as $name => $data) {
    echo "  $name: ", outcome($data), "\n";
}
echo "  canvas 16383x1, maxWidth 16383: ", outcome(webp_anim(16383, 1, 1), ['maxWidth' => 16383]), "\n";
echo "  canvas 16383x1, maxWidth 16382: ", outcome(webp_anim(16383, 1, 1), ['maxWidth' => 16382]), "\n";
echo "  VP8X size 12, canvas 16383x16383: ", outcome(webp_anim(16383, 16383, 3, "\0\0")), "\n";
$img = Image::fromString(webp_anim(10, 10, 3, "\0\0"));
echo "  VP8X size 12, canvas 10x10: loaded {$img->width()}x{$img->height()}, {$img->frames()} frames\n";

echo "VP8L prefixes (the size ends at byte 25):\n";
prefixes(webp_lossless(16383, 16383), 34);
echo "VP8 prefixes (the size ends at byte 30):\n";
prefixes(webp_lossy(16383, 16383), 40);
$lossless = webp_lossless(16383, 16383);
$lossy = webp_lossy(16383, 16383);
echo "Simple-format WebP:\n";
foreach ([
    'VP8L signature 0x2e' => [$set($lossless, 20, "\x2e"), []],
    'VP8L version bits set' => [$set($lossless, 24, chr(ord($lossless[24]) | 0xe0)), []],
    'VP8L renamed VP8M' => [$set($lossless, 12, 'VP8M'), []],
    'VP8L largest 14-bit size' => [webp_lossless(16384, 16384), []],
    'VP8L 1x1' => [webp_lossless(1, 1), []],
    'VP8 start code 9c 01 2a' => [$set($lossy, 23, "\x9c"), []],
    'VP8 scale bits set' => [webp_lossy(0xc000 | 16383, 0x4000 | 16383), []],
    'VP8 0x0' => [webp_lossy(0, 0), []],
    'VP8 16x16' => [webp_lossy(16, 16), []],
    'VP8 16x16, maxWidth 15' => [webp_lossy(16, 16), ['maxWidth' => 15]],
] as $name => [$data, $options]) {
    echo "  $name: ", outcome($data, $options), "\n";
}

// libvips' GIF loader (libnsgif) uses the logical screen only when both sides are 1 to 2048 and it is
// not one of six common monitor sizes. Otherwise it sizes the image from the frames, so the pre-check
// must not refuse those.
echo "GIF prefixes, maxWidth 1000 (the screen ends at byte 10):\n";
prefixes(gif(2000, 2000), 12, ['maxWidth' => 1000]);
echo "GIF:\n";
foreach ([
    '2000x2000' => [gif(2000, 2000), []],
    '2000x2000, maxWidth 1000' => [gif(2000, 2000), ['maxWidth' => 1000]],
    '2000x2000 GIF87a, maxHeight 1000' => [gif(2000, 2000, 'GIF87a'), ['maxHeight' => 1000]],
    '2000x2000 GIF88a (not pre-checked; the header check applies), maxWidth 1000' => [gif(2000, 2000, 'GIF88a'), ['maxWidth' => 1000]],
    '2048x2048, maxPixels 4194303' => [gif(2048, 2048), ['maxPixels' => 4194303]],
    '2049x2000 (screen ignored)' => [gif(2049, 2000), ['maxWidth' => 1000]],
    '65535x65535 (screen ignored)' => [gif(65535, 65535), []],
    '0x2000 (screen ignored)' => [gif(0, 2000), ['maxHeight' => 1000]],
    '640x480 (screen ignored)' => [gif(640, 480), ['maxWidth' => 100]],
    '480x640' => [gif(480, 640), ['maxWidth' => 100]],
    '1600x1200 (screen ignored)' => [gif(1600, 1200), ['maxWidth' => 100]],
] as $name => [$data, $options]) {
    echo "  $name: ", outcome($data, $options), "\n";
}
--EXPECT--
WebP prefixes (the canvas ends at byte 30):
  0-29: refused
  30-40: limit: Image size 16383x16383 exceeds the limit of 50000000 pixels
WebP with inconsistent sizes:
  RIFF size 0: limit: Image size 16383x16383 exceeds the limit of 50000000 pixels
  RIFF size 0xffffffff: limit: Image size 16383x16383 exceeds the limit of 50000000 pixels
  VP8X size 0: refused
  VP8X size 9: refused
  VP8X size 0xffffffff: limit: Image size 16383x16383 exceeds the limit of 50000000 pixels
  VP8X size 0xffffffff, truncated: refused
  RIFX: refused
  WEBQ: refused
  VP8X at byte 12 renamed VP8Y: refused
  largest 24-bit canvas: limit: Image width 16777216 exceeds the limit of 16384
  canvas 16385x1: limit: Image width 16385 exceeds the limit of 16384
  canvas 1x16385: limit: Image height 16385 exceeds the limit of 16384
  canvas 16383x1, maxWidth 16383: loaded 16383x1
  canvas 16383x1, maxWidth 16382: limit: Image width 16383 exceeds the limit of 16382
  VP8X size 12, canvas 16383x16383: limit: Image size 16383x16383 exceeds the limit of 50000000 pixels
  VP8X size 12, canvas 10x10: loaded 10x10, 3 frames
VP8L prefixes (the size ends at byte 25):
  0-24: refused
  25-34: limit: Image size 16383x16383 exceeds the limit of 50000000 pixels
VP8 prefixes (the size ends at byte 30):
  0-29: refused
  30-40: limit: Image size 16383x16383 exceeds the limit of 50000000 pixels
Simple-format WebP:
  VP8L signature 0x2e: refused
  VP8L version bits set: limit: Image size 16383x16383 exceeds the limit of 50000000 pixels
  VP8L renamed VP8M: refused
  VP8L largest 14-bit size: limit: Image size 16384x16384 exceeds the limit of 50000000 pixels
  VP8L 1x1: loaded 1x1
  VP8 start code 9c 01 2a: refused
  VP8 scale bits set: limit: Image size 16383x16383 exceeds the limit of 50000000 pixels
  VP8 0x0: refused
  VP8 16x16: loaded 16x16
  VP8 16x16, maxWidth 15: limit: Image width 16 exceeds the limit of 15
GIF prefixes, maxWidth 1000 (the screen ends at byte 10):
  0-9: refused
  10-12: limit: Image width 2000 exceeds the limit of 1000
GIF:
  2000x2000: loaded 2000x2000
  2000x2000, maxWidth 1000: limit: Image width 2000 exceeds the limit of 1000
  2000x2000 GIF87a, maxHeight 1000: limit: Image height 2000 exceeds the limit of 1000
  2000x2000 GIF88a (not pre-checked; the header check applies), maxWidth 1000: limit: Image width 2000 exceeds the limit of 1000
  2048x2048, maxPixels 4194303: limit: Image size 2048x2048 exceeds the limit of 4194303 pixels
  2049x2000 (screen ignored): loaded 1x1
  65535x65535 (screen ignored): loaded 1x1
  0x2000 (screen ignored): loaded 1x1
  640x480 (screen ignored): loaded 1x1
  480x640: limit: Image width 480 exceeds the limit of 100
  1600x1200 (screen ignored): loaded 1x1
