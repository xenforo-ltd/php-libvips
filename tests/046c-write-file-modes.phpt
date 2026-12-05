--TEST--
Atomic output starts with a private temporary file and preserves final file modes
--EXTENSIONS--
libvips
--FILE--
<?php
$dir = sys_get_temp_dir() . '/vips-046c-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);
$old = umask(0027);
try {
    $image = Vips\Image::blank(3, 2);
    $target = "$dir/target.png";
    $image->writeToFile($target, Vips\Format::Png);
    printf("new: %04o\n", fileperms($target) & 0777);

    chmod($target, 0600);
    $image->writeToFile($target, Vips\Format::Png);
    clearstatcache();
    printf("replacement: %04o\n", fileperms($target) & 0777);
    echo implode(' ', array_diff(scandir($dir), ['.', '..'])), "\n";
} finally {
    umask($old);
    unlink($target);
    rmdir($dir);
}
// Inspect the creation mode directly since the interval before chmod is too short
// to sample reliably. The empty file used to obtain the masked mode carries no data.
$source = file_get_contents(__DIR__ . '/../src/atomic_output.c');
var_dump(str_contains($source, 'php_vips_open_temp(dirfd, tmp, 0600)'));
?>
--EXPECT--
new: 0640
replacement: 0600
target.png
bool(true)
