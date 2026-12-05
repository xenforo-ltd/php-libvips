--TEST--
One Image can be written repeatedly and thumbnailed after it was written
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

$path = __DIR__ . '/images/quad.jpg';
foreach (['fromFile' => Image::fromFile($path), 'fromString' => Image::fromString(file_get_contents($path))] as $how => $img) {
    $a = $img->writeToString(Format::Png);
    $b = $img->writeToString(Format::Png);
    $t = $img->thumbnail(32);
    $c = $img->writeToString(Format::Png);
    $t2 = $img->thumbnail(32);
    printf("%s same=%s after=%s thumb=%dx%d thumbs-equal=%s\n", $how, var_export($a === $b, true),
        var_export($a === $c, true), $t->width(), $t->height(),
        var_export($t->writeToString(Format::Png) === $t2->writeToString(Format::Png), true));
    // Writing the thumbnail twice gives the same bytes too.
    var_dump($t->writeToString(Format::Webp) === $t->writeToString(Format::Webp));
}
// Thumbnail first: shrink-on-load rewinds and re-reads the shared source; the Image's own pixels,
// decoded afterwards, are still those of a fresh load.
foreach (['quad.jpg', 'quad.png', 'quad.webp', 'anim.gif'] as $name) {
    $data = file_get_contents(__DIR__ . "/images/$name");
    $img = Image::fromString($data);
    $img->thumbnail(16);
    $img->thumbnail(20, 20, Vips\Crop::Centre);
    var_dump($img->writeToString(Format::Png) === Image::fromString($data)->writeToString(Format::Png));
}
// Animated input, thumbnailed twice after a write.
$anim = Image::fromFile(__DIR__ . '/images/anim.gif');
$anim->writeToString(Format::Gif);
echo $anim->thumbnail(20)->frames(), ' ', $anim->thumbnail(20)->frames(), "\n";
--EXPECT--
fromFile same=true after=true thumb=32x24 thumbs-equal=true
bool(true)
fromString same=true after=true thumb=32x24 thumbs-equal=true
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
3 3
