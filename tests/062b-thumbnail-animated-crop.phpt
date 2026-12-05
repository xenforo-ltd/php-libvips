--TEST--
Image::thumbnail() crops every frame of an animation
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Crop;
use Vips\Format;
use Vips\Image;

require __DIR__ . '/gif-frames.inc';

foreach (['anim.gif', 'anim.webp'] as $name) {
    $a = Image::fromFile(__DIR__ . "/images/$name");
    foreach ([Crop::Centre, Crop::Attention, Crop::Entropy] as $crop) {
        $t = $a->thumbnail(16, 16, crop: $crop);
        printf("%s %s %dx%d frames=%d delays=%s", $name, $crop->name, $t->width(), $t->height(),
            $t->frames(), json_encode($t->frameDelays()));
        // Each frame keeps its own colour, in order. The first frame as libvips loads it from a
        // GIF; then every frame on its own (vips_test_frames()).
        $gif = $t->writeToString(Format::Gif);
        $first = Image::fromString($gif, ['allFrames' => false]);
        echo ' first=', vips_test_colour_name($first->pixelAt(8, 8)), ' frames=';
        echo implode(',', array_map(
            fn (string $f) => vips_test_colour_name(Image::fromString($f)->pixelAt(8, 8)),
            vips_test_frames($t)
        )), "\n";
    }
    // Derived input, and a crop that only trims one side.
    $t = $a->crop(0, 0, 40, 20)->thumbnail(10, 10, crop: Crop::Centre);
    printf("%s derived %dx%d frames=%d\n", $name, $t->width(), $t->height(), $t->frames());
    $t = $a->thumbnail(40, 20, crop: Crop::Centre);
    printf("%s trim %dx%d frames=%d\n", $name, $t->width(), $t->height(), $t->frames());
}
--EXPECT--
anim.gif Centre 16x16 frames=3 delays=[100,200,300] first=red frames=red,green,blue
anim.gif Attention 16x16 frames=3 delays=[100,200,300] first=red frames=red,green,blue
anim.gif Entropy 16x16 frames=3 delays=[100,200,300] first=red frames=red,green,blue
anim.gif derived 10x10 frames=3
anim.gif trim 40x20 frames=3
anim.webp Centre 16x16 frames=3 delays=[100,200,300] first=red frames=red,green,blue
anim.webp Attention 16x16 frames=3 delays=[100,200,300] first=red frames=red,green,blue
anim.webp Entropy 16x16 frames=3 delays=[100,200,300] first=red frames=red,green,blue
anim.webp derived 10x10 frames=3
anim.webp trim 40x20 frames=3
