--TEST--
Data no loader recognises is rejected
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;

foreach ([file_get_contents(__DIR__ . '/images/garbage.bin'), '', "\x89PNG"] as $data) {
    try {
        Image::fromString($data);
        echo "loaded\n";
    } catch (Vips\UnsupportedFormatException $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}

// Recognised as WebP by its RIFF header, but the header is unreadable.
try {
    Image::fromString("RIFF\x20\0\0\0WEBPVP8 " . str_repeat("\0", 20));
    echo "loaded\n";
} catch (Vips\DecodeException $e) {
    echo get_class($e), "\n";
}

// Recognised as PNG by its signature, but the IHDR is invalid (zero width; a bit depth PNG does not
// have). libpng reports these as warnings too; they must not reach stderr. Some loaders add a cause
// to the message; exactly those causes are dropped, each only where it occurs: libvips 8.12's
// "png2vips: unable to read source source", and libspng's own (Ubuntu 24.04, Debian 13).
$v812 = version_compare(Vips\Vips::version(), '8.13.0', '<');
$known = ['pngload_source: invalid image width', 'pngload_source: invalid bit depth'];
$chunk = fn (string $type, string $data) => pack('N', strlen($data)) . $type . $data
    . pack('N', crc32($type . $data));
foreach ([[0, 16, 8], [16, 16, 7]] as [$w, $h, $depth]) {
    try {
        Image::fromString("\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', $w, $h, $depth, 2, 0, 0, 0))
            . $chunk('IEND', ''));
        echo "loaded\n";
    } catch (Vips\DecodeException $e) {
        $m = $e->getMessage();
        if ($v812 && $m === 'Unable to read image header: png2vips: unable to read source source') {
            $m = 'Unable to read image header';
        }
        foreach ($known as $cause) {
            if ($m === "Unable to read image header: $cause") {
                $m = 'Unable to read image header';
            }
        }
        echo get_class($e), ': ', $m, "\n";
    }
}
--EXPECT--
Vips\UnsupportedFormatException: No allowed loader recognises this data
Vips\UnsupportedFormatException: No allowed loader recognises this data
Vips\UnsupportedFormatException: No allowed loader recognises this data
Vips\DecodeException
Vips\DecodeException: Unable to read image header
Vips\DecodeException: Unable to read image header
