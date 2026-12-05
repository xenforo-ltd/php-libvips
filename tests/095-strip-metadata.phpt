--TEST--
Image::stripMetadata() drops metadata, keeping the ICC profile unless told not to, and the animation
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

$o = Image::fromFile(__DIR__ . '/images/orient-6.jpg');
$s = $o->stripMetadata();
echo 'orient-6.jpg: ', $o->orientation(), ' -> ', $s->orientation(), "\n";
// Saving without the saver's own stripping: nothing is left to keep.
$r = Image::fromString($s->writeToString(Format::Jpeg, ['stripMetadata' => false]));
echo 'reloaded: orientation=', $r->orientation(), ' size=', $r->width(), 'x', $r->height(), "\n";
// The pixels are not turned.
echo 'same pixels: ', var_export($s->writeToString(Format::Png) === $o->writeToString(Format::Png), true), "\n";

$p3 = Image::fromFile(__DIR__ . '/images/p3.jpg');
$k = $p3->stripMetadata();
$r = Image::fromString($k->writeToString(Format::Jpeg, ['stripMetadata' => false]));
echo 'p3.jpg keepIcc: ', var_export($k->hasIccProfile(), true), ' reloaded ', var_export($r->hasIccProfile(), true), "\n";
$d = $p3->stripMetadata(false);
$r = Image::fromString($d->writeToString(Format::Jpeg, ['stripMetadata' => false]));
echo 'p3.jpg drop icc: ', var_export($d->hasIccProfile(), true), ' reloaded ', var_export($r->hasIccProfile(), true), "\n";
echo 'input: ', var_export($p3->hasIccProfile(), true), ' ', $o->orientation(), "\n";

$a = Image::fromFile(__DIR__ . '/images/anim.gif');
foreach ([true, false] as $keep) {
    $s = $a->stripMetadata($keep);
    printf("anim.gif %s: frames=%d delays=%s loop=%d %dx%d\n", var_export($keep, true), $s->frames(),
        json_encode($s->frameDelays()), $s->loopCount(), $s->width(), $s->height());
    $r = Image::fromString($s->writeToString(Format::Gif));
    printf("  saved: frames=%d delays=%s\n", $r->frames(), json_encode($r->frameDelays()));
}
--EXPECT--
orient-6.jpg: 6 -> 1
reloaded: orientation=1 size=64x48
same pixels: true
p3.jpg keepIcc: true reloaded true
p3.jpg drop icc: false reloaded false
input: true 6
anim.gif true: frames=3 delays=[100,200,300] loop=0 40x30
  saved: frames=3 delays=[100,200,300]
anim.gif false: frames=3 delays=[100,200,300] loop=0 40x30
  saved: frames=3 delays=[100,200,300]
