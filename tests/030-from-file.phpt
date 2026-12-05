--TEST--
Image::fromFile() loads stills and animations from plain files
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

$img = Image::fromFile(__DIR__ . '/images/quad.jpg');
var_dump($img->width(), $img->height(), $img->format() === Format::Jpeg);

$anim = Image::fromFile(__DIR__ . '/images/anim.gif');
var_dump($anim->frames(), $anim->format() === Format::Gif);

// file:// is the same plain-files wrapper.
var_dump(Image::fromFile('file://' . __DIR__ . '/images/quad.png')->width());

// Load options apply as for fromString().
try {
    Image::fromFile(__DIR__ . '/images/quad.png', ['maxWidth' => 10]);
} catch (Vips\LimitExceededException $e) {
    echo get_class($e), "\n";
}
try {
    Image::fromFile(__DIR__ . '/images/garbage.bin');
} catch (Vips\UnsupportedFormatException $e) {
    echo get_class($e), "\n";
}
--EXPECT--
int(64)
int(48)
bool(true)
int(3)
bool(true)
int(64)
Vips\LimitExceededException
Vips\UnsupportedFormatException
