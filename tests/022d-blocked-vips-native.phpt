--TEST--
libvips native format (.v) never loads, and a .v path does not choose it as the output format
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;

// libvips writes its disc temp files in this format, so its file saver is unblocked for that; the
// format itself stays outside the allowlist in both directions.
$path = __DIR__ . '/images/blocked.v';
foreach (['fromString' => fn () => Image::fromString(file_get_contents($path)),
          'fromFile' => fn () => Image::fromFile($path)] as $how => $load) {
    try {
        $load();
        echo "$how: loaded\n";
    } catch (Vips\UnsupportedFormatException $e) {
        echo "$how: ", get_class($e), ': ', $e->getMessage(), "\n";
    }
}
var_dump(Format::tryFrom('vips'), Format::tryFrom('v'));
var_dump(in_array('vips', array_map(fn ($f) => $f->value, Vips\Vips::loadableFormats()), true));
var_dump(in_array('vips', array_map(fn ($f) => $f->value, Vips\Vips::savableFormats()), true));

// Without a format, writeToFile() uses the loaded image's format: the path's extension is ignored.
$out = sys_get_temp_dir() . '/php-libvips-022d-' . getmypid() . '.v';
Image::fromFile(__DIR__ . '/images/quad.png')->writeToFile($out);
echo substr(file_get_contents($out), 1, 3), ' ', Image::fromFile($out)->format()->value, "\n";
unlink($out);
--EXPECT--
fromString: Vips\UnsupportedFormatException: No allowed loader recognises this data
fromFile: Vips\UnsupportedFormatException: No allowed loader recognises this data
NULL
NULL
bool(false)
bool(false)
PNG png
