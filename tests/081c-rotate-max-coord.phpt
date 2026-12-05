--TEST--
Image::rotate() refuses a bounding box larger than libvips supports, whatever the limits
--EXTENSIONS--
libvips
--INI--
libvips.max_width=0
libvips.max_height=0
libvips.max_pixels=0
libvips.max_total_pixels=0
--FILE--
<?php
use Vips\Image;
use Vips\LimitExceededException;

// Lazy: nothing is allocated for either image. The largest coordinate is 10000000 in older libvips
// releases, 100000000 in newer ones: take the largest blank one that can be made.
try {
    $b = Image::blank(80000000, 80000000);
} catch (LimitExceededException $e) {
    $b = Image::blank(8000000, 8000000);
}
foreach ([90, 30, 45, -135] as $deg) {
    try {
        $r = $b->rotate($deg);
        printf("%s: %s\n", $deg, $r->width() === $b->height() && $r->height() === $b->width() ? 'turned' : 'WRONG');
    } catch (LimitExceededException $e) {
        echo "$deg: ", get_class($e), ': ', $e->getMessage(), "\n";
    }
}
--EXPECT--
90: turned
30: Vips\LimitExceededException: Image size exceeds the largest size libvips supports
45: Vips\LimitExceededException: Image size exceeds the largest size libvips supports
-135: Vips\LimitExceededException: Image size exceeds the largest size libvips supports
