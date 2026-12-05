--TEST--
Greyscale, grey+alpha, 16-bit, CMYK and RGBA inputs save to every format as 8-bit sRGB or b-w
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;
use Vips\Vips;

$inputs = ['grey.png', 'grey-alpha.png', 'rgb16.png', 'cmyk.jpg', 'alpha.png'];
// Loadable too, to read the result back (AVIF input is refused where libvips flags heifload as untrusted).
$savable = array_filter(Vips::savableFormats(), fn ($f) => in_array($f, Vips::loadableFormats(), true));
$problems = 0;
foreach ($inputs as $name) {
    $img = Image::fromFile(__DIR__ . "/images/$name");
    echo "$name (", $img->colourspace(), ', ', $img->bands(), " bands):\n";
    foreach ($savable as $f) {
        try {
            $back = Image::fromString($img->writeToString($f));
        } catch (Throwable $e) {
            echo "  {$f->value}: ", get_class($e), ': ', $e->getMessage(), "\n";
            $problems++;
            continue;
        }
        $line = sprintf('%s %d bands %dx%d', $back->colourspace(), $back->bands(), $back->width(),
            $back->height());
        if (!in_array($back->colourspace(), ['srgb', 'b-w'], true)
            || $back->width() !== $img->width() || $back->height() !== $img->height()
            || $back->format() !== $f) {
            echo "  {$f->value}: UNEXPECTED $line\n";
            $problems++;
        } elseif (in_array($f, [Format::Jpeg, Format::Png], true)) {
            // jpeg and png keep greyscale; gif, webp, avif and jxl are covered by the check above.
            echo "  {$f->value}: $line\n";
        }
    }
}
echo "problems: $problems\n";
// RGBA saved as JPEG is flattened onto white: the transparent half reads white, the opaque half red.
$jpeg = Image::fromString(Image::fromFile(__DIR__ . '/images/alpha.png')->writeToString(Format::Jpeg));
$left = $jpeg->pixelAt(2, 16);
$right = $jpeg->pixelAt(29, 16);
printf("opaque half red: %s, transparent half white: %s, alpha %d\n",
    $left['red'] > 240 && $left['green'] < 15 && $left['blue'] < 15 ? 'yes' : 'no',
    $right['red'] > 240 && $right['green'] > 240 && $right['blue'] > 240 ? 'yes' : 'no', $right['alpha']);
--EXPECT--
grey.png (b-w, 1 bands):
  jpeg: b-w 1 bands 32x32
  png: b-w 1 bands 32x32
grey-alpha.png (b-w, 2 bands):
  jpeg: b-w 1 bands 32x32
  png: b-w 2 bands 32x32
rgb16.png (rgb16, 3 bands):
  jpeg: srgb 3 bands 32x32
  png: srgb 3 bands 32x32
cmyk.jpg (cmyk, 4 bands):
  jpeg: srgb 3 bands 64x48
  png: srgb 3 bands 64x48
alpha.png (srgb, 4 bands):
  jpeg: srgb 3 bands 32x32
  png: srgb 4 bands 32x32
problems: 0
opaque half red: yes, transparent half white: yes, alpha 255
