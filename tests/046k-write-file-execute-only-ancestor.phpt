--TEST--
Image::writeToFile() writes below a directory PHP can traverse but not list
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

$base = sys_get_temp_dir() . '/vips-046k-' . bin2hex(random_bytes(8));
$dir = "$base/uploads";
mkdir($dir, 0755, true);
register_shutdown_function(function () use ($base, $dir) {
    @chmod($base, 0755);
    @unlink("$dir/out.png");
    @rmdir($dir);
    @rmdir($base);
});
chmod($base, 0111);

var_dump(@file_put_contents("$dir/probe", 'x'), @unlink("$dir/probe"));
Image::fromFile(__DIR__ . '/images/quad.png')->writeToFile("$dir/out.png", Format::Png);
var_dump(Image::fromFile("$dir/out.png")->width());
--EXPECT--
int(1)
bool(true)
int(64)
