--TEST--
Image::fromString() reads header info for stills
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

function load(string $name): Image
{
    return Image::fromString(file_get_contents(__DIR__ . '/images/' . $name));
}

foreach (['jpg' => Format::Jpeg, 'png' => Format::Png, 'webp' => Format::Webp, 'gif' => Format::Gif] as $ext => $format) {
    $img = load("quad.$ext");
    printf(
        "%s: %dx%d frames=%d format=%s bands=%d alpha=%s delays=%s loop=%d\n",
        $ext, $img->width(), $img->height(), $img->frames(),
        $img->format() === $format ? 'ok' : 'WRONG', $img->bands(),
        var_export($img->hasAlpha(), true), json_encode($img->frameDelays()), $img->loopCount()
    );
}

$alpha = load('alpha.png');
printf("alpha.png: alpha=%s bands=%d\n", var_export($alpha->hasAlpha(), true), $alpha->bands());
printf("orient-6.jpg: %d\n", load('orient-6.jpg')->orientation());
printf("quad.jpg orientation: %d\n", load('quad.jpg')->orientation());
for ($i = 2; $i <= 8; $i++) {
    echo load("orient-$i.jpg")->orientation();
}
echo "\n";
printf("p3.jpg icc: %s\n", var_export(load('p3.jpg')->hasIccProfile(), true));
printf("quad.png icc: %s\n", var_export(load('quad.png')->hasIccProfile(), true));
printf("cmyk.jpg: %s\n", load('cmyk.jpg')->colourspace());
printf("quad.png: %s\n", load('quad.png')->colourspace());
printf("grey.png: %s %d\n", load('grey.png')->colourspace(), load('grey.png')->bands());
printf("grey-alpha.png: %s\n", var_export(load('grey-alpha.png')->hasAlpha(), true));
printf("rgb16.png: %s\n", load('rgb16.png')->colourspace());
--EXPECT--
jpg: 64x48 frames=1 format=ok bands=3 alpha=false delays=[] loop=0
png: 64x48 frames=1 format=ok bands=3 alpha=false delays=[] loop=0
webp: 64x48 frames=1 format=ok bands=3 alpha=false delays=[] loop=0
gif: 64x48 frames=1 format=ok bands=3 alpha=false delays=[] loop=0
alpha.png: alpha=true bands=4
orient-6.jpg: 6
quad.jpg orientation: 1
2345678
p3.jpg icc: true
quad.png icc: false
cmyk.jpg: cmyk
quad.png: srgb
grey.png: b-w 1
grey-alpha.png: true
rgb16.png: rgb16
