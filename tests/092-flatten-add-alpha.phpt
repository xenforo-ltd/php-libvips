--TEST--
Image::flatten() composites onto an opaque background and drops alpha; Image::addAlpha() adds an opaque alpha band
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;

function px(Image $i, int $x, int $y): string {
    return implode(',', $i->pixelAt($x, $y));
}
function info(Image $i): string {
    return sprintf('%dx%d %s bands=%d alpha=%s', $i->width(), $i->height(), $i->colourspace(), $i->bands(),
        var_export($i->hasAlpha(), true));
}

$a = Image::fromFile(__DIR__ . '/images/alpha.png');
$f = $a->flatten('#0000ff');
echo 'alpha.png blue: ', info($f), ' ', px($f, 0, 0), ' ', px($f, 31, 0), "\n";
$f = $a->flatten();
echo 'alpha.png default: ', info($f), ' ', px($f, 31, 0), "\n";
$f = $a->flatten([0, 255, 0]);
echo 'alpha.png list: ', px($f, 31, 0), "\n";
// Half-transparent mid grey over red: 128 * 0.502 + 255 * 0.498.
$f = Image::fromFile(__DIR__ . '/images/grey-alpha.png')->flatten('#ff0000');
$p = $f->pixelAt(0, 0);
$g = Image::fromFile(__DIR__ . '/images/grey.png')->pixelAt(0, 0)['red'];
$want = [round($g * 128 / 255 + 255 * 127 / 255), round($g * 128 / 255), round($g * 128 / 255)];
echo 'grey-alpha.png red: ', info($f), ' ',
    max(abs($p['red'] - $want[0]), abs($p['green'] - $want[1]), abs($p['blue'] - $want[2])) <= 2 ? 'ok' : json_encode([$p, $want]), "\n";
$f = Image::fromFile(__DIR__ . '/images/grey-alpha.png')->flatten('white');
echo 'grey-alpha.png white: ', info($f), "\n";

// Nothing to flatten: the image comes back as it was.
foreach (['quad.png', 'grey.png', 'rgb16.png', 'cmyk.jpg'] as $name) {
    $f = Image::fromFile(__DIR__ . "/images/$name")->flatten('#0000ff');
    echo "$name: ", info($f), "\n";
}

// Every frame of an animation.
$anim = Image::fromFile(__DIR__ . '/images/anim.gif')->multiplyAlpha(0);
$f = $anim->flatten('#0000ff');
printf("anim: %s frames=%d delays=%s %s\n", info($f), $f->frames(), json_encode($f->frameDelays()), px($f, 0, 0));

foreach (['transparent', '#ff000080', [1, 2, 3, 4], 'purple', [1, 2], 'nope'] as $bg) {
    try {
        $a->flatten($bg);
        echo 'accepted ', json_encode($bg), "\n";
    } catch (ValueError $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}
echo 'input: ', info($a), "\n";

$q = Image::fromFile(__DIR__ . '/images/quad.png');
$w = $q->addAlpha();
echo 'quad.png addAlpha: ', info($w), ' ', px($w, 0, 0), ' ', $w->format()->value, "\n";
foreach (['alpha.png', 'grey.png', 'grey-alpha.png', 'rgb16.png', 'cmyk.jpg'] as $name) {
    $w = Image::fromFile(__DIR__ . "/images/$name")->addAlpha();
    echo "$name addAlpha: ", info($w), ' a=', $w->pixelAt(0, 0)['alpha'], "\n";
}
$w = Image::fromFile(__DIR__ . '/images/anim.gif')->flatten()->addAlpha();
printf("anim addAlpha: %s frames=%d delays=%s\n", info($w), $w->frames(), json_encode($w->frameDelays()));
echo 'input: ', info($q), "\n";
--EXPECTF--
alpha.png blue: 32x32 srgb bands=3 alpha=false 255,0,0,255 0,0,255,255
alpha.png default: 32x32 srgb bands=3 alpha=false 255,255,255,255
alpha.png list: 0,255,0,255
grey-alpha.png red: 32x32 srgb bands=3 alpha=false ok
grey-alpha.png white: 32x32 b-w bands=1 alpha=false
quad.png: 64x48 srgb bands=3 alpha=false
grey.png: 32x32 b-w bands=1 alpha=false
rgb16.png: 32x32 rgb16 bands=3 alpha=false
cmyk.jpg: 64x48 cmyk bands=4 alpha=false
anim: 40x30 srgb bands=3 alpha=false frames=3 delays=[100,200,300] 0,0,255,255
ValueError: Vips\Image::flatten(): Argument #1 ($background) must be an opaque colour
ValueError: Vips\Image::flatten(): Argument #1 ($background) must be an opaque colour
ValueError: Vips\Image::flatten(): Argument #1 ($background) must be an opaque colour
ValueError: %s
ValueError: %s
ValueError: %s
input: 32x32 srgb bands=4 alpha=true
quad.png addAlpha: 64x48 srgb bands=4 alpha=true 255,0,0,255 png
alpha.png addAlpha: 32x32 srgb bands=4 alpha=true a=255
grey.png addAlpha: 32x32 b-w bands=2 alpha=true a=255
grey-alpha.png addAlpha: 32x32 b-w bands=2 alpha=true a=128
rgb16.png addAlpha: 32x32 rgb16 bands=4 alpha=true a=255
cmyk.jpg addAlpha: 64x48 cmyk bands=5 alpha=true a=255
anim addAlpha: 40x30 srgb bands=4 alpha=true frames=3 delays=[100,200,300]
input: 64x48 srgb bands=3 alpha=false
