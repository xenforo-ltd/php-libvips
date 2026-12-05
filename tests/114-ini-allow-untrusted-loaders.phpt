--TEST--
libvips.allow_untrusted_loaders: only avif and jxl can be listed, unknown names warn, and it is a system setting
--EXTENSIONS--
libvips
--INI--
libvips.allow_untrusted_loaders=AVIF, jxl ,tiff,png
--FILE--
<?php
var_dump(ini_get('libvips.allow_untrusted_loaders'));
var_dump(ini_set('libvips.allow_untrusted_loaders', ''));
// avif and jxl are allowed: whatever libvips says about their loaders, they are not refused.
Vips\Vips::memoryStats();
ob_start();
phpinfo(INFO_MODULES);
$info = explode("\n", ob_get_clean());
foreach (['AVIF input (heifload)', 'JXL input (jxlload)'] as $row) {
    var_dump(in_array("$row => trusted by libvips", $info, true)
        || in_array("$row => flagged untrusted by libvips: allowed by libvips.allow_untrusted_loaders", $info, true));
}
--EXPECT--
Warning: PHP Startup: libvips.allow_untrusted_loaders: unknown format "tiff" ignored in Unknown on line 0

Warning: PHP Startup: libvips.allow_untrusted_loaders: "png" ignored, only avif and jxl can be listed in Unknown on line 0
string(19) "AVIF, jxl ,tiff,png"
bool(false)
bool(true)
bool(true)
