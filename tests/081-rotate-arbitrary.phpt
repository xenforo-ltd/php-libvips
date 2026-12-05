--TEST--
Image::rotate() by other angles grows the canvas and fills it with the background
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;

require __DIR__ . '/gif-frames.inc';

function px(Image $i, int $x, int $y): string {
    $p = $i->pixelAt($x, $y);
    return vips_test_colour_name($p) . '/' . $p['alpha'];
}

$q = Image::fromFile(__DIR__ . '/images/quad.png');

// Transparent by default: an alpha band is added for the uncovered corners.
$r = $q->rotate(45);
printf("45: %dx%d alpha=%s bands=%d corner alpha=%d\n", $r->width(), $r->height(),
    var_export($r->hasAlpha(), true), $r->bands(), $r->pixelAt(0, 0)['alpha']);
// Clockwise: the top corner of the turned image is the old top-left (red), the right corner the old
// top-right (green), the bottom the old bottom-right (white), the left the old bottom-left (blue).
$cx = intdiv($r->width(), 2);
$cy = intdiv($r->height(), 2);
echo '45 points: ', implode(',', [px($r, $cx - 4, 6), px($r, $r->width() - 7, $cy + 4),
    px($r, $cx + 4, $r->height() - 7), px($r, 6, $cy - 4)]), "\n";

// An opaque background needs no alpha.
$r = $q->rotate(45, 'white');
printf("45 white: %dx%d alpha=%s corner=%s\n", $r->width(), $r->height(),
    var_export($r->hasAlpha(), true), px($r, 0, 0));
$r = $q->rotate(-45, [0, 0, 255]);
printf("-45 blue: %dx%d alpha=%s corner=%s\n", $r->width(), $r->height(),
    var_export($r->hasAlpha(), true), px($r, 0, 0));
// A translucent one does.
$r = $q->rotate(30, '#00ff0080');
printf("30 half-green: %dx%d alpha=%s corner=%s\n", $r->width(), $r->height(),
    var_export($r->hasAlpha(), true), px($r, 0, 0));

// Translucent mid-tones keep their colour: libvips resamples with premultiplied alpha, and the
// background must not be scaled (or clipped) on the way back.
foreach (['quad.png', 'grey.png', 'alpha.png'] as $name) {
    foreach (['#80808080', [100, 100, 100, 128], '#33669980'] as $bg) {
        $r = Image::fromFile(__DIR__ . "/images/$name")->rotate(30, $bg);
        $p = $r->pixelAt(0, 0);
        $want = is_array($bg) ? $bg : array_map('hexdec', str_split(substr($bg, 1), 2));
        $got = [$p['red'], $p['green'], $p['blue'], $p['alpha']];
        $ok = max(array_map(fn ($a, $b) => abs($a - $b), $got, $want)) <= 2;
        printf("%s %s: %s\n", $name, json_encode($bg), $ok ? 'ok' : 'got ' . json_encode($got));
    }
}

// Nearly a right angle: the same corners as the right angle, a pixel larger.
$r = $q->rotate(89.5, 'black');
printf("89.5: %dx%d %s\n", $r->width(), $r->height(), implode(',', [px($r, 5, 5),
    px($r, $r->width() - 6, 5), px($r, 5, $r->height() - 6), px($r, $r->width() - 6, $r->height() - 6)]));
$r = $q->rotate(-89.5, 'black');
printf("-89.5: %dx%d %s\n", $r->width(), $r->height(), implode(',', [px($r, 5, 5),
    px($r, $r->width() - 6, 5), px($r, 5, $r->height() - 6), px($r, $r->width() - 6, $r->height() - 6)]));

// An image that already has alpha keeps it, and a grey one takes a coloured background.
$r = Image::fromFile(__DIR__ . '/images/alpha.png')->rotate(10);
printf("alpha.png: %dx%d bands=%d corner=%s\n", $r->width(), $r->height(), $r->bands(), px($r, 0, 0));
$r = Image::fromFile(__DIR__ . '/images/grey.png')->rotate(10, '#ff0000');
printf("grey.png: %dx%d bands=%d corner=%s\n", $r->width(), $r->height(), $r->bands(), px($r, 0, 0));
$r = Image::fromFile(__DIR__ . '/images/grey.png')->rotate(10, 'white');
printf("grey.png white: %dx%d corner=%s\n", $r->width(), $r->height(), px($r, 0, 0));
$r = Image::fromFile(__DIR__ . '/images/rgb16.png')->rotate(10, 'white');
printf("rgb16.png: %dx%d corner=%s\n", $r->width(), $r->height(), px($r, 0, 0));
$r = Image::fromFile(__DIR__ . '/images/cmyk.jpg')->rotate(10, 'white');
printf("cmyk.jpg: %s corner=%s\n", $r->colourspace(), px($r, 0, 0));

// Bad angles and backgrounds.
foreach ([NAN, INF, -INF] as $deg) {
    try {
        $q->rotate($deg);
    } catch (ValueError $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}
foreach (['purple', [1, 2], [1, 2, 300]] as $bg) {
    try {
        $q->rotate(45, $bg);
    } catch (ValueError $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}
--EXPECT--
45: 79x79 alpha=true bands=4 corner alpha=0
45 points: red/255,green/255,white/255,blue/255
45 white: 79x79 alpha=false corner=white/255
-45 blue: 79x79 alpha=false corner=blue/255
30 half-green: 79x74 alpha=true corner=green/128
quad.png "#80808080": ok
quad.png [100,100,100,128]: ok
quad.png "#33669980": ok
grey.png "#80808080": ok
grey.png [100,100,100,128]: ok
grey.png "#33669980": ok
alpha.png "#80808080": ok
alpha.png [100,100,100,128]: ok
alpha.png "#33669980": ok
89.5: 49x64 blue/255,red/255,white/255,green/255
-89.5: 49x64 green/255,white/255,red/255,blue/255
alpha.png: 37x37 bands=4 corner={"red":0,"green":0,"blue":0,"alpha":0}/0
grey.png: 37x37 bands=3 corner=red/255
grey.png white: 37x37 corner=white/255
rgb16.png: 37x37 corner=white/255
cmyk.jpg: srgb corner=white/255
ValueError: Vips\Image::rotate(): Argument #1 ($degrees) must be a finite number
ValueError: Vips\Image::rotate(): Argument #1 ($degrees) must be a finite number
ValueError: Vips\Image::rotate(): Argument #1 ($degrees) must be a finite number
ValueError: Vips\Image::rotate(): Argument #2 ($background) must be white, black, transparent, #rgb, #rrggbb, #rrggbbaa, or a list of 3 or 4 integers between 0 and 255
ValueError: Vips\Image::rotate(): Argument #2 ($background) must have 3 or 4 elements, 2 given
ValueError: Vips\Image::rotate(): Argument #2 ($background) must contain integers between 0 and 255, 300 given at index 2
