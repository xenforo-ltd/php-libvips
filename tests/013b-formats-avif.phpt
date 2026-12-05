--TEST--
AVIF is listed when libvips can really encode and decode AV1
--SKIPIF--
<?php
if (!extension_loaded('libvips')) die('skip libvips not loaded');
$out = @shell_exec('vips -l heifsave_target 2>&1');
if (!is_string($out) || stripos($out, 'heif') === false) die('skip vips CLI / heifsave not available');
--INI--
libvips.loaders=jpeg,png,gif,webp,avif,jxl
--FILE--
<?php
use Vips\Format;
use Vips\Vips;
// Unless libvips flags heifload as untrusted and libvips.allow_untrusted_loaders does not list avif
// (test 113).
Vips::memoryStats();
ob_start();
phpinfo(INFO_MODULES);
$refused = str_contains(ob_get_clean(), 'AVIF input (heifload) => flagged untrusted by libvips: refused');
var_dump(in_array(Format::Avif, Vips::loadableFormats(), true) !== $refused);
var_dump(in_array(Format::Avif, Vips::savableFormats(), true));
--EXPECT--
bool(true)
bool(true)
