--TEST--
Image::fromString() reads animated GIF and WebP info
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

foreach (['anim.gif' => Format::Gif, 'anim.webp' => Format::Webp] as $name => $format) {
    $img = Image::fromString(file_get_contents(__DIR__ . '/images/' . $name));
    var_dump($img->width(), $img->height(), $img->frames(), $img->frameDelays(), $img->loopCount());
    var_dump($img->format() === $format);
}
--EXPECT--
int(40)
int(30)
int(3)
array(3) {
  [0]=>
  int(100)
  [1]=>
  int(200)
  [2]=>
  int(300)
}
int(0)
bool(true)
int(40)
int(30)
int(3)
array(3) {
  [0]=>
  int(100)
  [1]=>
  int(200)
  [2]=>
  int(300)
}
int(0)
bool(true)
