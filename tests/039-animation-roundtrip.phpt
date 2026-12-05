--TEST--
Animations keep frames, delays and loop through GIF and WebP; other formats get the first frame
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;
use Vips\Vips;

function show(string $label, Image $img): void
{
    printf("%s: %s %dx%d frames=%d delays=[%s] loop=%d\n", $label, $img->format()?->value ?? 'null',
        $img->width(), $img->height(), $img->frames(), implode(',', $img->frameDelays()), $img->loopCount());
}

foreach (['anim.gif', 'anim.webp'] as $name) {
    $anim = Image::fromFile(__DIR__ . "/images/$name");
    show($name, $anim);
    foreach ([Format::Gif, Format::Webp, Format::Png, Format::Jpeg] as $f) {
        show("  -> {$f->value}", Image::fromString($anim->writeToString($f)));
    }
    // Formats that may not be built in: first frame only, too.
    foreach ([Format::Avif, Format::Jxl] as $f) {
        if (in_array($f, Vips::savableFormats(), true) && in_array($f, Vips::loadableFormats(), true)) {
            $back = Image::fromString($anim->writeToString($f));
            if ($back->frames() !== 1 || $back->height() !== 30 || $back->width() !== 40) {
                show("  -> {$f->value} UNEXPECTED", $back);
            }
        }
    }
}

// A still saved as GIF or WebP stays a still.
$still = Image::fromFile(__DIR__ . '/images/quad.png');
show('still -> gif', Image::fromString($still->writeToString(Format::Gif)));
show('still -> webp', Image::fromString($still->writeToString(Format::Webp)));
--EXPECT--
anim.gif: gif 40x30 frames=3 delays=[100,200,300] loop=0
  -> gif: gif 40x30 frames=3 delays=[100,200,300] loop=0
  -> webp: webp 40x30 frames=3 delays=[100,200,300] loop=0
  -> png: png 40x30 frames=1 delays=[] loop=0
  -> jpeg: jpeg 40x30 frames=1 delays=[] loop=0
anim.webp: webp 40x30 frames=3 delays=[100,200,300] loop=0
  -> gif: gif 40x30 frames=3 delays=[100,200,300] loop=0
  -> webp: webp 40x30 frames=3 delays=[100,200,300] loop=0
  -> png: png 40x30 frames=1 delays=[] loop=0
  -> jpeg: jpeg 40x30 frames=1 delays=[] loop=0
still -> gif: gif 64x48 frames=1 delays=[] loop=0
still -> webp: webp 64x48 frames=1 delays=[] loop=0
