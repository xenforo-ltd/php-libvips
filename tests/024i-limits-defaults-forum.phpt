--TEST--
The default limits load a typical forum's largest in-budget images and refuse an animated WebP bomb
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;
use Vips\LimitExceededException;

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

// An animated GIF: a logical screen of $w x $h and $frames frames, each a 1x1 image at the origin.
function gif_anim(int $w, int $h, int $frames): string
{
    $data = 'GIF89a' . pack('vvCCC', $w, $h, 0x80, 0, 0) . "\0\0\0\xff\xff\xff"
        . "\x21\xff\x0bNETSCAPE2.0\x03\x01\0\0\0";
    for ($i = 0; $i < $frames; $i++) {
        $data .= "\x21\xf9\x04\x00\x0a\x00\x00\x00" . "\x2c" . pack('vvvvC', 0, 0, 1, 1, 0) . "\x02\x02\x44\x01\x00";
    }
    return $data . "\x3b";
}

// 100 pixels: larger GIF frames make libimagequant read its own uninitialised buffers under valgrind
// (see test 107).
$show = function (string $name, Image $img): void {
    $thumb = $img->thumbnail(100);
    $saved = strlen($thumb->writeToString($img->format())) > 0 ? 'saved' : 'not saved';
    echo "$name: {$img->width()}x{$img->height()}, {$img->frames()} frame(s); thumbnail {$thumb->width()}x{$thumb->height()}, {$thumb->frames()} frame(s), $saved\n";
};

// A forum's resize limit: a 48 MP still.
$show('48 MP JPEG', Image::fromString(Image::blank(8000, 6000)->writeToString(Format::Jpeg)));

// A forum's animation limit: 16 M pixels over all frames.
$show('16 x 1000x1000 GIF', Image::fromString(gif_anim(1000, 1000, 16)));
$show('16 x 1000x1000 WebP', Image::fromString(webp_anim(1000, 1000, 16)));

// The reviewer's bomb: three 10000x10000 frames (300 M pixels) in under 200 bytes.
$bomb = webp_anim(10000, 10000, 3);
var_dump(strlen($bomb) < 200);
try {
    Image::fromString($bomb);
    echo "loaded\n";
} catch (LimitExceededException $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
--EXPECT--
48 MP JPEG: 8000x6000, 1 frame(s); thumbnail 100x75, 1 frame(s), saved
16 x 1000x1000 GIF: 1000x1000, 16 frame(s); thumbnail 100x100, 16 frame(s), saved
16 x 1000x1000 WebP: 1000x1000, 16 frame(s); thumbnail 100x100, 16 frame(s), saved
bool(true)
Vips\LimitExceededException: Image size 10000x10000 exceeds the limit of 50000000 pixels
