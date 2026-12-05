--TEST--
AVIF save options are validated
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (!in_array(Vips\Format::Avif, Vips\Vips::savableFormats(), true)) die('skip avif not savable');
--INI--
zend.exception_ignore_args=1
--FILE--
<?php
use Vips\Format;
use Vips\Image;

$img = Image::fromString(file_get_contents(__DIR__ . '/images/quad.png'));
foreach ([
    ['nope' => 1], ['effort' => 10], ['effort' => -1], ['quality' => 0], ['quality' => 101],
    ['quality' => '85'], ['lossless' => 'no'], ['compression' => 9], ['distance' => 1.0],
    ['quality' => 60, 'lossless' => false, 'effort' => 0, 'keepIcc' => true, 'stripMetadata' => true],
    ['lossless' => true, 'effort' => 9],
] as $options) {
    try {
        $out = $img->writeToString(Format::Avif, $options);
        // Where libvips flags heifload as untrusted, AVIF input is refused: check the file type instead.
        $avif = in_array(Format::Avif, Vips\Vips::loadableFormats(), true)
            ? Image::fromString($out)->format() === Format::Avif : substr($out, 4, 8) === 'ftypavif';
        echo 'ok: ', $avif ? 'loads back' : 'WRONG FORMAT', "\n";
    } catch (Throwable $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}
--EXPECT--
ValueError: Vips\Image::writeToString(): Argument #2 ($options) contains unknown option "nope" for format avif
ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "effort" must be between 0 and 9
ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "effort" must be between 0 and 9
ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "quality" must be between 1 and 100
ValueError: Vips\Image::writeToString(): Argument #2 ($options) option "quality" must be between 1 and 100
TypeError: Vips\Image::writeToString(): Argument #2 ($options) option "quality" must be of type int, string given
TypeError: Vips\Image::writeToString(): Argument #2 ($options) option "lossless" must be of type bool, string given
ValueError: Vips\Image::writeToString(): Argument #2 ($options) contains unknown option "compression" for format avif
ValueError: Vips\Image::writeToString(): Argument #2 ($options) contains unknown option "distance" for format avif
ok: loads back
ok: loads back
