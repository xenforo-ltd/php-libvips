--TEST--
Image::thumbnail() reports decode failures, and the time limit stops its work
--EXTENSIONS--
libvips
zlib
--INI--
libvips.concurrency=1
--FILE--
<?php
use Vips\Crop;
use Vips\Format;
use Vips\Image;
use Vips\Size;

// Truncated data with failOn: the shrink-on-load path decodes during thumbnail().
$t = Image::fromFile(__DIR__ . '/images/truncated.jpg', ['failOn' => 'truncated']);
try {
    $t->thumbnail(64)->writeToString(Format::Png);
    echo "decoded\n";
} catch (Vips\DecodeException $e) {
    echo get_class($e), "\n";
}
// Without failOn the damaged part is filled in.
echo Image::fromFile(__DIR__ . '/images/truncated.jpg')->thumbnail(64)->width(), "\n";

// The crop, the resize it is cut from and the attention search all run under the limit: a limited
// run stops early instead of finishing and only then reporting the timeout.
require __DIR__ . '/noise-png.inc';
$noise = Image::fromString(vips_test_noise_png(1200, 1200));
$t0 = hrtime(true);
$full = $noise->thumbnail(4000, 3000, Crop::Attention, Size::Both);
$unlimited = hrtime(true) - $t0;
echo $full->width(), 'x', $full->height(), "\n";
unset($full);
ini_set('libvips.max_eval_time', '0.005');
foreach ([Crop::Attention, Crop::Centre] as $crop) {
    $t0 = hrtime(true);
    try {
        $noise->thumbnail(4000, 3000, $crop, Size::Both);
        echo "done\n";
    } catch (Vips\TimeoutException $e) {
        $limited = hrtime(true) - $t0;
        echo $crop->name, ' ', get_class($e), ' ', var_export($limited < $unlimited / 3, true), "\n";
    }
}
ini_set('libvips.max_eval_time', '30');

ini_set('libvips.max_eval_time', '0.000001');
foreach ([Crop::None, Crop::Centre] as $crop) {
    try {
        Image::fromFile(__DIR__ . '/images/big.png')->thumbnail(100, 100, crop: $crop)->writeToString(Format::Png);
        echo "done\n";
    } catch (Vips\TimeoutException $e) {
        echo $crop->name, ' ', get_class($e), "\n";
    }
}
ini_set('libvips.max_eval_time', '30');
// The image is still usable after a timeout.
$big = Image::fromFile(__DIR__ . '/images/big.png');
ini_set('libvips.max_eval_time', '0.000001');
try {
    $big->thumbnail(100, 100, Crop::Attention);
} catch (Vips\TimeoutException $e) {
    echo get_class($e), "\n";
}
ini_set('libvips.max_eval_time', '30');
echo $big->thumbnail(100)->width(), ' ', $big->thumbnail(100, 100, Crop::Attention)->width(), "\n";
--EXPECT--
Vips\DecodeException
64
4000x3000
Attention Vips\TimeoutException true
Centre Vips\TimeoutException true
None Vips\TimeoutException
Centre Vips\TimeoutException
Vips\TimeoutException
100 100
