--TEST--
Image::writeToFile() obeys open_basedir and creates nothing outside it
--SKIPIF--
<?php
if (!extension_loaded('libvips')) die('skip libvips not loaded');
if (!function_exists('symlink')) die('skip no symlink()');
--FILE--
<?php
// open_basedir is set at startup in a child process: the parent, unrestricted, then checks what
// was (not) created.
$base = sys_get_temp_dir() . '/vips-044-' . bin2hex(random_bytes(8));
mkdir("$base/allowed", 0777, true);
// Without symlinks (macOS: /var is /private/var), so messages and open_basedir show one spelling.
$base = realpath($base);
mkdir("$base/denied");
mkdir("$base/single");
// PHP matches a file named in open_basedir only once it exists.
file_put_contents("$base/single/only.png", 'original');
symlink("$base/denied", "$base/allowed/link-to-denied");
symlink("$base/denied/target.png", "$base/allowed/file-link");
register_shutdown_function(function () use ($base) {
    foreach (['allowed/link-to-denied', 'allowed/file-link'] as $l) {
        @unlink("$base/$l");
    }
    foreach (['allowed', 'denied', 'single'] as $d) {
        foreach (scandir("$base/$d") as $f) {
            if ($f !== '.' && $f !== '..') {
                @unlink("$base/$d/$f");
            }
        }
        @rmdir("$base/$d");
    }
    @rmdir($base);
});

$child = <<<'PHP'
<?php
[$base, $quad] = [$argv[1], $argv[2]];
$img = Vips\Image::fromString(file_get_contents($quad));
$targets = [
    'denied' => "$base/denied/target.png",
    'dotdot' => "$base/allowed/../denied/target.png",
    'dir symlink' => "$base/allowed/link-to-denied/target.png",
    'file symlink' => "$base/allowed/file-link",
    'file url' => "file://$base/denied/target.png",
    'zlib' => "compress.zlib://$base/denied/target.png",
    // open_basedir allows this one file, but not its directory, where the temporary file would go.
    'single file' => "$base/single/only.png",
    'allowed' => "$base/allowed/ok.png",
];
foreach ($targets as $name => $target) {
    try {
        $img->writeToFile($target, Vips\Format::Png);
        echo "$name: written\n";
    } catch (Vips\Exception $e) {
        echo "$name: ", get_class($e), ': ', str_replace($base, 'BASE', $e->getMessage()), "\n";
    }
}
PHP;
$script = "$base/allowed/child.php";
file_put_contents($script, $child);
$quad = "$base/allowed/quad.png";
copy(__DIR__ . '/images/quad.png', $quad);

$cmd = escapeshellarg(PHP_BINARY) . ' -n'
    . ' -d extension_dir=' . escapeshellarg(ini_get('extension_dir')) . ' -d extension=libvips'
    . ' -d display_errors=stdout -d log_errors=0 -d html_errors=0 -d error_reporting=-1'
    . ' -d open_basedir=' . escapeshellarg("$base/allowed" . PATH_SEPARATOR . "$base/single/only.png")
    . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($base) . ' ' . escapeshellarg($quad) . ' 2>&1';
// The refusals come with PHP's own open_basedir warning, as for fopen(), and the exception.
echo str_replace($base, 'BASE', shell_exec($cmd));

echo 'denied: [', implode(' ', array_diff(scandir("$base/denied"), ['.', '..'])), "]\n";
echo 'single: [', implode(' ', array_diff(scandir("$base/single"), ['.', '..'])), '] ',
    file_get_contents("$base/single/only.png"), "\n";
echo 'allowed: [', implode(' ', array_diff(scandir("$base/allowed"), ['.', '..'])), "]\n";
var_dump(is_link("$base/allowed/file-link"));
--EXPECTF--
Warning: Vips\Image::writeToFile(): open_basedir restriction in effect. File(%s) is not within the allowed path(s): (BASE/allowed:BASE/single/only.png) in BASE/allowed/child.php on line %d
denied: Vips\Exception: Unable to write 'BASE/denied/target.png': open_basedir restriction in effect

Warning: Vips\Image::writeToFile(): open_basedir restriction in effect. File(%s) is not within the allowed path(s): (BASE/allowed:BASE/single/only.png) in BASE/allowed/child.php on line %d
dotdot: Vips\Exception: Unable to write 'BASE/allowed/../denied/target.png': open_basedir restriction in effect

Warning: Vips\Image::writeToFile(): open_basedir restriction in effect. File(%s) is not within the allowed path(s): (BASE/allowed:BASE/single/only.png) in BASE/allowed/child.php on line %d
dir symlink: Vips\Exception: Unable to write 'BASE/allowed/link-to-denied/target.png': open_basedir restriction in effect

Warning: Vips\Image::writeToFile(): open_basedir restriction in effect. File(%s) is not within the allowed path(s): (BASE/allowed:BASE/single/only.png) in BASE/allowed/child.php on line %d
file symlink: Vips\Exception: Unable to write 'BASE/allowed/file-link': open_basedir restriction in effect

Warning: Vips\Image::writeToFile(): open_basedir restriction in effect. File(%s) is not within the allowed path(s): (BASE/allowed:BASE/single/only.png) in BASE/allowed/child.php on line %d
file url: Vips\Exception: Unable to write 'file://BASE/denied/target.png': open_basedir restriction in effect

Warning: Vips\Image::writeToFile(): open_basedir restriction in effect. File(BASE/denied/target.png) is not within the allowed path(s): (BASE/allowed:BASE/single/only.png) in BASE/allowed/child.php on line %d
zlib: Vips\Exception: Unable to open 'compress.zlib://...'
single file: Vips\Exception: Unable to write 'BASE/single/only.png': open_basedir does not allow a temporary file in its directory
allowed: written
denied: []
single: [only.png] original
allowed: [child.php file-link link-to-denied ok.png quad.png]
bool(true)
