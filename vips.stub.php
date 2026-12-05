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
