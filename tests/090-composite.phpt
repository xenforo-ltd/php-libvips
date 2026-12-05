--TEST--
Image::composite() draws an overlay onto the image; the result is 8-bit sRGB, with alpha if either had it
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\BlendMode;
use Vips\Image;

function px(Image $i, int $x, int $y): string {
    return implode(',', $i->pixelAt($x, $y));
}
// "ok" when the pixel is within 2 of the expected red, green, blue and alpha.
function near(Image $i, int $x, int $y, array $want): string {
    $got = array_values($i->pixelAt($x, $y));
    $ok = max(array_map(fn ($a, $b) => abs($a - $b), $got, $want)) <= 2;
    return $ok ? 'ok' : 'got ' . implode(',', $got) . ' want ' . implode(',', $want);
}
function info(Image $i): string {
    return sprintf('%dx%d %s bands=%d', $i->width(), $i->height(), $i->colourspace(), $i->bands());
}

$black = Image::blank(64, 48, 'black');
$c = $black->composite(Image::blank(10, 10, '#ff0000'), 5, 5);
echo info($c), ': ', px($c, 5, 5), ' ', px($c, 14, 14), ' ', px($c, 4, 4), ' ', px($c, 15, 15), "\n";

// Translucent overlays blend at mid-tones (libvips premultiplies and unpremultiplies itself).
$half = Image::blank(10, 10, '#ff000080');
$c = $black->composite($half, 0, 0);
echo 'half red over black: ', info($c), ' ', near($c, 0, 0, [128, 0, 0, 255]), ' ', px($c, 10, 10), "\n";
$c = Image::blank(64, 48, '#808080')->composite($half, 0, 0);
echo 'half red over grey: ', near($c, 0, 0, [192, 64, 64, 255]), "\n";
// Over a translucent base: alpha 0.502 + 0.502 * 0.498 = 0.752, red 0.502 / 0.752, blue 0.25 / 0.752.
$c = Image::blank(64, 48, '#0000ff80')->composite($half, 0, 0);
echo 'half red over half blue: ', info($c), ' ', near($c, 0, 0, [170, 0, 85, 192]), ' ', px($c, 20, 20), "\n";
$c = Image::blank(64, 48, 'transparent')->composite($half, 0, 0);
echo 'half red over transparent: ', near($c, 0, 0, [255, 0, 0, 128]), ' ', px($c, 20, 20), "\n";
// An opaque base keeps its alpha band opaque.
$c = Image::blank(64, 48, [0, 0, 0, 255])->composite(Image::blank(4, 4, 'white'), 0, 0);
echo 'opaque base with alpha: ', info($c), ' ', px($c, 0, 0), ' ', px($c, 4, 4), "\n";

// Partly or wholly outside the base: clipped, never an error.
$red = Image::blank(10, 10, '#ff0000');
foreach ([[60, 5], [-5, -5], [-9, 40], [1000, 1000], [-1000, 0], [64, 48], [-10, -10]] as [$x, $y]) {
    $c = $black->composite($red, $x, $y);
    echo "at $x,$y: ", info($c), ' ', px($c, 63, 5), ' ', px($c, 0, 0), ' ', px($c, 0, 47), "\n";
}
// Coordinates libvips cannot hold.
foreach ([[PHP_INT_MAX, 0], [0, PHP_INT_MIN], [1000000000, 0], [0, -1000000000]] as [$x, $y]) {
    try {
        $black->composite($red, $x, $y);
        echo "accepted $x,$y\n";
    } catch (ValueError $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}

// Every blend mode.
$quad = Image::fromFile(__DIR__ . '/images/quad.png');
$grey = Image::blank(64, 48, '#808080');
foreach (BlendMode::cases() as $mode) {
    $c = $quad->composite($grey, 0, 0, $mode);
    echo $mode->name, ': ', info($c), ' ', px($c, 0, 0), ' ', px($c, 63, 47), "\n";
}

// Unusual bases and overlays become 8-bit sRGB.
foreach (['grey.png', 'grey-alpha.png', 'rgb16.png', 'cmyk.jpg', 'alpha.png', 'quad.jpg'] as $name) {
    $img = Image::fromFile(__DIR__ . "/images/$name");
    $c = $img->composite($red, 0, 0);
    $o = $black->composite($img, 0, 0);
    echo "$name: base ", info($c), ' ', px($c, 0, 0), ' ', $c->format()->value, '; overlay ', info($o), "\n";
}
// The transparent half of alpha.png leaves the base showing through.
$c = Image::blank(32, 32, '#00ff00')->composite(Image::fromFile(__DIR__ . '/images/alpha.png'), 0, 0);
echo 'alpha.png over green: ', px($c, 0, 0), ' ', px($c, 31, 0), "\n";

// An image composited onto itself, offset so its red quarter lands on its white one.
$c = $quad->composite($quad, 32, 24);
echo 'self: ', info($c), ' ', px($c, 0, 0), ' ', px($c, 63, 0), ' ', px($c, 63, 47), ' ', px($c, 32, 24), "\n";
// Saved and reloaded, in the base's format.
$r = Image::fromString($c->writeToString($c->format()));
echo 'saved: ', $r->format()->value, ' ', info($r), ' ', px($r, 63, 47), "\n";
// The inputs are unchanged.
echo 'inputs: ', info($quad), ' ', px($quad, 63, 47), '; ', info($black), "\n";
--EXPECTF--
64x48 srgb bands=3: 255,0,0,255 255,0,0,255 0,0,0,255 0,0,0,255
half red over black: 64x48 srgb bands=4 ok 0,0,0,255
half red over grey: ok
half red over half blue: 64x48 srgb bands=4 ok 0,0,255,128
half red over transparent: ok 0,0,0,0
opaque base with alpha: 64x48 srgb bands=4 255,255,255,255 0,0,0,255
at 60,5: 64x48 srgb bands=3 255,0,0,255 0,0,0,255 0,0,0,255
at -5,-5: 64x48 srgb bands=3 0,0,0,255 255,0,0,255 0,0,0,255
at -9,40: 64x48 srgb bands=3 0,0,0,255 0,0,0,255 255,0,0,255
at 1000,1000: 64x48 srgb bands=3 0,0,0,255 0,0,0,255 0,0,0,255
at -1000,0: 64x48 srgb bands=3 0,0,0,255 0,0,0,255 0,0,0,255
at 64,48: 64x48 srgb bands=3 0,0,0,255 0,0,0,255 0,0,0,255
at -10,-10: 64x48 srgb bands=3 0,0,0,255 0,0,0,255 0,0,0,255
ValueError: Vips\Image::composite(): Argument #2 ($x) must be between -%d and %d
ValueError: Vips\Image::composite(): Argument #3 ($y) must be between -%d and %d
ValueError: Vips\Image::composite(): Argument #2 ($x) must be between -%d and %d
ValueError: Vips\Image::composite(): Argument #3 ($y) must be between -%d and %d
Over: 64x48 srgb bands=3 128,128,128,255 128,128,128,255
Multiply: 64x48 srgb bands=3 128,0,0,255 128,128,128,255
Screen: 64x48 srgb bands=3 255,128,128,255 255,255,255,255
Overlay: 64x48 srgb bands=3 255,0,0,255 255,255,255,255
grey.png: base 32x32 srgb bands=3 255,0,0,255 png; overlay 64x48 srgb bands=3
grey-alpha.png: base 32x32 srgb bands=4 255,0,0,255 png; overlay 64x48 srgb bands=4
rgb16.png: base 32x32 srgb bands=3 255,0,0,255 png; overlay 64x48 srgb bands=3
cmyk.jpg: base 64x48 srgb bands=3 255,0,0,255 jpeg; overlay 64x48 srgb bands=3
alpha.png: base 32x32 srgb bands=4 255,0,0,255 png; overlay 64x48 srgb bands=4
quad.jpg: base 64x48 srgb bands=3 255,0,0,255 jpeg; overlay 64x48 srgb bands=3
alpha.png over green: 255,0,0,255 0,255,0,255
self: 64x48 srgb bands=3 255,0,0,255 0,255,0,255 255,0,0,255 255,0,0,255
saved: png 64x48 srgb bands=3 255,0,0,255
inputs: 64x48 srgb bands=3 255,255,255,255; 64x48 srgb bands=3
