--TEST--
Truncated and bit-flipped versions of every fixture fail with a Vips\Exception or ValueError, never a crash
--EXTENSIONS--
libvips
--SKIPIF--
<?php
// libvips before 8.15.4 can abort here ("vips_worker_allocate: assertion failed: (!pool->stop)"):
// a race in its threadpool's error handling, fixed in 8.15.4. Seen with Ubuntu 24.04's 8.15.1.
$v = Vips\Vips::version();
if (version_compare($v, '8.15.0', '>=') && version_compare($v, '8.15.4', '<')) {
    die("skip libvips $v can abort on a threadpool race when decoding fails (fixed in 8.15.4)");
}
--FILE--
<?php
use Vips\Crop;
use Vips\Direction;
use Vips\Format;
use Vips\Image;

// 50 mutations of each fixture, the same ones on every run: even ones truncate at a random offset,
// odd ones flip 1 to 8 random bytes. Each is loaded, thumbnailed and encoded, then put through one
// more pipeline in turn: strict failOn levels, a full-size write, an attention crop, and (for the
// formats that animate) every frame through per-frame operations. libvips' warnings about the damage
// must not reach the output either. (Debian's and Ubuntu's libjxl print their own decode failures
// to stderr, "./lib/jxl/decode.cc:2041: premature end of input", some followed by an empty line:
// libvips never sees those lines, so they are allowed before the results.)
mt_srand(1);
// Files only: images/heif/ holds the HEIF item check's fixtures (103e to 103g), whose mutations make
// some AV1 decoders print to stderr.
$files = array_values(array_filter(glob(__DIR__ . '/images/*'), 'is_file'));
sort($files);
$dot = Image::blank(2, 2, '#00ff0080');
$extra = [
    'failOn warning' => fn (string $d) => Image::fromString($d, ['failOn' => 'warning'])->thumbnail(16)
        ->writeToString(Format::Jpeg),
    'full size' => function (string $d) {
        $img = Image::fromString($d, ['failOn' => 'truncated']);
        // Full size, unless that is slow to encode (big.png and its mutations: the thumbnail covers
        // those).
        return $img->width() * $img->height() <= 1000000 ? $img->writeToString(Format::Png) : null;
    },
    'attention' => fn (string $d) => Image::fromString($d)->thumbnail(12, 10, Crop::Attention, autoOrient: true)
        ->writeToString(Format::Webp),
    'frames' => fn (string $d) => Image::fromString($d, ['allFrames' => true, 'maxFrames' => 100])
        ->crop(0, 0, 8, 8)->rotate(90)->flip(Direction::Vertical)->composite($dot, 1, 1)->sharpen()
        ->writeToString(Format::Gif),
];
$names = array_keys($extra);
$mutations = 0;
$outcomes = [];
foreach ($files as $path) {
    $orig = file_get_contents($path);
    $len = strlen($orig);
    $animates = in_array(pathinfo($path, PATHINFO_EXTENSION), ['gif', 'webp'], true);
    for ($i = 0; $i < 50; $i++) {
        if ($i % 2 === 0) {
            $data = substr($orig, 0, mt_rand(0, $len - 1));
        } else {
            $data = $orig;
            for ($n = mt_rand(1, 8); $n > 0; $n--) {
                $at = mt_rand(0, $len - 1);
                $data[$at] = chr(ord($data[$at]) ^ mt_rand(1, 255));
            }
        }
        $mutations++;
        // Animations go through the per-frame pipeline every other time.
        $name = $animates && $i % 4 < 2 ? 'frames' : $names[intdiv($i, 2) % 3];
        foreach (['thumbnail' => fn (string $d) => Image::fromString($d)->thumbnail(16)
            ->writeToString(Format::Png), $name => $extra[$name]] as $pipeline => $run) {
            try {
                $run($data);
                $outcomes["$pipeline: written"] = true;
            } catch (Vips\Exception | ValueError $e) {
                $outcomes[$pipeline . ': ' . get_class($e)] = true;
            } catch (Throwable $e) {
                echo basename($path), " mutation $i ($pipeline): ", get_class($e), ': ', $e->getMessage(), "\n";
            }
        }
    }
}
echo count($files) >= 30 && $mutations === 50 * count($files) ? "all fixtures mutated\n" : "only $mutations\n";
// Every pipeline meets both the failure paths and the success path.
foreach (['thumbnail', ...$names] as $pipeline) {
    echo $pipeline, ': ', isset($outcomes["$pipeline: written"]) ? 'written' : 'never written', ', ',
        isset($outcomes["$pipeline: Vips\\DecodeException"]) ? 'DecodeException' : 'never DecodeException', "\n";
}
echo "done\n";
--EXPECTF--
%r(\.\/lib\/jxl\/[^\n]*\n\n?)*%rall fixtures mutated
thumbnail: written, DecodeException
failOn warning: written, DecodeException
full size: written, DecodeException
attention: written, DecodeException
frames: written, DecodeException
done
