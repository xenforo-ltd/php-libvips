--TEST--
Image::writeToFile() writes the requested format, or the loaded format when none is given
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

$dir = sys_get_temp_dir() . '/vips-042-' . bin2hex(random_bytes(8));
mkdir($dir);
register_shutdown_function(function () use ($dir) {
    foreach (scandir($dir) as $f) {
        if ($f !== '.' && $f !== '..') {
            @unlink("$dir/$f");
        }
    }
    @rmdir($dir);
});

$img = Image::fromFile(__DIR__ . '/images/quad.png');

$p = "$dir/out.webp";
var_dump($img->writeToFile($p, Format::Webp));
$back = Image::fromFile($p);
var_dump($back->format() === Format::Webp, $back->width(), $back->height());

// No format: the format the image was loaded from. The extension plays no part.
$img->writeToFile("$dir/default.jpg");
var_dump(Image::fromFile("$dir/default.jpg")->format() === Format::Png);
$jpeg = Image::fromFile(__DIR__ . '/images/quad.jpg');
$jpeg->writeToFile("$dir/from-jpeg", null, ['quality' => 50]);
var_dump(Image::fromFile("$dir/from-jpeg")->format() === Format::Jpeg);

// A new file gets the same permissions file_put_contents() would give it.
file_put_contents("$dir/reference", 'x');
printf("mode matches file_put_contents: %s\n",
    (fileperms($p) & 0777) === (fileperms("$dir/reference") & 0777) ? 'yes' : 'no');
unlink("$dir/reference");

// Replacing a file keeps its permissions.
chmod($p, 0640);
clearstatcache();
$img->writeToFile($p, Format::Png);
clearstatcache();
printf("replaced mode %o, format %s\n", fileperms($p) & 0777, Image::fromFile($p)->format()->value);

// A relative path is relative to the working directory.
chdir($dir);
$img->writeToFile('relative.gif', Format::Gif);
var_dump(Image::fromFile("$dir/relative.gif")->format() === Format::Gif);

// file:// is the plain-files wrapper.
$img->writeToFile("file://$dir/url.png", Format::Png);
var_dump(Image::fromFile("$dir/url.png")->width());

// Options are validated for the format being written, and name argument #3.
try {
    $img->writeToFile("$dir/bad.png", Format::Png, ['quality' => 50]);
} catch (ValueError $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
try {
    $img->writeToFile("$dir/bad.png", null, ['quality' => 50]);
} catch (ValueError $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}

// No format and no loaded format (blank() has none): a ValueError, before anything is written.
try {
    Image::blank(4, 4)->writeToFile("$dir/blank.png");
} catch (ValueError $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
Image::blank(4, 4)->writeToFile("$dir/blank.png", Format::Png);
var_dump(Image::fromFile("$dir/blank.png")->pixelAt(0, 0));
unlink("$dir/blank.png");

// Directories and missing directories.
foreach (["$dir", "$dir/missing/out.png", ''] as $target) {
    try {
        $img->writeToFile($target, Format::Png);
        echo "written\n";
    } catch (Vips\Exception $e) {
        echo get_class($e), ': ', str_replace($dir, 'DIR', $e->getMessage()), "\n";
    }
}
try {
    $img->writeToFile("$dir/nul\0byte.png", Format::Png);
} catch (ValueError $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}

// Only the files written above: no temporary files are left behind.
$files = array_values(array_diff(scandir($dir), ['.', '..']));
echo implode(' ', $files), "\n";
--EXPECT--
NULL
bool(true)
int(64)
int(48)
bool(true)
bool(true)
mode matches file_put_contents: yes
replaced mode 640, format png
bool(true)
int(64)
ValueError: Vips\Image::writeToFile(): Argument #3 ($options) contains unknown option "quality" for format png
ValueError: Vips\Image::writeToFile(): Argument #3 ($options) contains unknown option "quality" for format png
ValueError: Vips\Image::writeToFile(): Argument #2 ($format) cannot be null for an image that was not loaded from a file or string
array(4) {
  ["red"]=>
  int(255)
  ["green"]=>
  int(255)
  ["blue"]=>
  int(255)
  ["alpha"]=>
  int(255)
}
Vips\Exception: Unable to write 'DIR': Is a directory
Vips\Exception: Unable to write 'DIR/missing/out.png': No such file or directory
Vips\Exception: Unable to write '': No such file or directory
ValueError: Vips\Image::writeToFile(): Argument #1 ($path) must not contain any null bytes
default.jpg from-jpeg out.webp relative.gif url.png
