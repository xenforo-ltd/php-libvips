--TEST--
Image::resize() shrinks freshly loaded images with bounded memory and preserves geometry and orientation
--EXTENSIONS--
libvips
--INI--
libvips.concurrency=1
--SKIPIF--
<?php
try {
    $large = Vips\Image::blank(8064, 6048, '#336699');
    if ((int) ini_get('libvips.max_input_bytes') > 0) {
        Vips\Image::fromString($large->writeToString(Vips\Format::Jpeg));
    }
} catch (Vips\LimitExceededException $e) {
    die('skip configured limits refuse the large JPEG');
}
--FILE--
<?php
use Vips\DecodeException;
use Vips\Direction;
use Vips\Format;
use Vips\Image;
use Vips\Vips;

foreach (['quad.jpg', 'quad.png', 'quad.webp', 'orient-6.jpg', 'cmyk.jpg', 'p3.jpg', 'rgb16.png', 'anim.gif', 'anim.webp'] as $name) {
    $bytes = file_get_contents(__DIR__ . "/images/$name");
    $input = Image::fromString($bytes);
    $flipped = Image::fromString($bytes)->flip(Direction::Horizontal)->flip(Direction::Horizontal);
    foreach ([[1, 1], [10, 7], [32, 24], [63, 47], [20, 40], [20, $input->height()]] as [$w, $h]) {
        $actual = $input->resize($w, $h);
        $expected = $flipped->resize($w, $h);
        if ([$actual->width(), $actual->height(), $actual->frames(), $actual->orientation()]
            !== [$w, $h, $expected->frames(), $expected->orientation()]
            || [$expected->width(), $expected->height()] !== [$w, $h]) {
            echo "$name {$w}x{$h}: geometry or orientation differs\n";
        }
        foreach ([[0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1]] as [$x, $y]) {
            $pixel = $actual->pixelAt($x, $y);
            $reference = $expected->pixelAt($x, $y);
            foreach ($reference as $channel => $value) {
                if (abs($pixel[$channel] - $value) > 8) {
                    echo "$name {$w}x{$h}: $channel at ($x, $y) is $pixel[$channel], expected $value ±8\n";
                }
            }
        }
    }
}

$jpeg = Image::blank(4000, 3000, '#336699')->writeToString(Format::Jpeg);
$small = Image::fromString($jpeg)->resize(400, 300);
$small->writeToString(Format::Jpeg);
$highwater = Vips::memoryStats()['memoryHighwater'];
echo $highwater < 16 * 1024 * 1024 ? "high-water below 16 MiB\n" : "high-water: $highwater bytes\n";

// At exactly 2× on both axes, the JPEG decoder can avoid a full 36 MB decode.
$half = Image::fromString($jpeg)->resize(2000, 1500);
$half->writeToString(Format::Jpeg);
$highwater = Vips::memoryStats()['memoryHighwater'];
echo $highwater < 32 * 1024 * 1024 ? "2x high-water below 32 MiB\n" : "2x high-water: $highwater bytes\n";
unset($half, $small);

$jpeg = Image::blank(8064, 6048, '#336699')->writeToString(Format::Jpeg);
$before = Vips::memoryStats()['memory'];
$near = Image::fromString($jpeg)->resize(8063, 6047);
$retained = Vips::memoryStats()['memory'] - $before;
echo $retained < 1024 * 1024 ? "near-size resize retains less than 1 MiB\n" : "near-size resize retains $retained bytes\n";
unset($near);

$truncated = file_get_contents(__DIR__ . '/images/truncated.jpg');
foreach ([[128, 128], [128, 512], [128, 257]] as [$w, $h]) {
    $input = Image::fromString($truncated, ['failOn' => 'truncated']);
    $stage = 'resize';
    try {
        $resized = $input->resize($w, $h);
        $stage = 'write';
        $resized->writeToString(Format::Png);
        echo "{$w}x{$h}: decoded\n";
    } catch (DecodeException $e) {
        echo "{$w}x{$h}: DecodeException at $stage\n";
    }
}
--EXPECT--
high-water below 16 MiB
2x high-water below 32 MiB
near-size resize retains less than 1 MiB
128x128: DecodeException at resize
128x512: DecodeException at write
128x257: DecodeException at write
