<?php
// Copies an extended (VP8X) WebP, such as an animation, and adds an EXIF chunk holding only the
// orientation tag. Usage: php webp-exif-orientation.php <in.webp> <out.webp> <orientation 1-8>
if ($argc !== 4) {
    fwrite(STDERR, "usage: php webp-exif-orientation.php <in.webp> <out.webp> <orientation>\n");
    exit(2);
}
[, $in, $out, $orientation] = $argv;
$webp = file_get_contents($in);
if ($webp === false || substr($webp, 0, 4) !== 'RIFF' || substr($webp, 8, 4) !== 'WEBP'
    || substr($webp, 12, 4) !== 'VP8X') {
    fwrite(STDERR, "$in is not an extended WebP\n");
    exit(1);
}

// Big-endian TIFF header, IFD0 at offset 8 with one SHORT entry (0x0112), no next IFD.
$tiff = "MM\x00\x2a" . pack('N', 8)
    . pack('n', 1) . pack('nnN', 0x0112, 3, 1) . pack('nn', (int)$orientation, 0)
    . pack('N', 0);
// The EXIF chunk goes last; chunks are padded to an even size.
$chunk = 'EXIF' . pack('V', strlen($tiff)) . $tiff . (strlen($tiff) % 2 ? "\0" : '');
$body = substr($webp, 12) . $chunk;
// VP8X flags (first byte of its payload): bit 3 says an EXIF chunk is present.
$body[8] = chr(ord($body[8]) | 0x08);
$data = 'RIFF' . pack('V', 4 + strlen($body)) . 'WEBP' . $body;
if (file_put_contents($out, $data) !== strlen($data)) {
    fwrite(STDERR, "cannot write $out\n");
    exit(1);
}
