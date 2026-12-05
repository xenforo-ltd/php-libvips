--TEST--
Image::multiplyAlpha() scales the alpha band (adding one when missing) and leaves the colours alone
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

function px(Image $i, int $x, int $y): string {
    return implode(',', $i->pixelAt($x, $y));
}
function info(Image $i): string {
    return sprintf('%dx%d %s bands=%d alpha=%s', $i->width(), $i->height(), $i->colourspace(), $i->bands(),
        var_export($i->hasAlpha(), true));
}

$a = Image::fromFile(__DIR__ . '/images/alpha.png');
$m = $a->multiplyAlpha(0.5);
echo 'alpha.png 0.5: ', info($m), ' ', px($m, 0, 0), ' ', px($m, 31, 0), "\n";
$q = Image::fromFile(__DIR__ . '/images/quad.png');
$m = $q->multiplyAlpha(0.5);
echo 'quad.png 0.5: ', info($m), ' ', px($m, 0, 0), ' ', px($m, 63, 47), ' ', $m->format()->value, "\n";
foreach ([0.0, 0.25, 1.0] as $f) {
    $m = $q->multiplyAlpha($f);
    echo "quad.png $f: ", px($m, 0, 0), "\n";
}
// Repeated: 0.5 of 0.5.
echo 'twice: ', px($q->multiplyAlpha(0.5)->multiplyAlpha(0.5), 0, 0), "\n";

// Other band layouts and depths keep their own.
foreach (['grey.png', 'grey-alpha.png', 'rgb16.png', 'cmyk.jpg'] as $name) {
    $m = Image::fromFile(__DIR__ . "/images/$name")->multiplyAlpha(0.5);
    echo "$name: ", info($m), ' a=', $m->pixelAt(0, 0)['alpha'], "\n";
}

// scRGB alpha runs from 0 to 1: scaled, not rounded away. (Read back as 8 bits, within a level.)
function alpha_near(Image $m, float $f): string {
    $a = $m->pixelAt(0, 0)['alpha'];
    return abs($a - $f * 255) <= 1 ? 'ok' : "got $a";
}
foreach (['quad.png', 'alpha.png'] as $name) {
    $sc = Image::fromFile(__DIR__ . "/images/$name")->toColourspace('scrgb');
    foreach ([0.5, 0.7] as $f) {
        $m = $sc->multiplyAlpha($f);
        echo "$name scrgb $f: ", info($m), ' ', alpha_near($m, $f), "\n";
    }
}
$m = Image::fromFile(__DIR__ . '/images/quad.png')->toColourspace('scrgb')->addAlpha()->multiplyAlpha(0.25);
echo 'scrgb addAlpha 0.25: ', info($m), ' ', alpha_near($m, 0.25), "\n";

// Every frame of an animation; the animation survives.
$anim = Image::fromFile(__DIR__ . '/images/anim.gif');
$m = $anim->multiplyAlpha(0.5);
printf("anim.gif: %s frames=%d delays=%s a=%d\n", info($m), $m->frames(), json_encode($m->frameDelays()),
    $m->pixelAt(0, 0)['alpha']);
$r = Image::fromString($m->writeToString(Format::Webp, ['lossless' => true]));
printf("as webp: frames=%d %s\n", $r->frames(), px($r, 0, 0));

// The input is unchanged.
echo 'input: ', info($q), "\n";

foreach ([-0.1, 1.1, -0.0000001, 1.0000001, NAN, INF, -INF] as $f) {
    try {
        $q->multiplyAlpha($f);
        echo "accepted $f\n";
    } catch (ValueError $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}
--EXPECT--
alpha.png 0.5: 32x32 srgb bands=4 alpha=true 255,0,0,128 0,0,0,0
quad.png 0.5: 64x48 srgb bands=4 alpha=true 255,0,0,128 255,255,255,128 png
quad.png 0: 255,0,0,0
quad.png 0.25: 255,0,0,64
quad.png 1: 255,0,0,255
twice: 255,0,0,64
grey.png: 32x32 b-w bands=2 alpha=true a=128
grey-alpha.png: 32x32 b-w bands=2 alpha=true a=64
rgb16.png: 32x32 rgb16 bands=4 alpha=true a=128
cmyk.jpg: 64x48 cmyk bands=5 alpha=true a=128
quad.png scrgb 0.5: 64x48 scrgb bands=4 alpha=true ok
quad.png scrgb 0.7: 64x48 scrgb bands=4 alpha=true ok
alpha.png scrgb 0.5: 32x32 scrgb bands=4 alpha=true ok
alpha.png scrgb 0.7: 32x32 scrgb bands=4 alpha=true ok
scrgb addAlpha 0.25: 64x48 scrgb bands=4 alpha=true ok
anim.gif: 40x30 srgb bands=4 alpha=true frames=3 delays=[100,200,300] a=128
as webp: frames=3 255,0,0,128
input: 64x48 srgb bands=3 alpha=false
ValueError: Vips\Image::multiplyAlpha(): Argument #1 ($factor) must be between 0 and 1
ValueError: Vips\Image::multiplyAlpha(): Argument #1 ($factor) must be between 0 and 1
ValueError: Vips\Image::multiplyAlpha(): Argument #1 ($factor) must be between 0 and 1
ValueError: Vips\Image::multiplyAlpha(): Argument #1 ($factor) must be between 0 and 1
ValueError: Vips\Image::multiplyAlpha(): Argument #1 ($factor) must be between 0 and 1
ValueError: Vips\Image::multiplyAlpha(): Argument #1 ($factor) must be between 0 and 1
ValueError: Vips\Image::multiplyAlpha(): Argument #1 ($factor) must be between 0 and 1
