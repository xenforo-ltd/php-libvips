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
