--TEST--
JXL input is refused where libvips flags jxlload as untrusted, unless libvips.allow_untrusted_loaders lists jxl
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
if (!str_contains(ob_get_clean(), 'JXL input (jxlload) => flagged untrusted by libvips')) {
    die('skip libvips does not flag jxlload as untrusted here (or has no JXL support)');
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
    if (str_starts_with($line, 'JXL input (jxlload) => ')) {
        echo substr($line, strlen('JXL input (jxlload) => ')), "\n";
    }
}
echo 'loadable: ', var_export(in_array(Format::Jxl, Vips::loadableFormats(), true), true), "\n";
echo 'savable: ', var_export(in_array(Format::Jxl, Vips::savableFormats(), true), true), "\n";
try {
    $result = Image::fromString(file_get_contents($argv[1]))->width();
} catch (\Vips\Exception $e) {
    $result = get_class($e) . ': ' . $e->getMessage();
}
echo "decode: $result\n";
PHP;
$jxl = __DIR__ . '/images/quad.jxl';
echo vips_test_child($child, [], [], [$jxl], ['libvips.loaders' => 'jpeg,png,gif,webp,avif,jxl']);
echo vips_test_child($child, [], [], [$jxl], ['libvips.loaders' => 'jpeg,png,gif,webp,avif,jxl', 'libvips.allow_untrusted_loaders' => 'jxl']);
--EXPECTF--
flagged untrusted by libvips: refused (see libvips.allow_untrusted_loaders)
loadable: false
savable: true
decode: Vips\UnsupportedFormatException: No allowed loader recognises this data
flagged untrusted by libvips: allowed by libvips.allow_untrusted_loaders
loadable: true
savable: true
decode: %d
