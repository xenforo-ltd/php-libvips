--TEST--
Image::writeToFile() refuses targets PHP could not write: a read-only file, a read-only directory
--EXTENSIONS--
libvips
posix
--SKIPIF--
<?php
if (function_exists('posix_geteuid') && posix_geteuid() === 0) die('skip root ignores file permissions');
--FILE--
<?php
use Vips\Format;
use Vips\Image;

$dir = sys_get_temp_dir() . '/vips-046b-' . bin2hex(random_bytes(8));
mkdir($dir);
register_shutdown_function(function () use ($dir) {
    @chmod($dir, 0755);
    foreach (scandir($dir) as $f) {
        if ($f !== '.' && $f !== '..') {
            @chmod("$dir/$f", 0644);
            @unlink("$dir/$f");
        }
    }
    @rmdir($dir);
});
$list = fn () => implode(' ', array_diff(scandir($dir), ['.', '..']));
$img = Image::fromFile(__DIR__ . '/images/quad.png');

// A read-only file in a writable directory: file_put_contents() fails, so does writeToFile(),
// although rename() alone would be allowed to replace it.
$ro = "$dir/readonly.png";
file_put_contents($ro, 'original');
chmod($ro, 0444);
var_dump(@file_put_contents($ro, 'x'));
try {
    $img->writeToFile($ro, Format::Png);
} catch (Vips\Exception $e) {
    echo get_class($e), ': ', str_replace($dir, 'DIR', $e->getMessage()), "\n";
}
clearstatcache();
var_dump(file_get_contents($ro), decoct(fileperms($ro) & 0777));
echo $list(), "\n";

// A writable file in a read-only directory: there is nowhere to put the temporary file.
$p = "$dir/target.png";
file_put_contents($p, 'original');
chmod($dir, 0555);
try {
    $img->writeToFile($p, Format::Png);
} catch (Vips\Exception $e) {
    echo get_class($e), ': ', str_replace($dir, 'DIR', $e->getMessage()), "\n";
}
chmod($dir, 0755);
var_dump(file_get_contents($p));
echo $list(), "\n";
--EXPECT--
bool(false)
Vips\Exception: Unable to write 'DIR/readonly.png': Permission denied
string(8) "original"
string(3) "444"
readonly.png
Vips\Exception: Unable to write 'DIR/target.png': Permission denied
string(8) "original"
readonly.png target.png
