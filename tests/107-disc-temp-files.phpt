--TEST--
Images over libvips' disc threshold go through a temp file in TMPDIR, which is removed afterwards
--EXTENSIONS--
libvips
zlib
--SKIPIF--
<?php
if (!function_exists('proc_open')) {
    die('skip proc_open() is not available');
}
--FILE--
<?php
// The extension opens every image for random access. A loader that cannot decode in place then
// decodes into a temporary image: in memory below VIPS_DISC_THRESHOLD (100 MB by default), above it
// a file in libvips' own format (vips-N-M.v) in TMPDIR. libvips finds the writer for that file
// among the savers, which the extension blocks, so with every saver but the allowed six blocked a
// 48-megapixel resize or a long animation failed to save. The children below set the threshold to
// 1 MB, so these small inputs take the same path, and compare their output with a run that stays
// in memory.
require __DIR__ . '/noise-png.inc';
require __DIR__ . '/gif-make.inc';

$work = sys_get_temp_dir() . '/php-libvips-107-' . getmypid();
$tmp_disc = "$work/tmp-disc";
$tmp_memory = "$work/tmp-memory";
foreach ([$work, $tmp_disc, $tmp_memory] as $d) {
    mkdir($d);
}

// 2000 x 2000 RGB (12 MB decoded) as PNG and as a JPEG cut off part-way; 40 frames of 100 x 100
// (1.6 MB decoded) as a GIF. (Larger GIF frames, from about 200 x 200, make libimagequant read its
// own uninitialised buffers under valgrind.)
$png = vips_test_noise_png(2000, 2000);
file_put_contents("$work/big.png", $png);
$jpeg = Vips\Image::fromString($png)->writeToString(Vips\Format::Jpeg);
file_put_contents("$work/truncated.jpg", substr($jpeg, 0, intdiv(strlen($jpeg), 2)));
$frames = [];
for ($k = 0; $k < 40; $k++) {
    $f = '';
    for ($y = 0; $y < 100; $y++) {
        for ($x = 0; $x < 100; $x++) {
            $f .= chr((intdiv($x + $k * 8, 25) + intdiv($y, 25)) % 4);
        }
    }
    $frames[] = $f;
}
file_put_contents("$work/anim.gif", vips_test_gif_make(100, 100,
    [[255, 0, 0], [0, 255, 0], [0, 0, 255], [255, 255, 255]], $frames, array_fill(0, 40, 5)));

$child = <<<'PHP'
use Vips\Format;
use Vips\Image;

[, $work, $images] = $argv;
// Temp files with a name: on Linux libvips opens them with O_TMPFILE where the filesystem allows,
// and they never have one.
$temp_files = fn () => count(glob(getenv('TMPDIR') . '/vips-*'));
$run = function (string $name, callable $f) use ($temp_files) {
    try {
        $result = $f();
    } catch (Throwable $e) {
        $result = get_class($e) . ' ' . strtok($e->getMessage(), "\n");
    }
    echo "$name: $result temp=", $temp_files(), "\n";
};
// A digest of encoded output, and how it decodes.
$describe = function (string $out): string {
    $img = Image::fromString($out);
    return md5($out) . ' ' . $img->width() . 'x' . $img->height() . ' frames=' . $img->frames();
};

$big = Image::fromFile("$work/big.png");
$run('resize', fn () => $describe($big->resize(1000, 1000)->writeToString(Format::Jpeg)));
$run('rotate', fn () => $describe($big->rotate(90)->writeToString(Format::Jpeg)));
$run('thumbnail', fn () => $describe($big->thumbnail(300)->writeToString(Format::Png)));
unset($big);

$anim = Image::fromFile("$work/anim.gif");
$run('anim gif', fn () => $describe($anim->writeToString(Format::Gif)));
$run('anim webp', fn () => $describe($anim->writeToString(Format::Webp)));
$run('anim crop', fn () => $describe($anim->crop(10, 20, 60, 50)->writeToString(Format::Gif)));
$run('anim rotate', fn () => $describe($anim->rotate(90)->writeToString(Format::Gif)));
$run('anim thumbnail', fn () => $describe($anim->thumbnail(50)->writeToString(Format::Gif)));
unset($anim);

// A failure part-way through the decode into the temp file: the partial file stays (unlinked on
// Linux, named on macOS) as long as the Image that owns it, and goes with it.
$truncated = Image::fromFile("$work/truncated.jpg", ['failOn' => 'truncated']);
$run('truncated', fn () => $truncated->resize(1000, 1000)->writeToString(Format::Jpeg));
unset($truncated);
$run('truncated unset', fn () => 'freed');

// The same for the time limit, from a fresh Image (an Image decodes into its temp file once).
$big = Image::fromFile("$work/big.png");
ini_set('libvips.max_eval_time', '0.000001');
$run('timeout', fn () => $big->resize(1000, 1000)->writeToString(Format::Png));
ini_set('libvips.max_eval_time', '30');
unset($big);
$run('timeout unset', fn () => 'freed');

// The native format the temp files use is still refused as input.
$run('vips input', fn () => Image::fromFile("$images/blocked.v")->width());
PHP;

$runs = [];
foreach (['disc' => ['1m', $tmp_disc], 'memory' => ['10g', $tmp_memory]] as $mode => [$threshold, $dir]) {
    $env = getenv();
    $env['VIPS_DISC_THRESHOLD'] = $threshold;
    $env['TMPDIR'] = $dir;
    $cmd = [PHP_BINARY, '-n', '-d', 'extension_dir=' . ini_get('extension_dir'), '-d', 'extension=libvips',
        '-r', $child, '--', $work, __DIR__ . '/images'];
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, null, $env);
    $out = stream_get_contents($pipes[1]);
    $status = proc_close($p);
    $runs[$mode] = $out;
    echo "$mode: exit $status, files left in TMPDIR: ", count(array_diff(scandir($dir), ['.', '..'])), "\n";
}
// Same output either way: print the disc run, with digests replaced by whether they match.
$memory = explode("\n", $runs['memory']);
foreach (explode("\n", trim($runs['disc'])) as $i => $line) {
    $same = ($memory[$i] ?? null) === $line;
    echo preg_replace('/\b[0-9a-f]{32}\b/', $same ? 'same' : 'DIFFERENT', $line), "\n";
}

foreach (['big.png', 'truncated.jpg', 'anim.gif'] as $f) {
    unlink("$work/$f");
}
rmdir($tmp_disc);
rmdir($tmp_memory);
rmdir($work);
--EXPECTF--
disc: exit 0, files left in TMPDIR: 0
memory: exit 0, files left in TMPDIR: 0
resize: same 1000x1000 frames=1 temp=0
rotate: same 2000x2000 frames=1 temp=0
thumbnail: same 300x300 frames=1 temp=0
anim gif: same 100x100 frames=40 temp=0
anim webp: same 100x100 frames=40 temp=0
anim crop: same 60x50 frames=40 temp=0
anim rotate: same 100x100 frames=40 temp=0
anim thumbnail: same 50x50 frames=40 temp=0
truncated: Vips\DecodeException Unable to decode image: %s temp=%r[01]%r
truncated unset: freed temp=0
timeout: Vips\TimeoutException Image processing exceeded libvips.max_eval_time temp=%r[01]%r
timeout unset: freed temp=0
vips input: Vips\UnsupportedFormatException No allowed loader recognises this data temp=0
