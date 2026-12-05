--TEST--
A failed Image::writeToFile() leaves an existing target untouched and no temporary file behind
--EXTENSIONS--
libvips
posix
--INI--
libvips.savers=png
--FILE--
<?php
use Vips\Format;
use Vips\Image;

$dir = sys_get_temp_dir() . '/vips-046-' . bin2hex(random_bytes(8));
mkdir($dir);
register_shutdown_function(function () use ($dir) {
    foreach (scandir($dir) as $f) {
        if ($f !== '.' && $f !== '..') {
            @unlink("$dir/$f");
        }
    }
    @rmdir($dir);
});
$p = "$dir/target.jpg";
file_put_contents($p, 'original');
$list = fn () => implode(' ', array_diff(scandir($dir), ['.', '..']));

$img = Image::fromFile(__DIR__ . '/images/quad.png');
try {
    $img->writeToFile($p, Format::Jpeg);
    echo "written\n";
} catch (Vips\UnsupportedFormatException $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
var_dump(file_get_contents($p));

// The image loaded from a JPEG defaults to JPEG, which may not be saved either.
try {
    Image::fromFile(__DIR__ . '/images/quad.jpg')->writeToFile($p);
} catch (Vips\UnsupportedFormatException $e) {
    echo get_class($e), "\n";
}
var_dump(file_get_contents($p));

// Failing while the pixels are computed, after the temporary file exists.
try {
    Image::fromFile(__DIR__ . '/images/truncated.jpg', ['failOn' => 'truncated'])->writeToFile($p, Format::Png);
} catch (Vips\DecodeException $e) {
    echo get_class($e), "\n";
}
var_dump(file_get_contents($p));
echo $list(), "\n";

// A target that is a directory fails without writing anything into it... and the original
// survives a failure on the same image too.
mkdir("$dir/sub");
try {
    $img->writeToFile("$dir/sub", Format::Png);
} catch (Vips\Exception $e) {
    echo get_class($e), "\n";
}
echo implode(' ', array_diff(scandir("$dir/sub"), ['.', '..'])), "|\n";
rmdir("$dir/sub");
$img->writeToFile($p, Format::Png);
var_dump(Image::fromFile($p)->format() === Format::Png);
echo $list(), "\n";

// A FIFO (or any other non-regular file) is refused: rename() would replace it.
posix_mkfifo("$dir/fifo", 0644);
try {
    $img->writeToFile("$dir/fifo", Format::Png);
} catch (Vips\Exception $e) {
    echo get_class($e), ': ', str_replace($dir, 'DIR', $e->getMessage()), "\n";
}
clearstatcache();
var_dump(filetype("$dir/fifo"));
unlink("$dir/fifo");
echo $list(), "\n";
--EXPECT--
Vips\UnsupportedFormatException: Saving jpeg is not allowed or not available
string(8) "original"
Vips\UnsupportedFormatException
string(8) "original"
Vips\DecodeException
string(8) "original"
target.jpg
Vips\Exception
|
bool(true)
target.jpg
Vips\Exception: Unable to write 'DIR/fifo': not a regular file
string(4) "fifo"
target.jpg
