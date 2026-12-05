--TEST--
Image::thumbnail() crops to exactly the box when shrink-on-load rounds a side up
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Crop;
use Vips\Format;
use Vips\Image;

// JPEG shrink-on-load decodes at 1/2, 1/4 or 1/8 and the shrink is then worked out again on the
// smaller image, so the side that does not limit the fill can come out a pixel larger than predicted.
function jpeg(int $w, int $h): Image
{
    return Image::fromString(Image::blank($w, $h, '#336699')->writeToString(Format::Jpeg));
}

$img = jpeg(1188, 1183);
foreach ([[Crop::Centre, false], [Crop::Attention, false], [Crop::Attention, true], [Crop::Entropy, false]] as [$crop, $orient]) {
    $t = $img->thumbnail(100, 100, $crop, autoOrient: $orient);
    printf("%s%s %dx%d\n", $crop->name, $orient ? '+autoOrient' : '', $t->width(), $t->height());
}

$wrong = [];
foreach ([[1188, 1183], [1192, 1187], [1204, 1201], [1228, 1222], [1183, 1188], [1201, 1204], [1210, 1197]] as [$w, $h]) {
    $src = jpeg($w, $h);
    foreach ([64, 100, 150] as $box) {
        $t = $src->thumbnail($box, $box, Crop::Centre);
        if ($t->width() !== $box || $t->height() !== $box) {
            $wrong[] = "{$w}x{$h} box $box: {$t->width()}x{$t->height()}";
        }
        $t = $src->thumbnail($box, intdiv($box, 2), Crop::Centre);
        if ($t->width() !== $box || $t->height() !== intdiv($box, 2)) {
            $wrong[] = "{$w}x{$h} box {$box}x" . intdiv($box, 2) . ": {$t->width()}x{$t->height()}";
        }
    }
}
var_dump($wrong);
--EXPECT--
Centre 100x100
Attention 100x100
Attention+autoOrient 100x100
Entropy 100x100
array(0) {
}
