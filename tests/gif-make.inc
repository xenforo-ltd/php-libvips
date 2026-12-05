<?php
/* Builds a GIF animation from frames of palette indexes: $frames is a list of strings of $w * $h
 * bytes, one palette index per pixel, row by row; $palette a list of up to 256 [r, g, b]; $delays
 * one per frame, in hundredths of a second. The pixels are stored without compression (a clear code
 * before every 100 literal codes keeps the codes 9 bits wide), which every decoder reads. */
function vips_test_gif_make(int $w, int $h, array $palette, array $frames, array $delays): string
{
    $colours = '';
    for ($i = 0; $i < 256; $i++) {
        [$r, $g, $b] = $palette[$i] ?? [0, 0, 0];
        $colours .= chr($r) . chr($g) . chr($b);
    }
    // Header, a 256-colour global table, and the loop-forever extension.
    $gif = 'GIF89a' . pack('vvCCC', $w, $h, 0xf7, 0, 0) . $colours
        . "\x21\xff\x0bNETSCAPE2.0\x03\x01\x00\x00\x00";
    foreach ($frames as $k => $pixels) {
        $codes = [];
        foreach (str_split($pixels, 100) as $run) {
            $codes[] = 256; // clear
            foreach (str_split($run) as $c) {
                $codes[] = ord($c);
            }
        }
        $codes[] = 257; // end of information
        $data = '';
        $bits = 0;
        $count = 0;
        foreach ($codes as $code) {
            $bits |= $code << $count;
            for ($count += 9; $count >= 8; $count -= 8) {
                $data .= chr($bits & 0xff);
                $bits >>= 8;
            }
        }
        if ($count > 0) {
            $data .= chr($bits & 0xff);
        }
        $blocks = '';
        foreach (str_split($data, 255) as $block) {
            $blocks .= chr(strlen($block)) . $block;
        }
        // Graphic control (keep the frame, the delay, no transparency), then the whole-canvas image.
        $gif .= "\x21\xf9\x04\x04" . pack('v', $delays[$k]) . "\x00\x00"
            . "\x2c" . pack('vvvvC', 0, 0, $w, $h, 0) . "\x08" . $blocks . "\x00";
    }
    return $gif . ';';
}
