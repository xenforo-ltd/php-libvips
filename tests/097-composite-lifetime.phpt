--TEST--
An Image made by composite() keeps the overlay's input alive as well as its own
--EXTENSIONS--
libvips
--INI--
zend.exception_ignore_args=1
--FILE--
<?php
use Vips\Format;
use Vips\Image;

function refcount(string &$s): int
{
    ob_start();
    debug_zval_dump($s);
    preg_match('/refcount\((\d+)\)\s*$/', ob_get_clean(), $m);
    return (int)$m[1];
}

// file_get_contents() returns fresh, non-interned strings.
$baseData = file_get_contents(__DIR__ . '/images/anim.gif');
$overlayData = file_get_contents(__DIR__ . '/images/quad.png');
$baseBefore = refcount($baseData);
$overlayBefore = refcount($overlayData);

$base = Image::fromString($baseData);
$overlay = Image::fromString($overlayData);
// Shifted left so the overlay's green top-right quarter covers the base's top-left corner.
$c = $base->composite($overlay, -32, 0);
echo 'held: base ', refcount($baseData) - $baseBefore, ', overlay ', refcount($overlayData) - $overlayBefore, "\n";
// Derived images share the composite's inputs.
$d = $c->crop(0, 0, 40, 30)->flip(Vips\Direction::Horizontal)->flip(Vips\Direction::Horizontal);
// Compositing the same overlay again adds nothing to them.
$e = $c->composite($overlay, -32, 0)->composite($overlay, -32, 0);
unset($base, $overlay);
echo 'after unset of the inputs: base ', refcount($baseData) - $baseBefore, ', overlay ',
    refcount($overlayData) - $overlayBefore, "\n";

$sizes = [strlen($baseData), strlen($overlayData)];
unset($baseData, $overlayData);
gc_collect_cycles();
// Reuse the freed memory if it was freed: same-sized strings of garbage.
$junk = [];
for ($i = 0; $i < 64; $i++) {
    foreach ($sizes as $size) {
        $junk[] = str_repeat(chr($i), $size);
    }
}

// Only now are both inputs decoded.
unset($c);
foreach (['crop/flip' => $d, 'composite x3' => $e] as $name => $img) {
    $r = Image::fromString($img->writeToString(Format::Gif));
    $p = $r->pixelAt(5, 0);
    $q = $r->pixelAt(35, 0);
    printf("%s: frames=%d overlay=%d,%d,%d base=%d,%d,%d\n", $name, $r->frames(), $p['red'], $p['green'], $p['blue'],
        $q['red'], $q['green'], $q['blue']);
}

// The overlay's own composite inputs are carried along too.
$inner = Image::blank(20, 20, 'black')->composite(Image::fromString(file_get_contents(__DIR__ . '/images/quad.png')), -10, -10);
$outer = Image::blank(40, 40, 'white')->composite($inner, 0, 0);
unset($inner);
gc_collect_cycles();
$junk2 = [];
for ($i = 0; $i < 64; $i++) {
    $junk2[] = str_repeat(chr(255 - $i), $sizes[1]);
}
echo 'nested: ', implode(',', $outer->pixelAt(0, 0)), ' ', implode(',', $outer->pixelAt(15, 15)), ' ',
    implode(',', $outer->pixelAt(30, 30)), "\n";
--EXPECT--
held: base 2, overlay 2
after unset of the inputs: base 3, overlay 1
crop/flip: frames=3 overlay=0,255,0 base=255,0,0
composite x3: frames=3 overlay=0,255,0 base=255,0,0
nested: 255,0,0,255 0,0,255,255 255,255,255,255
