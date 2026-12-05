<?php
// Writes a PNG that declares a huge size.
//
// Usage: php png-bomb.php <out.png> <width> <height> [deflate]
//
// Default (header-only): signature, IHDR (8-bit RGB), an IDAT holding an empty zlib stream (decoders
// want an IDAT before IEND), IEND. No pixel data.
//
// deflate: a decompression bomb. 1-bit greyscale, and the IDAT holds every row, all zero, compressed
// at level 9: deflate shrinks long runs of zeros about 1000:1, so 20000 x 20000 (50 MB of rows) fits
// in about 50 KB. The rows are compressed in pieces, so the script never holds them all.
if ($argc !== 4 && !($argc === 5 && $argv[4] === 'deflate')) {
    fwrite(STDERR, "usage: php png-bomb.php <out.png> <width> <height> [deflate]\n");
    exit(2);
}
[, $path, $width, $height] = $argv;
$width = (int)$width;
$height = (int)$height;
$deflate = $argc === 5;

function chunk(string $type, string $data): string
{
    return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
}

if ($deflate) {
    // 1-bit greyscale, deflate, adaptive filtering, no interlace.
    $ihdr = pack('NNCCCCC', $width, $height, 1, 0, 0, 0, 0);
    // Each row: filter type 0 (none), then ceil(width / 8) zero bytes.
    $row = str_repeat("\0", 1 + intdiv($width + 7, 8));
    $z = deflate_init(ZLIB_ENCODING_DEFLATE, ['level' => 9]);
    $idat = '';
    $batch = str_repeat($row, 256);
    for ($y = 0; $y < $height; $y += 256) {
        $idat .= deflate_add($z, $y + 256 <= $height ? $batch : str_repeat($row, $height - $y), ZLIB_NO_FLUSH);
    }
    $idat .= deflate_add($z, '', ZLIB_FINISH);
} else {
    // 8-bit RGB, deflate, adaptive filtering, no interlace.
    $ihdr = pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);
    $idat = gzcompress('');
}
$png = "\x89PNG\r\n\x1a\n" . chunk('IHDR', $ihdr) . chunk('IDAT', $idat) . chunk('IEND', '');
if (file_put_contents($path, $png) !== strlen($png)) {
    fwrite(STDERR, "cannot write $path\n");
    exit(1);
}
