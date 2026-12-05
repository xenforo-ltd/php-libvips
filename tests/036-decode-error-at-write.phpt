--TEST--
A decode failure during writeToString() throws DecodeException, not EncodeException
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

$data = file_get_contents(__DIR__ . '/images/truncated.jpg');

// The header loads; the missing pixel data is only found while the pipeline runs.
$strict = Image::fromString($data, ['failOn' => 'truncated']);
foreach ([Format::Png, Format::Jpeg] as $f) {
    try {
        $strict->writeToString($f);
        echo "{$f->value}: written\n";
    } catch (Vips\Exception $e) {
        echo "{$f->value}: ", get_class($e), "\n";
        echo strlen($e->getMessage()) > 0 ? "has message\n" : "empty message\n";
    }
}

// The default (libvips.fail_on=none) decodes what it can.
$lenient = Image::fromString($data);
$out = $lenient->writeToString(Format::Png);
$back = Image::fromString($out);
echo "default: ", $back->width(), 'x', $back->height(), "\n";

// A failed write leaves no stale error text behind for the next one: each message reports one
// failed save, and starts with the same cause. (libvips remembers the failed load, so later
// attempts report "load error" rather than libjpeg's message; the number of failing tiles varies.
// libvips 8.12 to 8.16 set no text at all for the remembered failure: the generic decode message,
// with no save failure line; 8.17 is untested and assumed alike.)
$messages = [];
for ($i = 0; $i < 3; $i++) {
    try {
        $strict->writeToString(Format::Png);
    } catch (Vips\DecodeException $e) {
        $messages[] = $e->getMessage();
    }
}
$textless = version_compare(Vips\Vips::version(), '8.18.0', '<');
foreach ($messages as $i => $m) {
    $line = sprintf('attempt %d: %d save failure(s), starts %s', $i, substr_count($m, 'unable to write to target'),
        strtok($m, "\n"));
    if ($textless && str_ends_with($line, 'image data could not be decoded')) {
        $line .= ' (libvips 8.12-8.17)';
    }
    echo $line, "\n";
}
--EXPECTF--
png: Vips\DecodeException
has message
jpeg: Vips\DecodeException
has message
default: 512x512
attempt 0: %r(1 save failure\(s\), starts Unable to decode image: jpegload_source: load error|0 save failure\(s\), starts Unable to decode image: image data could not be decoded \(libvips 8\.12-8\.17\))%r
attempt 1: %r(1 save failure\(s\), starts Unable to decode image: jpegload_source: load error|0 save failure\(s\), starts Unable to decode image: image data could not be decoded \(libvips 8\.12-8\.17\))%r
attempt 2: %r(1 save failure\(s\), starts Unable to decode image: jpegload_source: load error|0 save failure\(s\), starts Unable to decode image: image data could not be decoded \(libvips 8\.12-8\.17\))%r
