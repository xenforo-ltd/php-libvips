--TEST--
Saving strips metadata by default but keeps the ICC profile; keepIcc and stripMetadata change that
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;
use Vips\Vips;

$p3 = Image::fromFile(__DIR__ . '/images/p3.jpg');
$orient = Image::fromFile(__DIR__ . '/images/orient-6.jpg');
var_dump($p3->hasIccProfile(), $orient->orientation());

// Loadable too, to read the result back (AVIF input is refused where libvips flags heifload as untrusted).
foreach (array_filter(Vips::savableFormats(), fn ($f) => in_array($f, Vips::loadableFormats(), true)) as $f) {
    $default = Image::fromString($p3->writeToString($f));
    $noIcc = Image::fromString($p3->writeToString($f, ['keepIcc' => false]));
    $stripped = Image::fromString($orient->writeToString($f));
    $res = sprintf('icc default=%s keepIcc:false=%s; orientation default=%d',
        var_export($default->hasIccProfile(), true), var_export($noIcc->hasIccProfile(), true),
        $stripped->orientation());
    $want = match ($f) {
        // GIF cannot carry an ICC profile at all.
        Format::Gif => 'icc default=false keepIcc:false=false; orientation default=1',
        // libjxl describes every decoded image with a profile (a generic sRGB one when the file
        // has none), so the reloaded image always has one.
        Format::Jxl => 'icc default=true keepIcc:false=true; orientation default=1',
        default => 'icc default=true keepIcc:false=false; orientation default=1',
    };
    // avif and jxl depend on the libvips build: report them only when they misbehave.
    if ($res !== $want || in_array($f, [Format::Jpeg, Format::Png, Format::Gif, Format::Webp], true)) {
        echo $f->value, ': ', $res === $want ? 'ok' : $res, "\n";
    }
}

// EXIF orientation survives when stripping is turned off (JPEG keeps EXIF).
$kept = Image::fromString($orient->writeToString(Format::Jpeg, ['stripMetadata' => false]));
echo 'stripMetadata false: orientation=', $kept->orientation(), "\n";
$kept = Image::fromString($p3->writeToString(Format::Jpeg, ['stripMetadata' => false, 'keepIcc' => false]));
echo 'stripMetadata false, keepIcc false: icc=', var_export($kept->hasIccProfile(), true), "\n";
$kept = Image::fromString($p3->writeToString(Format::Jpeg, ['stripMetadata' => false]));
echo 'stripMetadata false: icc=', var_export($kept->hasIccProfile(), true), "\n";
--EXPECT--
bool(true)
int(6)
jpeg: ok
png: ok
gif: ok
webp: ok
stripMetadata false: orientation=6
stripMetadata false, keepIcc false: icc=false
stripMetadata false: icc=true
