--TEST--
A CMYK JPEG with an embedded CMYK profile (usable, mismatched or corrupt) saves to every format as sRGB
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;
use Vips\Vips;

$jpeg = file_get_contents(__DIR__ . '/images/cmyk-icc.jpg');
// The profile follows "ICC_PROFILE\0", a sequence number and a count in the APP2 segment.
$profile = strpos($jpeg, "ICC_PROFILE\0") + 14;
var_dump(substr($jpeg, $profile + 16, 4));

$variants = [
    'embedded' => $jpeg,
    // A profile for another colour space: libvips must fall back to a CMYK profile.
    'mismatched' => substr_replace($jpeg, 'RGB ', $profile + 16, 4),
    // A profile lcms cannot parse (the tag table is garbage).
    'corrupt' => substr_replace($jpeg, str_repeat('A', 200), $profile + 128, 200),
];
$problems = 0;
foreach ($variants as $name => $data) {
    $img = Image::fromString($data);
    printf("%s: %s, %d bands, icc %s\n", $name, $img->colourspace(), $img->bands(),
        $img->hasIccProfile() ? 'yes' : 'no');
    // Loadable too, to read the result back (AVIF input is refused where libvips flags heifload as
    // untrusted).
    foreach (array_filter(Vips::savableFormats(), fn ($f) => in_array($f, Vips::loadableFormats(), true)) as $f) {
        try {
            $back = Image::fromString($img->writeToString($f));
        } catch (Throwable $e) {
            echo "  {$f->value}: ", get_class($e), ': ', $e->getMessage(), "\n";
            $problems++;
            continue;
        }
        if ($back->colourspace() !== 'srgb' || !in_array($back->bands(), [3, 4], true) || $back->format() !== $f
            || $back->width() !== 64 || $back->height() !== 48) {
            printf("  %s: UNEXPECTED %s %d bands %dx%d\n", $f->value, $back->colourspace(), $back->bands(),
                $back->width(), $back->height());
            $problems++;
        }
    }
    // The quadrants come back red, green, blue and white: the fallback CMYK profile is crude, so
    // only the dominant channel is checked.
    $back = Image::fromString($img->writeToString(Format::Png));
    $tl = $back->pixelAt(0, 0);
    $tr = $back->pixelAt(63, 0);
    $bl = $back->pixelAt(0, 47);
    $br = $back->pixelAt(63, 47);
    $ok = $tl['red'] > max($tl['green'], $tl['blue']) + 100
        && $tr['green'] > max($tr['red'], $tr['blue']) + 50
        && $bl['blue'] > max($bl['red'], $bl['green'])
        && min($br['red'], $br['green'], $br['blue']) > 200;
    echo "  quadrants: ", $ok ? 'ok' : 'WRONG ' . json_encode([$tl, $tr, $bl, $br]), "\n";
}
echo "problems: $problems\n";
--EXPECT--
string(4) "CMYK"
embedded: cmyk, 4 bands, icc yes
  quadrants: ok
mismatched: cmyk, 4 bands, icc yes
  quadrants: ok
corrupt: cmyk, 4 bands, icc yes
  quadrants: ok
problems: 0
