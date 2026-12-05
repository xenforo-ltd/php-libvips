<?php
// Copies a JPEG and inserts a minimal EXIF segment holding only the orientation tag.
// Usage: php exif-orientation.php <in.jpg> <out.jpg> <orientation 1-8>
if ($argc !== 4) {
    fwrite(STDERR, "usage: php exif-orientation.php <in.jpg> <out.jpg> <orientation>\n");
    exit(2);
}
[, $in, $out, $orientation] = $argv;
$jpeg = file_get_contents($in);
if ($jpeg === false || substr($jpeg, 0, 2) !== "\xff\xd8") {
    fwrite(STDERR, "$in is not a JPEG\n");
    exit(1);
}

// Big-endian TIFF header, IFD0 at offset 8 with one SHORT entry (0x0112), no next IFD.
$tiff = "MM\x00\x2a" . pack('N', 8)
    . pack('n', 1) . pack('nnN', 0x0112, 3, 1) . pack('nn', (int)$orientation, 0)
    . pack('N', 0);
$payload = "Exif\x00\x00" . $tiff;
$app1 = "\xff\xe1" . pack('n', strlen($payload) + 2) . $payload;

$data = substr($jpeg, 0, 2) . $app1 . substr($jpeg, 2);
if (file_put_contents($out, $data) !== strlen($data)) {
    fwrite(STDERR, "cannot write $out\n");
    exit(1);
}
