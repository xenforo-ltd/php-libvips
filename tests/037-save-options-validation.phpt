--TEST--
Save options are validated per format: unknown keys, ranges and types
--EXTENSIONS--
libvips
--INI--
zend.exception_ignore_args=1
--FILE--
<?php
use Vips\Format;
use Vips\Image;

$img = Image::fromString(file_get_contents(__DIR__ . '/images/quad.png'));

function attempt(Image $img, Format $f, array $options): void
{
    try {
        $out = $img->writeToString($f, $options);
        echo "  ok: ", Image::fromString($out)->format() === $f ? 'loads back' : 'WRONG FORMAT', "\n";
    } catch (Throwable $e) {
        echo '  ', get_class($e), ': ', $e->getMessage(), "\n";
    }
}

$bad = [
    'all' => [
        ['nope' => 1],
        [0 => true],
        ['keepIcc' => 1],
        ['stripMetadata' => 'yes'],
    ],
    'jpeg' => [
        ['quality' => 0], ['quality' => 101], ['quality' => '85'], ['quality' => 85.0],
        ['progressive' => 1], ['optimizeCoding' => null], ['compression' => 6],
    ],
    'png' => [
        ['compression' => 10], ['compression' => -1], ['palette' => 'true'], ['quality' => 80],
    ],
    'gif' => [
        ['bitdepth' => 9], ['bitdepth' => 0], ['effort' => 0], ['effort' => 11],
        ['dither' => 1.5], ['dither' => -0.1], ['dither' => NAN], ['dither' => '0.5'],
    ],
    'webp' => [
        ['effort' => 7], ['effort' => -1], ['quality' => 0], ['quality' => 101], ['quality' => '85'],
        ['lossless' => 0],
    ],
];

$good = [
    'jpeg' => [
        ['quality' => 85, 'progressive' => true, 'optimizeCoding' => true, 'keepIcc' => false, 'stripMetadata' => true],
        ['quality' => 1], ['quality' => 100], ['progressive' => false, 'stripMetadata' => false],
    ],
    'png' => [
        ['compression' => 0, 'palette' => true, 'keepIcc' => true, 'stripMetadata' => true],
        ['compression' => 9, 'palette' => false],
    ],
    'gif' => [
        ['effort' => 1, 'dither' => 0, 'bitdepth' => 1, 'keepIcc' => false, 'stripMetadata' => false],
        ['effort' => 10, 'dither' => 1.0, 'bitdepth' => 8],
        ['dither' => 0.5],
    ],
    'webp' => [
        ['quality' => 80, 'lossless' => false, 'effort' => 0, 'keepIcc' => true, 'stripMetadata' => true],
        ['lossless' => true, 'effort' => 6],
    ],
];

// avif and jxl depend on the libvips build: 037b and 037c cover them.
foreach ([Format::Jpeg, Format::Png, Format::Gif, Format::Webp] as $f) {
    echo "{$f->value}:\n";
    foreach (array_merge($bad['all'], $bad[$f->value]) as $options) {
        attempt($img, $f, $options);
    }
    foreach ($good[$f->value] as $options) {
        attempt($img, $f, $options);
    }
}
--EXPECT--
jpeg:
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) contains unknown option "nope" for format jpeg
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) must only have string keys
  TypeError: Vips\Image::writeToString(): Argument #2 ($options) option "keepIcc" must be of type bool, int given
  TypeError: Vips\Image::writeToString(): Argument #2 ($options) option "stripMetadata" must be of type bool, string given
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "quality" must be between 1 and 100
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "quality" must be between 1 and 100
  TypeError: Vips\Image::writeToString(): Argument #2 ($options) option "quality" must be of type int, string given
  TypeError: Vips\Image::writeToString(): Argument #2 ($options) option "quality" must be of type int, float given
  TypeError: Vips\Image::writeToString(): Argument #2 ($options) option "progressive" must be of type bool, int given
  TypeError: Vips\Image::writeToString(): Argument #2 ($options) option "optimizeCoding" must be of type bool, null given
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) contains unknown option "compression" for format jpeg
  ok: loads back
  ok: loads back
  ok: loads back
  ok: loads back
png:
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) contains unknown option "nope" for format png
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) must only have string keys
  TypeError: Vips\Image::writeToString(): Argument #2 ($options) option "keepIcc" must be of type bool, int given
  TypeError: Vips\Image::writeToString(): Argument #2 ($options) option "stripMetadata" must be of type bool, string given
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "compression" must be between 0 and 9
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "compression" must be between 0 and 9
  TypeError: Vips\Image::writeToString(): Argument #2 ($options) option "palette" must be of type bool, string given
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) contains unknown option "quality" for format png
  ok: loads back
  ok: loads back
gif:
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) contains unknown option "nope" for format gif
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) must only have string keys
  TypeError: Vips\Image::writeToString(): Argument #2 ($options) option "keepIcc" must be of type bool, int given
  TypeError: Vips\Image::writeToString(): Argument #2 ($options) option "stripMetadata" must be of type bool, string given
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "bitdepth" must be between 1 and 8
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "bitdepth" must be between 1 and 8
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "effort" must be between 1 and 10
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "effort" must be between 1 and 10
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "dither" must be between 0 and 1
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "dither" must be between 0 and 1
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "dither" must be between 0 and 1
  TypeError: Vips\Image::writeToString(): Argument #2 ($options) option "dither" must be of type float, string given
  ok: loads back
  ok: loads back
  ok: loads back
webp:
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) contains unknown option "nope" for format webp
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) must only have string keys
  TypeError: Vips\Image::writeToString(): Argument #2 ($options) option "keepIcc" must be of type bool, int given
  TypeError: Vips\Image::writeToString(): Argument #2 ($options) option "stripMetadata" must be of type bool, string given
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "effort" must be between 0 and 6
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "effort" must be between 0 and 6
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "quality" must be between 1 and 100
  ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "quality" must be between 1 and 100
  TypeError: Vips\Image::writeToString(): Argument #2 ($options) option "quality" must be of type int, string given
  TypeError: Vips\Image::writeToString(): Argument #2 ($options) option "lossless" must be of type bool, int given
  ok: loads back
  ok: loads back
