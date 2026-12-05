--TEST--
Image::fromFile() loads inside open_basedir and cannot escape it
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;

$dir = sys_get_temp_dir() . '/php-libvips-031b';
@mkdir($dir);
$dir = realpath($dir);
copy(__DIR__ . '/images/quad.png', "$dir/quad.png");
@unlink("$dir/escape.png");
symlink(__DIR__ . '/images/quad.png', "$dir/escape.png");

ini_set('open_basedir', $dir);

var_dump(Image::fromFile("$dir/quad.png")->width());

$outside = [
    'traversal' => "$dir/../" . basename(__DIR__) . '/images/quad.png',
    'file:// outside' => 'file://' . __DIR__ . '/images/quad.png',
    'symlink to outside' => "$dir/escape.png",
    'php://filter outside' => 'php://filter/read=string.toupper/resource=' . __DIR__ . '/images/quad.png',
];
foreach ($outside as $label => $path) {
    try {
        Image::fromFile($path);
        echo "$label: loaded\n";
    } catch (Vips\Exception $e) {
        echo "$label: ", get_class($e), "\n";
    }
}
--CLEAN--
<?php
$dir = sys_get_temp_dir() . '/php-libvips-031b';
@unlink("$dir/escape.png");
@unlink("$dir/quad.png");
@rmdir($dir);
--EXPECTF--
int(64)
%Atraversal: Vips\Exception
%Afile:// outside: Vips\Exception
%Asymlink to outside: Vips\Exception
%Aphp://filter outside: Vips\Exception
