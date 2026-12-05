--TEST--
An Image from fromFile() survives its file being deleted or replaced
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

function describe(Image $img): string
{
    return sprintf('%dx%d bands=%d alpha=%s %s', $img->width(), $img->height(), $img->bands(),
        var_export($img->hasAlpha(), true), $img->format() === Format::Png ? 'png' : 'other');
}

// The original fixture, decoded and re-encoded: what every Image below must still write.
function reference(string $name, Format $f): string
{
    return Image::fromFile(__DIR__ . "/images/$name")->writeToString($f);
}

$dir = sys_get_temp_dir() . '/php-libvips-034-' . getmypid();
@mkdir($dir);
$path = "$dir/input.png";

// fromFile() reads the whole file into memory before it returns, so nothing done to the file
// afterwards can reach the Image.

// Deleted after loading.
copy(__DIR__ . '/images/quad.png', $path);
$deleted = Image::fromFile($path);
unlink($path);
clearstatcache();
var_dump(file_exists($path));
echo 'deleted: ', describe($deleted), "\n";
echo 'deleted pixels: ', $deleted->writeToString(Format::Png) === reference('quad.png', Format::Png)
    ? 'original' : 'DIFFERENT', "\n";

// Replaced after loading (a new file renamed over the path, as atomic writers do).
copy(__DIR__ . '/images/quad.png', $path);
$replaced = Image::fromFile($path);
copy(__DIR__ . '/images/alpha.png', "$path.tmp");
rename("$path.tmp", $path);
echo 'replaced: ', describe($replaced), "\n";
echo 'new file: ', describe(Image::fromFile($path)), "\n";
echo 'replaced pixels: ', $replaced->writeToString(Format::Png) === reference('quad.png', Format::Png)
    ? 'original' : 'DIFFERENT', "\n";

// Overwritten in place (same inode, truncated, then rewritten). Also truncated to nothing, which
// would kill the process with SIGBUS if libvips had mapped the file.
foreach (['anim.gif', 'quad.webp', 'quad.png'] as $name) {
    copy(__DIR__ . "/images/$name", $path);
    $overwritten = Image::fromFile($path);
    $before = describe($overwritten) . ' frames=' . $overwritten->frames();
    file_put_contents($path, file_get_contents(__DIR__ . '/images/alpha.png'));
    $fp = fopen($path, 'r+');
    ftruncate($fp, 0);
    fclose($fp);
    $after = describe($overwritten) . ' frames=' . $overwritten->frames();
    echo "overwritten $name: ", $after === $before ? 'unchanged' : "CHANGED: $before -> $after", "\n";
    // Every frame of the original is still there: re-encode in the source format and as PNG.
    $native = $overwritten->format();
    $pixels = $overwritten->writeToString($native) === reference($name, $native)
        && $overwritten->writeToString(Format::Png) === reference($name, Format::Png);
    echo "overwritten $name pixels: ", $pixels ? 'original' : 'DIFFERENT', "\n";
}
echo 'overwritten quad.png: ', describe($overwritten), "\n";

unlink($path);
rmdir($dir);
--EXPECT--
bool(false)
deleted: 64x48 bands=3 alpha=false png
deleted pixels: original
replaced: 64x48 bands=3 alpha=false png
new file: 32x32 bands=4 alpha=true png
replaced pixels: original
overwritten anim.gif: unchanged
overwritten anim.gif pixels: original
overwritten quad.webp: unchanged
overwritten quad.webp pixels: original
overwritten quad.png: unchanged
overwritten quad.png pixels: original
overwritten quad.png: 64x48 bands=3 alpha=false png
