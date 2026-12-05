--TEST--
Image::fromFile() reads stream wrappers that have no file descriptor into memory
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

$uri = 'data://image/png;base64,' . base64_encode(file_get_contents(__DIR__ . '/images/quad.png'));
$img = Image::fromFile($uri);
var_dump($img->width(), $img->height(), $img->format() === Format::Png);

// The Image keeps the bytes alive after every other reference is gone.
unset($uri);
gc_collect_cycles();
var_dump($img->width());

try {
    Image::fromFile('data:,not an image');
} catch (Vips\UnsupportedFormatException $e) {
    echo get_class($e), "\n";
}

// php://filter filters are applied: a no-op chain loads, rot13 makes the data undecodable.
$png = __DIR__ . '/images/quad.png';
var_dump(Image::fromFile("php://filter/read=convert.base64-encode|convert.base64-decode/resource=$png")->width());
try {
    Image::fromFile("php://filter/read=string.rot13/resource=$png");
    echo "loaded\n";
} catch (Vips\UnsupportedFormatException $e) {
    echo get_class($e), "\n";
}
--EXPECT--
int(64)
int(48)
bool(true)
int(64)
Vips\UnsupportedFormatException
int(64)
Vips\UnsupportedFormatException
