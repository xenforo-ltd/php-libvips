--TEST--
Load options may tighten the INI limits but never loosen them
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;

$data = file_get_contents(__DIR__ . '/images/quad.png');
$anim = file_get_contents(__DIR__ . '/images/anim.gif');

function attempt(string $data, array $options): void
{
    try {
        $img = Image::fromString($data, $options);
        echo 'loaded ', $img->width(), 'x', $img->height(), "\n";
    } catch (Throwable $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}

attempt($data, ['maxWidth' => 63]);
attempt($data, ['maxHeight' => 47]);
attempt($data, ['maxPixels' => 3071]);
attempt($anim, ['maxFrames' => 2]);
attempt($anim, ['maxTotalPixels' => 3599]);
attempt($data, ['maxWidth' => 64, 'maxHeight' => 48, 'maxPixels' => 3072, 'maxFrames' => 1, 'maxTotalPixels' => 3072, 'failOn' => 'error', 'allFrames' => true]);
attempt($data, ['maxWidth' => 20000]);
attempt($data, ['maxWidth' => 0]);
attempt($data, ['maxWidth' => -1]);
attempt($data, ['nope' => 1]);
attempt($data, [0 => 1]);
attempt($data, ['maxWidth' => 'x']);
attempt($data, ['maxWidth' => '63']);
attempt($data, ['maxWidth' => 63.0]);
attempt($data, ['allFrames' => 1]);
attempt($data, ['failOn' => 'bogus']);
attempt($data, ['failOn' => 1]);
--EXPECT--
Vips\LimitExceededException: Image width 64 exceeds the limit of 63
Vips\LimitExceededException: Image height 48 exceeds the limit of 47
Vips\LimitExceededException: Image size 64x48 exceeds the limit of 3071 pixels
Vips\LimitExceededException: Image frame count 3 exceeds the limit of 2
Vips\LimitExceededException: Image total pixel count (all frames) exceeds the limit of 3599
loaded 64x48
ValueError: Vips\Image::fromString(): Argument #2 ($options) option "maxWidth" must not exceed libvips.max_width (16384)
ValueError: Vips\Image::fromString(): Argument #2 ($options) option "maxWidth" must be greater than 0
ValueError: Vips\Image::fromString(): Argument #2 ($options) option "maxWidth" must be greater than 0
ValueError: Vips\Image::fromString(): Argument #2 ($options) contains unknown option "nope"
ValueError: Vips\Image::fromString(): Argument #2 ($options) must only have string keys
TypeError: Vips\Image::fromString(): Argument #2 ($options) option "maxWidth" must be of type int, string given
TypeError: Vips\Image::fromString(): Argument #2 ($options) option "maxWidth" must be of type int, string given
TypeError: Vips\Image::fromString(): Argument #2 ($options) option "maxWidth" must be of type int, float given
TypeError: Vips\Image::fromString(): Argument #2 ($options) option "allFrames" must be of type bool, int given
ValueError: Vips\Image::fromString(): Argument #2 ($options) option "failOn" must be one of "none", "truncated", "error", "warning"
TypeError: Vips\Image::fromString(): Argument #2 ($options) option "failOn" must be of type string, int given
