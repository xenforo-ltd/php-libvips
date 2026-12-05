--TEST--
AVIF input is refused where libvips flags heifload as untrusted, unless libvips.allow_untrusted_loaders lists avif
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (!function_exists('proc_open')) {
    die('skip proc_open() is not available');
}
Vips\Vips::memoryStats();
ob_start();
phpinfo(INFO_MODULES);
// The libvips-8.18-libheif-1.21 image sets VIPS_TEST_REQUIRE_UNTRUSTED_HEIF=1: there the test must run
// (and fails if libvips does not flag heifload), never skip silently.
if (!str_contains(ob_get_clean(), 'AVIF input (heifload) => flagged untrusted by libvips')
    && getenv('VIPS_TEST_REQUIRE_UNTRUSTED_HEIF') !== '1') {
    die('skip libvips does not flag heifload as untrusted here (it does from 8.18.6 with libheif before 1.23.2)');
}
--INI--
libvips.loaders=jpeg,png,gif,webp,avif,jxl
--FILE--
<?php
require __DIR__ . '/env-marker.inc';
$child = <<<'PHP'
use Vips\Format;
use Vips\Image;
use Vips\Vips;
Vips::memoryStats();
ob_start();
phpinfo(INFO_MODULES);
foreach (explode("\n", ob_get_clean()) as $line) {
    if (str_starts_with($line, 'AVIF input (heifload) => ')) {
        echo substr($line, strlen('AVIF input (heifload) => ')), "\n";
    }
}
echo 'loadable: ', var_export(in_array(Format::Avif, Vips::loadableFormats(), true), true), "\n";
echo 'savable: ', var_export(in_array(Format::Avif, Vips::savableFormats(), true), true), "\n";
try {
    $result = Image::fromString(file_get_contents($argv[1]))->width();
} catch (\Vips\Exception $e) {
    $result = get_class($e) . ': ' . $e->getMessage();
}
echo "decode: $result\n";
PHP;
$avif = __DIR__ . '/images/quad.avif';
echo vips_test_child($child, [], [], [$avif], ['libvips.loaders' => 'jpeg,png,gif,webp,avif,jxl']);
echo vips_test_child($child, [], [], [$avif], ['libvips.loaders' => 'jpeg,png,gif,webp,avif,jxl', 'libvips.allow_untrusted_loaders' => 'avif']);
--EXPECTF--
flagged untrusted by libvips: refused (see libvips.allow_untrusted_loaders)
loadable: false
savable: true
decode: Vips\UnsupportedFormatException: No allowed loader recognises this data
flagged untrusted by libvips: allowed by libvips.allow_untrusted_loaders
loadable: true
savable: true
decode: %d
