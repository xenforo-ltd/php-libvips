--TEST--
Image::pixelAt() reads 8-bit sRGB values and rejects coordinates outside the frame
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;

function px(array $p): string { return implode(',', $p); }

$q = Image::fromFile(__DIR__ . '/images/quad.png');
echo px($q->pixelAt(0, 0)), ' ', px($q->pixelAt(63, 0)), ' ', px($q->pixelAt(0, 47)), ' ', px($q->pixelAt(63, 47)), "\n";
var_dump(array_keys($q->pixelAt(0, 0)));
foreach ([[64, 0], [-1, 0], [0, 48], [0, -1], [PHP_INT_MAX, 0], [0, PHP_INT_MIN]] as [$x, $y]) {
    try {
        $q->pixelAt($x, $y);
        echo "accepted $x,$y\n";
    } catch (ValueError $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}

$g = Image::fromFile(__DIR__ . '/images/grey.png')->pixelAt(1, 1);
var_dump($g['red'] === $g['green'] && $g['green'] === $g['blue'], $g['alpha']);
$ga = Image::fromFile(__DIR__ . '/images/grey-alpha.png')->pixelAt(1, 1);
var_dump($ga['red'] === $ga['green'] && $ga['green'] === $ga['blue']);

echo px(Image::fromFile(__DIR__ . '/images/alpha.png')->pixelAt(0, 0)), ' ',
    px(Image::fromFile(__DIR__ . '/images/alpha.png')->pixelAt(31, 0)), "\n";
echo px(Image::fromFile(__DIR__ . '/images/anim.gif')->pixelAt(0, 0)), "\n";
$all = Image::fromFile(__DIR__ . '/images/anim.gif', ['allFrames' => true]);
echo px($all->pixelAt(0, 0)), ' ', px($all->pixelAt(39, 29)), "\n";
try {
    $all->pixelAt(0, 30);
} catch (ValueError $e) {
    echo $e->getMessage(), "\n";
}
foreach (['rgb16.png', 'cmyk.jpg', 'p3.jpg', 'quad.jpg', 'quad.webp'] as $f) {
    $p = Image::fromFile(__DIR__ . "/images/$f")->pixelAt(0, 0);
    // cmyk.jpg has no profile: libvips' fallback CMYK conversion gives 236,33,40 before 8.15 (seen on
    // 8.12 and 8.14), so allow a few levels either way there.
    if ($f === 'cmyk.jpg' && version_compare(Vips\Vips::version(), '8.15.0', '<')
        && max(abs($p['red'] - 232), abs($p['green'] - 31), abs($p['blue'] - 42)) <= 6) {
        $p = ['red' => 232, 'green' => 31, 'blue' => 42] + $p;
    }
    echo $f, ' ', px($p), "\n";
}
// Unreadable pixels surface as a DecodeException.
// libvips 8.14 and 8.15 do not always report a decode failure: they can return the damaged pixels
// instead (fixed in 8.16). Only there may this be read.
$lenient = version_compare(Vips\Vips::version(), '8.14.0', '>=') && version_compare(Vips\Vips::version(), '8.16.0', '<');
$t = Image::fromFile(__DIR__ . '/images/truncated.jpg', ['failOn' => 'truncated']);
try {
    $t->pixelAt(0, 500);
    echo 'read', $lenient ? ' (libvips 8.14/8.15)' : '', "\n";
} catch (Vips\DecodeException $e) {
    echo get_class($e), "\n";
}
// A time limit that has passed.
ini_set('libvips.max_eval_time', '0.000001');
try {
    Image::fromFile(__DIR__ . '/images/big.png')->pixelAt(10, 10);
    echo "read\n";
} catch (Vips\TimeoutException $e) {
    echo get_class($e), "\n";
}
ini_set('libvips.max_eval_time', '30');
--EXPECTF--
255,0,0,255 0,255,0,255 0,0,255,255 255,255,255,255
array(4) {
  [0]=>
  string(3) "red"
  [1]=>
  string(5) "green"
  [2]=>
  string(4) "blue"
  [3]=>
  string(5) "alpha"
}
ValueError: Vips\Image::pixelAt(): Argument #1 ($x) must be between 0 and 63
ValueError: Vips\Image::pixelAt(): Argument #1 ($x) must be between 0 and 63
ValueError: Vips\Image::pixelAt(): Argument #2 ($y) must be between 0 and 47
ValueError: Vips\Image::pixelAt(): Argument #2 ($y) must be between 0 and 47
ValueError: Vips\Image::pixelAt(): Argument #1 ($x) must be between 0 and 63
ValueError: Vips\Image::pixelAt(): Argument #2 ($y) must be between 0 and 47
bool(true)
int(255)
bool(true)
255,0,0,255 0,0,0,0
255,0,0,255
255,0,0,255 255,0,0,255
Vips\Image::pixelAt(): Argument #2 ($y) must be between 0 and 29
rgb16.png 255,0,0,255
cmyk.jpg 232,31,42,255
p3.jpg 234,51,35,255
quad.jpg 254,0,0,255
quad.webp 255,0,0,255
%r(Vips\\DecodeException|read \(libvips 8\.14\/8\.15\))%r
Vips\TimeoutException
