--TEST--
AV1 HEIF files pass the item check and load: alpha, grid, 10-bit, thumbnail item, XMP, sequences and libvips' own output
--EXTENSIONS--
libvips
--SKIPIF--
<?php
require __DIR__ . '/loadable.inc';
if (!vips_test_loadable_when_enabled('avif')) die('skip avif not loadable');
--INI--
libvips.loaders=jpeg,png,gif,webp,avif,jxl
--FILE--
<?php
// Made by scripts/make-fixtures.sh with avifenc 1.4.2 (alpha, --grid 2x2, -d 10, --xmp, two frames) and
// heif-enc 1.23.7 (-A -t 16 for an AV1 thumbnail item, -A -S for an image sequence with a moov), all
// from 64x48 PNGs (the grid from a 256x192 one).
$files = [
    'quad.avif', 'avif-alpha.avif', 'avif-grid.avif', 'avif-10bit.avif', 'avif-thumbnail.avif',
    'avif-xmp.avif', 'avif-anim.avif', 'avif-sequence.avif',
];
$cases = [];
foreach ($files as $f) {
    $cases[$f] = file_get_contents(__DIR__ . (str_starts_with($f, 'avif-') ? "/images/heif/$f" : "/images/$f"));
}
// libvips 8.12 to 8.18 sniff only some major brands, and "avis" is not among them: an animated AVIF
// labelled "avis" passes the item check, then libvips may not find a loader. Labelled "avif", the same
// file loads its primary item.
$sniffed = ['avif-anim.avif', 'avif-sequence.avif'];
$cases['avif-anim.avif labelled avif'] = substr_replace($cases['avif-anim.avif'], 'avif', 8, 4);
$cases['avif-sequence.avif labelled avif'] = substr_replace($cases['avif-sequence.avif'], 'avif', 8, 4);
if (in_array(\Vips\Format::Avif, \Vips\Vips::savableFormats(), true)) {
    $cases['libvips output'] = \Vips\Image::fromString($cases['avif-alpha.avif'])->writeToString(\Vips\Format::Avif);
} else {
    echo "(libvips cannot save AVIF here)\n";
}
foreach ($cases as $name => $data) {
    try {
        $img = \Vips\Image::fromString($data);
        $thumb = $img->thumbnail(16);
        $resized = $img->resize(intdiv($img->width(), 4), intdiv($img->height(), 4));
        $resized->writeToString(\Vips\Format::Png);
        $line = sprintf('%s %dx%d alpha=%s, thumbnail %dx%d, resize %dx%d', $img->format()->name,
            $img->width(), $img->height(), var_export($img->hasAlpha(), true),
            $thumb->width(), $thumb->height(), $resized->width(), $resized->height());
    } catch (\Vips\Exception $e) {
        $line = get_class($e) . ': ' . $e->getMessage();
        if (in_array($name, $sniffed, true) && $e->getMessage() === 'No allowed loader recognises this data') {
            $line = null;
        }
    }
    if (in_array($name, $sniffed, true) && ($line === null || str_starts_with($line, 'Avif '))) {
        $line = 'passes the item check';
    }
    echo "$name: $line\n";
}
$path = __DIR__ . '/103g.avif';
file_put_contents($path, $cases['avif-grid.avif']);
echo 'fromFile: ', \Vips\Image::fromFile($path)->width(), "\n";
--CLEAN--
<?php
@unlink(__DIR__ . '/103g.avif');
--EXPECT--
quad.avif: Avif 64x48 alpha=false, thumbnail 16x12, resize 16x12
avif-alpha.avif: Avif 64x48 alpha=true, thumbnail 16x12, resize 16x12
avif-grid.avif: Avif 256x192 alpha=false, thumbnail 16x12, resize 64x48
avif-10bit.avif: Avif 64x48 alpha=false, thumbnail 16x12, resize 16x12
avif-thumbnail.avif: Avif 64x48 alpha=false, thumbnail 16x12, resize 16x12
avif-xmp.avif: Avif 64x48 alpha=false, thumbnail 16x12, resize 16x12
avif-anim.avif: passes the item check
avif-sequence.avif: passes the item check
avif-anim.avif labelled avif: Avif 64x48 alpha=false, thumbnail 16x12, resize 16x12
avif-sequence.avif labelled avif: Avif 64x48 alpha=false, thumbnail 16x12, resize 16x12
libvips output: Avif 64x48 alpha=true, thumbnail 16x12, resize 16x12
fromFile: 256
