--TEST--
allFrames => false loads only the first frame
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;

foreach (['anim.gif', 'anim.webp'] as $name) {
    $img = Image::fromString(file_get_contents(__DIR__ . '/images/' . $name), ['allFrames' => false]);
    printf("%s: %dx%d frames=%d delays=%s\n", $name, $img->width(), $img->height(), $img->frames(), json_encode($img->frameDelays()));
}
--EXPECT--
anim.gif: 40x30 frames=1 delays=[]
anim.webp: 40x30 frames=1 delays=[]
