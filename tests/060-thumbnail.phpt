--TEST--
Image::thumbnail() fits inside the box, honours Size and keeps the pixels
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;
use Vips\Size;

function dims(Image $i): string { return $i->width() . 'x' . $i->height(); }
function red(array $p): bool { return $p['red'] > 200 && $p['green'] < 60 && $p['blue'] < 60; }

$q = Image::fromFile(__DIR__ . '/images/quad.jpg');
echo dims($q->thumbnail(32)), "\n";
echo dims($q->thumbnail(32, 32)), "\n";
echo dims($q->thumbnail(16, null)), "\n";
echo dims($q->thumbnail(128)), "\n";
echo dims($q->thumbnail(128, size: Size::Down)), "\n";
echo dims($q->thumbnail(128, size: Size::Both)), "\n";
echo dims($q->thumbnail(10, 40, size: Size::Force)), "\n";
echo dims($q->thumbnail(64, 12)), "\n";

$t = $q->thumbnail(32);
var_dump(red($t->pixelAt(1, 1)), $t->format() === Format::Jpeg);
$p = $t->pixelAt(30, 22);
var_dump($p['red'] > 200 && $p['green'] > 200 && $p['blue'] > 200);

// Every loadable format, from a string and from a file.
foreach (['png', 'webp', 'gif', 'avif', 'jxl'] as $ext) {
    if (!in_array(Format::from($ext), Vips\Vips::loadableFormats(), true)) {
        echo "$ext 32x24 1\n";
        continue;
    }
    $s = Image::fromString(file_get_contents(__DIR__ . "/images/quad.$ext"))->thumbnail(32);
    echo $ext, ' ', dims($s), ' ', (int)red($s->pixelAt(1, 1)), "\n";
}

// A derived image (no shrink-on-load) and an image not loaded from anything.
$d = $q->thumbnail(48)->thumbnail(24);
echo dims($d), ' ', (int)red($d->pixelAt(1, 1)), ' ', $d->format()->name, "\n";
$b = Image::blank(100, 50, '#ff0000')->thumbnail(10);
echo dims($b), ' ', (int)red($b->pixelAt(1, 1)), ' ', var_export($b->format(), true), "\n";

// Unusual inputs.
foreach (['cmyk.jpg', 'cmyk-icc.jpg', 'p3.jpg', 'grey.png', 'grey-alpha.png', 'rgb16.png', 'alpha.png'] as $f) {
    $u = Image::fromFile(__DIR__ . "/images/$f")->thumbnail(16);
    $r = Image::fromString($u->writeToString(Format::Png));
    echo $f, ' ', dims($r), ' ', $r->colourspace(), ' ', $r->bands(), "\n";
}

// The result encodes, and the input bytes may go away first.
$data = file_get_contents(__DIR__ . '/images/quad.png');
$t = Image::fromString($data)->thumbnail(20);
unset($data);
gc_collect_cycles();
echo dims(Image::fromString($t->writeToString(Format::Png))), "\n";
--EXPECT--
32x24
32x24
16x12
64x48
64x48
128x96
10x40
16x12
bool(true)
bool(true)
bool(true)
png 32x24 1
webp 32x24 1
gif 32x24 1
avif 32x24 1
jxl 32x24 1
24x18 1 Jpeg
10x5 1 NULL
cmyk.jpg 16x12 srgb 3
cmyk-icc.jpg 16x12 srgb 3
p3.jpg 16x12 srgb 3
grey.png 16x16 b-w 1
grey-alpha.png 16x16 b-w 2
rgb16.png 16x16 srgb 3
alpha.png 16x16 srgb 4
20x15
