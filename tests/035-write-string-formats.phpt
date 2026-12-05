--TEST--
writeToString() encodes to every savable format, and the output loads back as that format
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;
use Vips\Vips;

$img = Image::fromString(file_get_contents(__DIR__ . '/images/quad.png'));
$formats = Vips::savableFormats();
// jpeg, png, gif and webp are always built in; avif and jxl depend on the libvips build.
foreach ([Format::Jpeg, Format::Png, Format::Gif, Format::Webp] as $f) {
    if (!in_array($f, $formats, true)) {
        echo "missing: {$f->value}\n";
    }
}
// Round trips need the format loadable too: where libvips flags heifload as untrusted, AVIF can be
// saved but not loaded (libvips.allow_untrusted_loaders).
$roundtrip = array_filter($formats, fn ($f) => in_array($f, Vips::loadableFormats(), true));
$ok = 0;
foreach ($roundtrip as $f) {
    $out = $img->writeToString($f);
    $back = Image::fromString($out);
    $got = sprintf('%s %s %dx%d', $out !== '' ? 'non-empty' : 'EMPTY',
        $back->format() === $f ? 'same-format' : 'format=' . ($back->format()?->value ?? 'null'),
        $back->width(), $back->height());
    if ($got === 'non-empty same-format 64x48') {
        $ok++;
    } else {
        echo "{$f->value}: $got\n";
    }
}
echo $ok === count($roundtrip) ? "all savable formats round-trip\n" : "only $ok round-trip\n";

// The format argument is required and must be a Format.
try {
    $img->writeToString('png');
} catch (TypeError $e) {
    echo get_class($e), "\n";
}
--EXPECT--
all savable formats round-trip
TypeError
