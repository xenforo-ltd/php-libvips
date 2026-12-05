<?php
/* Splits a GIF into one still GIF per frame (the header, the global colour table, the frame's
 * graphic control extension and image), so a test can look at any frame: Image::pixelAt() reads
 * only the first. Only for frames that cover the whole canvas, as libvips writes solid frames. */
function vips_test_gif_frames(string $gif): array
{
    $flags = ord($gif[10]);
    $p = 13 + (($flags & 0x80) ? 3 * (2 << ($flags & 7)) : 0);
    $head = substr($gif, 0, $p);
    $skip_sub_blocks = function (int $p) use ($gif): int {
        while (($len = ord($gif[$p])) !== 0) {
            $p += $len + 1;
        }
        return $p + 1;
    };
    $frames = [];
    $control = '';
    while ($p < strlen($gif)) {
        $start = $p;
        switch (ord($gif[$p])) {
            case 0x21:
                $label = ord($gif[$p + 1]);
                $p = $skip_sub_blocks($p + 2);
                if ($label === 0xf9) {
                    $control = substr($gif, $start, $p - $start);
                }
                break;
            case 0x2c:
                $local = ord($gif[$p + 9]);
                $p += 10 + (($local & 0x80) ? 3 * (2 << ($local & 7)) : 0);
                $p = $skip_sub_blocks($p + 1);
                $frames[] = $head . $control . substr($gif, $start, $p - $start) . ';';
                $control = '';
                break;
            case 0x3b:
                return $frames;
            default:
                throw new RuntimeException("bad GIF block at $p");
        }
    }
    throw new RuntimeException('GIF has no trailer');
}

/* Splits a lossless animated WebP into one still image per frame (a VP8X header and the frame's own
 * image chunks). A frame smaller than the canvas is placed at its offset on a transparent canvas
 * (and returned as PNG). Pixels a frame leaves unchanged come out transparent, as with
 * vips_test_gif_frames(). */
function vips_test_webp_frames(string $webp): array
{
    $u24 = fn (string $b, int $o): int => unpack('V', substr($b, $o, 3) . "\0")[1];
    $canvas = null;
    $frames = [];
    for ($p = 12; $p + 8 <= strlen($webp); $p += 8 + (($len + 1) & ~1)) {
        $id = substr($webp, $p, 4);
        $len = unpack('V', substr($webp, $p + 4, 4))[1];
        $body = substr($webp, $p + 8, $len);
        if ($id === 'VP8X') {
            $canvas = [1 + $u24($body, 4), 1 + $u24($body, 7)];
        } elseif ($id === 'ANMF') {
            $x = 2 * $u24($body, 0);
            $y = 2 * $u24($body, 3);
            $w = 1 + $u24($body, 6);
            $h = 1 + $u24($body, 9);
            $head = 'VP8X' . pack('V', 10) . "\x10\0\0\0" . substr(pack('V', $w - 1), 0, 3)
                . substr(pack('V', $h - 1), 0, 3);
            $data = $head . substr($body, 16);
            $frame = 'RIFF' . pack('V', 4 + strlen($data)) . 'WEBP' . $data;
            if ([$x, $y, $w, $h] !== [0, 0, ...$canvas]) {
                $frame = Vips\Image::blank($canvas[0], $canvas[1], '#00000000')
                    ->composite(Vips\Image::fromString($frame), $x, $y)->writeToString(Vips\Format::Png);
            }
            $frames[] = $frame;
        }
    }
    return $frames ?: [$webp];
}

/* One still image per frame of an animation, so a test can look at any frame. Through GIF, except
 * on libvips 8.12: its GIF saver keeps the previous frame's palette when the frames' (partial) byte
 * sums match, as they do for the solid red, green and blue frames of the fixtures, and so writes
 * those frames as unchanged. Lossless WebP is exact there. */
function vips_test_frames(Vips\Image $i): array
{
    if (version_compare(Vips\Vips::version(), '8.13.0', '<')) {
        return vips_test_webp_frames($i->writeToString(Vips\Format::Webp, ['lossless' => true]));
    }
    return vips_test_gif_frames($i->writeToString(Vips\Format::Gif));
}

/* The name of the primary colour (or white) closest to a pixelAt() result. */
function vips_test_colour_name(array $p): string
{
    foreach (['red' => [255, 0, 0], 'green' => [0, 255, 0], 'blue' => [0, 0, 255], 'white' => [255, 255, 255]] as $n => $c) {
        if (abs($p['red'] - $c[0]) < 60 && abs($p['green'] - $c[1]) < 60 && abs($p['blue'] - $c[2]) < 60) {
            return $n;
        }
    }
    return json_encode($p);
}
