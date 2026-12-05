--TEST--
A decode failure is reported as DecodeException even after lcms complained about the embedded profile
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

$jpeg = file_get_contents(__DIR__ . '/images/p3.jpg');
// A damaged tag in the embedded Display P3 profile: lcms logs "VipsIcc: Read from memory error",
// libvips falls back to another profile, and the image still saves.
$badIcc = $jpeg;
$badIcc[341] = "\x53";
// A damaged Huffman table: the pixels cannot be decoded.
$badHuffman = $jpeg;
$badHuffman[876] = "\xaa";
$both = $badIcc;
$both[876] = "\xaa";

// libvips 8.14 and 8.15 do not always report a decode failure: they can write the damaged image
// instead (fixed in 8.16). Only there may a case below be written.
$lenient = version_compare(Vips\Vips::version(), '8.14.0', '>=') && version_compare(Vips\Vips::version(), '8.16.0', '<');
foreach (['profile' => $badIcc, 'huffman' => $badHuffman, 'both' => $both] as $name => $data) {
    foreach ([Format::Png, Format::Jpeg] as $f) {
        try {
            Image::fromString($data)->writeToString($f);
            echo "$name {$f->value}: written", $lenient && $name !== 'profile' ? ' (libvips 8.14/8.15)' : '', "\n";
        } catch (Vips\Exception $e) {
            // The line that decided the class comes first; lcms' complaint is kept after it.
            echo "$name {$f->value}: ", get_class($e), ': ', strtok($e->getMessage(), "\n"),
                str_contains($e->getMessage(), "\nVipsIcc: Read from memory error") ? ' (+ VipsIcc line)' : '', "\n";
        }
    }
}
--EXPECTF--
profile png: written
profile jpeg: written
huffman png: %r(Vips\\DecodeException: Unable to decode image: VipsJpeg: Bogus Huffman table definition|written \(libvips 8\.14\/8\.15\))%r
huffman jpeg: %r(Vips\\DecodeException: Unable to decode image: VipsJpeg: Bogus Huffman table definition|written \(libvips 8\.14\/8\.15\))%r
both png: %r(Vips\\DecodeException: Unable to decode image: VipsJpeg: Bogus Huffman table definition \(\+ VipsIcc line\)|written \(libvips 8\.14\/8\.15\))%r
both jpeg: %r(Vips\\DecodeException: Unable to decode image: VipsJpeg: Bogus Huffman table definition \(\+ VipsIcc line\)|written \(libvips 8\.14\/8\.15\))%r
