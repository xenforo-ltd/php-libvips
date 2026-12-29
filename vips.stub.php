<?php

/** @generate-class-entries */

namespace Vips;

enum Format: string
{
    case Jpeg = 'jpeg';
    case Png = 'png';
    case Gif = 'gif';
    case Webp = 'webp';
    case Avif = 'avif';
    case Jxl = 'jxl';
}

enum Crop
{
    case None;
    case Centre;
    case Attention;
    case Entropy;
}

enum Size
{
    case Down;
    case Both;
    case Force;
}

enum Direction
{
    case Horizontal;
    case Vertical;
    case Both;
}

enum BlendMode
{
    case Over;
    case Multiply;
    case Screen;
    case Overlay;
}

/**
 * @strict-properties
 * @not-serializable
 */
final class Image
{
    private function __construct() {}

    /** @param array{maxWidth?:int,maxHeight?:int,maxPixels?:int,maxFrames?:int,maxTotalPixels?:int,failOn?:'none'|'truncated'|'error'|'warning',allFrames?:bool} $options */
    public static function fromFile(string $path, array $options = []): Image {}

    public static function fromString(string $data, array $options = []): Image {}

    // $background: 'white', 'black', 'transparent', '#rgb', '#rrggbb', '#rrggbbaa', or a list of 3 or 4 ints (0-255).
    public static function blank(int $width, int $height, array|string $background = 'white'): Image {}

    public function width(): int {}

    public function height(): int {}

    public function frames(): int {}

    public function format(): ?Format {}

    public function hasAlpha(): bool {}

    public function bands(): int {}

    public function orientation(): int {}

    /** @return list<int> */
    public function frameDelays(): array {}

    public function loopCount(): int {}

    public function hasIccProfile(): bool {}

    public function colourspace(): string {}

    public function thumbnail(int $width, ?int $height = null, Crop $crop = Crop::None, Size $size = Size::Down, bool $autoOrient = false): Image {}

    public function resize(int $width, int $height): Image {}

    public function crop(int $x, int $y, int $width, int $height): Image {}

    // Places the image with its top-left corner at ($x, $y) of a $width x $height canvas, in every frame.
    // The parts outside the canvas are cut off, and $background (as for blank()) fills what the image
    // does not cover; the image's own transparency is kept. The image becomes 8-bit sRGB (or 8-bit b-w
    // when it was grey and $background is grey); an alpha band is added when $background is not opaque.
    public function embed(int $x, int $y, int $width, int $height, array|string $background = 'transparent'): Image {}

    // Positive degrees turn clockwise. Right angles move pixels and keep the image's format. Any other
    // angle resamples: the image becomes 8-bit sRGB (or 8-bit b-w when $background is grey), and
    // $background (as for blank()) fills the uncovered corners; an alpha band is added when it is
    // not opaque.
    public function rotate(float $degrees, array|string $background = 'transparent'): Image {}

    public function flip(Direction $direction): Image {}

    public function autoOrient(): Image {}

    // Draws the first frame of $overlay with its top-left corner at ($x, $y) of every frame; the parts
    // outside the frame are cut off. Both become 8-bit sRGB first: so is the result, with an alpha band
    // when either had one.
    public function composite(Image $overlay, int $x, int $y, BlendMode $mode = BlendMode::Over): Image {}

    // Multiplies the alpha band by $factor (0 to 1), adding an opaque one first when there is none.
    public function multiplyAlpha(float $factor): Image {}

    // Composites the image onto $background (as for blank()) and drops the alpha band: the image
    // becomes 8-bit sRGB (8-bit b-w when it was grey and $background is grey). $background must be
    // opaque: a colour with alpha below 255 (such as 'transparent') throws a ValueError. An image
    // without alpha is returned unchanged.
    public function flatten(array|string $background = 'white'): Image {}

    // Adds an opaque alpha band, unless there is one already.
    public function addAlpha(): Image {}

    // $space: 'srgb', 'b-w', 'cmyk', 'lab', 'scrgb', 'rgb16' or 'grey16'. CMYK is made through
    // libvips' built-in CMYK profile, which the result carries. A grey result keeps the ICC profile
    // only if it is a grey one, an RGB result only if it is an RGB one.
    public function toColourspace(string $space): Image {}

    // Unsharp masking of the lightness, as libvips' sharpen. $sigma: 0.000001 to 10; $x1, $m1 and
    // $m2: 0 to 1000000.
    public function sharpen(float $sigma = 0.5, float $x1 = 2.0, float $m1 = 0.0, float $m2 = 3.0): Image {}

    // Gaussian blur, keeping the image's format. $sigma is the standard deviation in pixels:
    // 0 (no blur) to 100.
    public function blur(float $sigma): Image {}

    // Drops all metadata (EXIF, XMP, IPTC, orientation, comments, ...) but the frame layout, delays
    // and loop count, and the ICC profile when $keepIcc. The pixels are not changed.
    public function stripMetadata(bool $keepIcc = true): Image {}

    /** @return array{red:int,green:int,blue:int,alpha:int} */
    public function pixelAt(int $x, int $y): array {}

    /** @param array{quality?:int,progressive?:bool,optimizeCoding?:bool,compression?:int,palette?:bool,effort?:int,dither?:float,bitdepth?:int,lossless?:bool,distance?:float,keepIcc?:bool,stripMetadata?:bool} $options */
    public function writeToFile(string $path, ?Format $format = null, array $options = []): void {}

    /** @param array{quality?:int,progressive?:bool,optimizeCoding?:bool,compression?:int,palette?:bool,effort?:int,dither?:float,bitdepth?:int,lossless?:bool,distance?:float,keepIcc?:bool,stripMetadata?:bool} $options */
    public function writeToString(Format $format, array $options = []): string {}
}

final class Vips
{
    private function __construct() {}

    public static function version(): string {}

    /** @return list<Format> */
    public static function loadableFormats(): array {}

    /** @return list<Format> */
    public static function savableFormats(): array {}

    /** @return array{memory:int,memoryHighwater:int,allocations:int,files:int} */
    public static function memoryStats(): array {}
}

class Exception extends \RuntimeException {}

final class UnsupportedFormatException extends Exception {}

final class LimitExceededException extends Exception {}

final class DecodeException extends Exception {}

final class EncodeException extends Exception {}

final class TimeoutException extends Exception {}
