--TEST--
Image::writeToFile() can replace the file the image was loaded from (in-place optimisation)
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

$dir = sys_get_temp_dir() . '/vips-043-' . bin2hex(random_bytes(8));
mkdir($dir);
register_shutdown_function(function () use ($dir) {
    foreach (scandir($dir) as $f) {
        if ($f !== '.' && $f !== '..') {
            @unlink("$dir/$f");
        }
    }
    @rmdir($dir);
});

$p = "$dir/upload.gif";
copy(__DIR__ . '/images/anim.gif', $p);
Image::fromFile($p)->writeToFile($p, Format::Webp);

$back = Image::fromString(file_get_contents($p));
var_dump($back->format() === Format::Webp, $back->frames(), $back->width(), $back->height());
echo implode(' ', array_diff(scandir($dir), ['.', '..'])), "\n";

// Again, with the default format (the loaded one) and a still image.
$q = "$dir/still.png";
copy(__DIR__ . '/images/quad.png', $q);
$img = Image::fromFile($q);
$img->writeToFile($q);
$img->writeToFile($q);
var_dump(Image::fromFile($q)->format() === Format::Png, Image::fromFile($q)->width());
echo implode(' ', array_diff(scandir($dir), ['.', '..'])), "\n";

// A symlink to an existing file is followed, as file_put_contents() would: the file it points to
// is replaced (atomically) and the link stays.
$other = "$dir/other.png";
copy(__DIR__ . '/images/quad.png', $other);
symlink($other, "$dir/link.png");
$img->writeToFile("$dir/link.png", Format::Gif);
clearstatcache();
var_dump(is_link("$dir/link.png"), readlink("$dir/link.png") === $other,
    Image::fromFile($other)->format() === Format::Gif);
echo implode(' ', array_diff(scandir($dir), ['.', '..'])), "\n";

// A dangling symlink is followed too: the file it names is created and the link stays.
symlink("$dir/created.png", "$dir/dangling.png");
$img->writeToFile("$dir/dangling.png", Format::Png);
clearstatcache();
var_dump(is_link("$dir/dangling.png"), is_file("$dir/created.png"),
    Image::fromFile("$dir/created.png")->format() === Format::Png);
echo implode(' ', array_diff(scandir($dir), ['.', '..'])), "\n";
--EXPECT--
bool(true)
int(3)
int(40)
int(30)
upload.gif
bool(true)
int(64)
still.png upload.gif
bool(true)
bool(true)
bool(true)
link.png other.png still.png upload.gif
bool(true)
bool(true)
bool(true)
created.png dangling.png link.png other.png still.png upload.gif
