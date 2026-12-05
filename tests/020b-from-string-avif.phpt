--TEST--
Image::fromString() reads avif header info
--EXTENSIONS--
libvips
--SKIPIF--
<?php
require __DIR__ . '/loadable.inc';
if (!vips_test_loadable_when_enabled('avif')) die('skip avif not loadable');
if (!is_file(__DIR__ . '/images/quad.avif')) die('skip quad.avif fixture missing');
--INI--
libvips.loaders=jpeg,png,gif,webp,avif,jxl
--FILE--
<?php
use Vips\Format;
use Vips\Image;

$img = Image::fromString(file_get_contents(__DIR__ . '/images/quad.avif'));
printf(
    "%dx%d frames=%d format=%s alpha=%s delays=%s loop=%d\n",
    $img->width(), $img->height(), $img->frames(),
    $img->format() === Format::Avif ? 'ok' : 'WRONG',
    var_export($img->hasAlpha(), true), json_encode($img->frameDelays()), $img->loopCount()
);
--EXPECT--
64x48 frames=1 format=ok alpha=false delays=[] loop=0
