--TEST--
JXL save options are validated; quality and distance are mutually exclusive
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (!in_array(Vips\Format::Jxl, Vips\Vips::savableFormats(), true)) die('skip jxl not savable');
--INI--
libvips.loaders=jpeg,png,gif,webp,avif,jxl
zend.exception_ignore_args=1
libvips.allow_untrusted_loaders=jxl
--FILE--
<?php
use Vips\Format;
use Vips\Image;

$img = Image::fromString(file_get_contents(__DIR__ . '/images/quad.png'));
foreach ([
    ['nope' => 1], ['quality' => 80, 'distance' => 1.0], ['distance' => 1.0, 'quality' => 80],
    ['quality' => 0], ['quality' => 101], ['quality' => '85'], ['distance' => -0.5],
    ['distance' => 15.5], ['distance' => NAN], ['distance' => '1'], ['effort' => 0], ['effort' => 10],
    ['quality' => 80, 'lossless' => false, 'effort' => 1, 'keepIcc' => true, 'stripMetadata' => true],
    ['distance' => 0.0, 'effort' => 9],
    ['distance' => 15],
    ['lossless' => true],
] as $options) {
    try {
        $out = $img->writeToString(Format::Jxl, $options);
        echo 'ok: ', Image::fromString($out)->format() === Format::Jxl ? 'loads back' : 'WRONG FORMAT', "\n";
    } catch (Throwable $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}
--EXPECT--
ValueError: Vips\Image::writeToString(): Argument #2 ($options) contains unknown option "nope" for format jxl
ValueError: Vips\Image::writeToString(): Argument #2 ($options) options "quality" and "distance" cannot be used together
ValueError: Vips\Image::writeToString(): Argument #2 ($options) options "quality" and "distance" cannot be used together
ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "quality" must be between 1 and 100
ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "quality" must be between 1 and 100
TypeError: Vips\Image::writeToString(): Argument #2 ($options) option "quality" must be of type int, string given
ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "distance" must be between 0 and 15
ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "distance" must be between 0 and 15
ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "distance" must be between 0 and 15
TypeError: Vips\Image::writeToString(): Argument #2 ($options) option "distance" must be of type float, string given
ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "effort" must be between 1 and 9
ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "effort" must be between 1 and 9
ok: loads back
ok: loads back
ok: loads back
ok: loads back
