<?php
/* A w x h RGB PNG of pseudo-random pixels that take one of four values per channel. Re-encoding it
 * at PNG compression 9 is slow (deflate finds many short matches) and, unlike the codecs that encode
 * a whole frame in one call, the PNG saver compresses strip by strip as the pipeline runs, so the
 * time limit can stop it with every libvips release. 1200 x 1200 takes over a second here. The
 * pixels come from mt_rand() seeded with $seed, so every run sees the same image. */
function vips_test_noise_png(int $w, int $h, int $seed = 1): string
{
    $chunk = fn (string $type, string $data) => pack('N', strlen($data)) . $type . $data
        . pack('N', crc32($type . $data));
    $from = implode('', array_map('chr', range(0, 255)));
    $to = str_repeat("\x00\x01\x02\x03", 64);
    mt_srand($seed);
    $words = intdiv($w * 3 + 3, 4);
    $raw = '';
    for ($y = 0; $y < $h; $y++) {
        $row = '';
        for ($i = 0; $i < $words; $i++) {
            $row .= pack('N', mt_rand());
        }
        $raw .= "\0" . strtr(substr($row, 0, $w * 3), $from, $to);
    }
    return "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0))
        . $chunk('IDAT', gzcompress($raw, 1)) . $chunk('IEND', '');
}
