--TEST--
Image::fromString() reads jxl header info
--EXTENSIONS--
libvips
--INI--
libvips.loaders=jpeg,png,gif,webp,avif,jxl
libvips.allow_untrusted_loaders=jxl
--SKIPIF--
<?php
// Savable means libvips has libjxl; loading also needs the opt-in above, which older run-tests
// versions do not apply to this section.
if (!in_array(Vips\Format::Jxl, Vips\Vips::savableFormats(), true)) die('skip jxl not available');
if (!is_file(__DIR__ . '/images/quad.jxl')) die('skip quad.jxl fixture missing');
--FILE--
<?php
use Vips\Format;
use Vips\Image;

$img = Image::fromString(file_get_contents(__DIR__ . '/images/quad.jxl'));
printf(
    "%dx%d frames=%d format=%s alpha=%s delays=%s loop=%d\n",
    $img->width(), $img->height(), $img->frames(),
    $img->format() === Format::Jxl ? 'ok' : 'WRONG',
    var_export($img->hasAlpha(), true), json_encode($img->frameDelays()), $img->loopCount()
);
--EXPECT--
64x48 frames=1 format=ok alpha=false delays=[] loop=0
