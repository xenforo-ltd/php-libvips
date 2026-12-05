<?php
// Writes a small ICC v2 CMYK output profile (CMYK <-> Lab lut16 tables built from the naive model
// R = (1-C)(1-K) and so on, in sRGB), so tests have a CMYK JPEG with an embedded CMYK profile
// without committing a megabyte-sized press profile.
// Usage: php cmyk-icc.php <out.icc>
if ($argc !== 2) {
    fwrite(STDERR, "usage: php cmyk-icc.php <out.icc>\n");
    exit(2);
}

const D50 = [0.9642, 1.0, 0.8249];

function s15f16(float $v): string
{
    return pack('N', (int)round($v * 65536) & 0xFFFFFFFF);
}

function u16(float $v): string
{
    return pack('n', max(0, min(65535, (int)round($v))));
}

function srgb_to_linear(float $v): float
{
    return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
}

function linear_to_srgb(float $v): float
{
    $v = max(0.0, min(1.0, $v));
    return $v <= 0.0031308 ? $v * 12.92 : 1.055 * $v ** (1 / 2.4) - 0.055;
}

// sRGB primaries adapted to D50 (Bradford), as in ICC sRGB profiles.
const RGB_TO_XYZ = [
    [0.4360747, 0.3850649, 0.1430804],
    [0.2225045, 0.7168786, 0.0606169],
    [0.0139322, 0.0971045, 0.7141733],
];
const XYZ_TO_RGB = [
    [3.1338561, -1.6168667, -0.4906146],
    [-0.9787684, 1.9161415, 0.0334540],
    [0.0719453, -0.2289914, 1.4052427],
];

function mul(array $m, array $v): array
{
    return [
        $m[0][0] * $v[0] + $m[0][1] * $v[1] + $m[0][2] * $v[2],
        $m[1][0] * $v[0] + $m[1][1] * $v[1] + $m[1][2] * $v[2],
        $m[2][0] * $v[0] + $m[2][1] * $v[1] + $m[2][2] * $v[2],
    ];
}

function xyz_to_lab(array $xyz): array
{
    $f = function (float $t): float {
        return $t > (6 / 29) ** 3 ? $t ** (1 / 3) : $t / (3 * (6 / 29) ** 2) + 4 / 29;
    };
    [$fx, $fy, $fz] = [$f($xyz[0] / D50[0]), $f($xyz[1] / D50[1]), $f($xyz[2] / D50[2])];
    return [116 * $fy - 16, 500 * ($fx - $fy), 200 * ($fy - $fz)];
}

function lab_to_xyz(array $lab): array
{
    $fy = ($lab[0] + 16) / 116;
    $fx = $fy + $lab[1] / 500;
    $fz = $fy - $lab[2] / 200;
    $g = function (float $t): float {
        return $t > 6 / 29 ? $t ** 3 : 3 * (6 / 29) ** 2 * ($t - 4 / 29);
    };
    return [$g($fx) * D50[0], $g($fy) * D50[1], $g($fz) * D50[2]];
}

// v2 16-bit Lab encoding: L 0..100 -> 0..0xFF00, a/b -128..127.996 -> 0..0xFFFF.
function lab_encode(array $lab): string
{
    return u16($lab[0] * 0xFF00 / 100) . u16(($lab[1] + 128) * 256) . u16(($lab[2] + 128) * 256);
}

function lab_decode(float $l, float $a, float $b): array
{
    return [$l / 0xFF00 * 100, $a / 256 - 128, $b / 256 - 128];
}

function lut16(int $in, int $out, int $grid, callable $fn): string
{
    $data = 'mft2' . "\0\0\0\0" . pack('CCCC', $in, $out, $grid, 0);
    foreach ([1, 0, 0, 0, 1, 0, 0, 0, 1] as $m) {
        $data .= s15f16($m);
    }
    $data .= pack('nn', 2, 2);
    $data .= str_repeat(pack('nn', 0, 65535), $in);
    $total = $grid ** $in;
    for ($i = 0; $i < $total; $i++) {
        // First input channel varies slowest.
        $coords = [];
        $rest = $i;
        for ($c = $in - 1; $c >= 0; $c--) {
            $coords[$c] = ($rest % $grid) / ($grid - 1);
            $rest = intdiv($rest, $grid);
        }
        ksort($coords);
        $data .= $fn($coords);
    }
    $data .= str_repeat(pack('nn', 0, 65535), $out);
    return $data;
}

$a2b0 = lut16(4, 3, 5, function (array $cmyk): string {
    [$c, $m, $y, $k] = $cmyk;
    $rgb = [(1 - $c) * (1 - $k), (1 - $m) * (1 - $k), (1 - $y) * (1 - $k)];
    return lab_encode(xyz_to_lab(mul(RGB_TO_XYZ, array_map('srgb_to_linear', $rgb))));
});

$b2a0 = lut16(3, 4, 9, function (array $enc): string {
    $rgb = array_map('linear_to_srgb',
        mul(XYZ_TO_RGB, lab_to_xyz(lab_decode($enc[0] * 65535, $enc[1] * 65535, $enc[2] * 65535))));
    $k = 1 - max($rgb);
    $cmy = $k >= 1 ? [0, 0, 0] : array_map(fn ($v) => (1 - $v - $k) / (1 - $k), $rgb);
    return u16($cmy[0] * 65535) . u16($cmy[1] * 65535) . u16($cmy[2] * 65535) . u16($k * 65535);
});

$descText = "php-vips test CMYK\0";
$tags = [
    'desc' => 'desc' . "\0\0\0\0" . pack('N', strlen($descText)) . $descText . pack('NN', 0, 0) . pack('nC', 0, 0)
        . str_repeat("\0", 67),
    'cprt' => 'text' . "\0\0\0\0" . "No copyright, use freely.\0",
    'wtpt' => 'XYZ ' . "\0\0\0\0" . s15f16(D50[0]) . s15f16(D50[1]) . s15f16(D50[2]),
    'A2B0' => $a2b0,
    'B2A0' => $b2a0,
];

// The relative colorimetric tables share the perceptual ones (same offset), so every intent
// libvips may ask for is present.
$aliases = ['A2B1' => 'A2B0', 'B2A1' => 'B2A0'];

$offset = 128 + 4 + 12 * (count($tags) + count($aliases));
$table = pack('N', count($tags) + count($aliases));
$body = '';
$placed = [];
foreach ($tags as $sig => $data) {
    while (($offset + strlen($body)) % 4 !== 0) {
        $body .= "\0";
    }
    $placed[$sig] = pack('NN', $offset + strlen($body), strlen($data));
    $table .= $sig . $placed[$sig];
    $body .= $data;
}
foreach ($aliases as $sig => $of) {
    $table .= $sig . $placed[$of];
}
while (strlen($body) % 4 !== 0) {
    $body .= "\0";
}
$size = $offset + strlen($body);
$header = pack('N', $size) . "\0\0\0\0" . pack('N', 0x02100000) . 'prtr' . 'CMYK' . 'Lab '
    . pack('nnnnnn', 2026, 1, 1, 0, 0, 0) . 'acsp' . str_repeat("\0", 4 + 4 + 4 + 4 + 8) . pack('N', 0)
    . s15f16(D50[0]) . s15f16(D50[1]) . s15f16(D50[2]) . str_repeat("\0", 4 + 16 + 28);
assert(strlen($header) === 128);
$profile = $header . $table . $body;
if (file_put_contents($argv[1], $profile) !== strlen($profile)) {
    fwrite(STDERR, "cannot write {$argv[1]}\n");
    exit(1);
}
