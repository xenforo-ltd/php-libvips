<?php

declare(strict_types=1);

use Vips\Crop;
use Vips\Format;
use Vips\Image;
use Vips\Size;
use Vips\Vips;

header('Content-Type: application/json');

$dir = __DIR__ . '/images';
$w = $_GET['w'] ?? '';

try {
    $out = ['pid' => getmypid(), 'workload' => $w];
    switch ($w) {
        case 'info':
            $out += [
                'ffi.enable' => ini_get('ffi.enable'),
                'zend.max_allowed_stack_size' => ini_get('zend.max_allowed_stack_size'),
                'libvips.concurrency' => ini_get('libvips.concurrency'),
                'sapi' => PHP_SAPI,
                'php' => PHP_VERSION,
                'vips' => Vips::version(),
                'savable' => array_map(
                    static fn($f) => $f instanceof BackedEnum ? $f->value : (string) $f,
                    Vips::savableFormats(),
                ),
            ];
            break;
        case 'avatar':
            $big = Image::fromFile("$dir/orient-6.jpg")
                ->thumbnail(384, 384, crop: Crop::Centre, size: Size::Both, autoOrient: true);
            $mid = $big->thumbnail(96, 96, crop: Crop::Centre);
            $small = $mid->thumbnail(48, 48, crop: Crop::Centre);
            $out['sizes'] = [];
            foreach ([$big, $mid, $small] as $im) {
                $out['sizes'][] = [
                    'width' => $im->width(),
                    'height' => $im->height(),
                    'bytes' => strlen($im->writeToString(Format::Jpeg, ['quality' => 85])),
                ];
            }
            break;
        case 'gif':
            $src = Image::fromFile("$dir/anim.gif");
            $im = $src->thumbnail(32);
            $out += [
                'input_frames' => $src->frames(),
                'width' => $im->width(),
                'height' => $im->height(),
                'frames' => $im->frames(),
                'bytes' => strlen($im->writeToString(Format::Gif)),
            ];
            break;
        case 'webp':
        case 'avif':
            $im = Image::fromFile("$dir/orient-6.jpg")->thumbnail(384, 384, crop: Crop::Centre, size: Size::Both, autoOrient: true);
            $format = $w === 'webp' ? Format::Webp : Format::Avif;
            $savable = array_map(
                static fn($f) => $f instanceof BackedEnum ? $f->value : (string) $f,
                Vips::savableFormats(),
            );
            if (!in_array($format->value, $savable, true)) {
                http_response_code(501);
                $out['error'] = "$w is not savable";
                break;
            }
            $out += [
                'width' => $im->width(),
                'height' => $im->height(),
                'frames' => $im->frames(),
                'bytes' => strlen($im->writeToString($format, ['quality' => 70])),
            ];
            break;
        default:
            http_response_code(400);
            $out['error'] = 'unknown workload';
    }
} catch (Throwable $e) {
    http_response_code(500);
    $out['error'] = $e::class . ': ' . $e->getMessage();
}
echo json_encode($out);
