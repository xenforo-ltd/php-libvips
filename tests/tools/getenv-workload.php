<?php

use Vips\Crop;
use Vips\DecodeException;
use Vips\Direction;
use Vips\Exception as VipsException;
use Vips\Format;
use Vips\Image;
use Vips\Vips;

function expectException(string $label, string $class, callable $operation): void
{
    try {
        $operation();
    } catch (VipsException $e) {
        if (get_class($e) !== $class) {
            throw $e;
        }
        printf("%s: %s\n", $label, $class);
        return;
    }
    throw new RuntimeException("$label: expected $class");
}

$loadable = Vips::loadableFormats();
$savable = Vips::savableFormats();
foreach ([Format::Jpeg, Format::Png, Format::Gif, Format::Webp] as $required) {
    if (!in_array($required, $loadable, true) || !in_array($required, $savable, true)) {
        throw new RuntimeException("Required trace codec unavailable: {$required->value}");
    }
}

$fixtures = __DIR__ . '/../images';
foreach ($loadable as $format) {
    $name = $format === Format::Jpeg ? 'quad.jpg' : "quad.{$format->value}";
    $thumb = Image::fromFile("$fixtures/$name")->thumbnail(16);
    // Evaluate too, including when the corresponding saver is unavailable.
    $thumb->pixelAt(0, 0);
    printf("Loaded and thumbnailed %s\n", $name);
}

$source = Image::fromFile("$fixtures/quad.png")->thumbnail(16);
$dir = sys_get_temp_dir() . '/vips-getenv-' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) {
    throw new RuntimeException('Unable to create trace output directory');
}
try {
    foreach ($savable as $format) {
        $encoded = $source->writeToString($format);
        $target = "$dir/output.{$format->value}";
        $source->writeToFile($target, $format);
        if ($encoded === '' || filesize($target) <= 0) {
            throw new RuntimeException("Empty output from {$format->value} saver");
        }
        printf("Saved %s to string and file\n", $format->value);
    }

    $strict = Image::fromFile("$fixtures/truncated.jpg", ['failOn' => 'truncated']);
    expectException('Deferred JPEG decode at file write with failOn=truncated', DecodeException::class,
        fn () => $strict->writeToFile("$dir/broken.png", Format::Png));
    expectException('Missing file', VipsException::class,
        fn () => Image::fromFile("$dir/missing.png"));

    if (!chmod($dir, 0500)) {
        throw new RuntimeException('Unable to make trace output directory read-only');
    }
    expectException('Unwritable target directory', VipsException::class,
        fn () => $source->writeToFile("$dir/denied.png", Format::Png));
} finally {
    chmod($dir, 0700);
    foreach (glob("$dir/*") as $path) {
        unlink($path);
    }
    rmdir($dir);
}

$palette = $source->writeToString(Format::Png, ['palette' => true]);
// The IHDR colour type byte is 3 for an indexed PNG.
if (($palette[25] ?? null) !== "\x03") {
    throw new RuntimeException('Expected a palette PNG');
}

$attention = Image::fromFile("$fixtures/quad.png")->thumbnail(16, 10, Crop::Attention);
if ($attention->width() !== 16 || $attention->height() !== 10) {
    throw new RuntimeException('Unexpected still attention thumbnail dimensions');
}
$pixel = $attention->rotate(90)->flip(Direction::Vertical)
    ->composite(Image::blank(8, 8, 'white'), 1, 1)->sharpen()->pixelAt(4, 4);
if (min($pixel) < 250) {
    throw new RuntimeException('Expected a white pixel in the composited region');
}
if ($attention->embed(1, 1, 18, 12, 'white')->blur(1)->pixelAt(0, 0)['alpha'] !== 255) {
    throw new RuntimeException('Expected an opaque pixel in the padded and blurred image');
}
echo "Evaluated still attention thumbnail and transform pipeline\n";

foreach ([Format::Gif, Format::Webp] as $format) {
    $name = "anim.{$format->value}";
    $animation = Image::fromString(file_get_contents("$fixtures/$name"));
    foreach ([Crop::None, Crop::Attention] as $crop) {
        $height = $crop === Crop::Attention ? 10 : null;
        $thumb = $animation->thumbnail(16, $height, $crop);
        $back = Image::fromString($thumb->writeToString($format));
        if ($back->width() !== 16 || $back->height() !== ($height ?? 12)
            || $back->frames() < 2 || $back->frames() !== $animation->frames()) {
            throw new RuntimeException("Unexpected dimensions or frame count in $name ({$crop->name})");
        }
        $back->pixelAt(0, 0);
        printf("Round-tripped %s (%s crop, %d frames)\n", $name, $crop->name, $back->frames());
    }
}

$png = file_get_contents("$fixtures/alpha.png");
// Give RGBA an invalid bit depth and a valid IHDR checksum so the loader reports a hard error.
$error = $png;
$error[24] = "\x03";
$error = substr_replace($error, pack('N', crc32(substr($error, 12, 17))), 29, 4);
expectException('Corrupt PNG with failOn=error', DecodeException::class,
    fn () => Image::fromString($error, ['failOn' => 'error'])->writeToString(Format::Png));

// Test 036d's IHDR checksum corruption can fail at the header or during evaluation.
$png[32] = "\xd9";
expectException('Corrupt PNG with failOn=warning', DecodeException::class,
    fn () => Image::fromString($png, ['failOn' => 'warning'])->sharpen()->writeToString(Format::Png));
