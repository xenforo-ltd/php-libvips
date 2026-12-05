<?php
// Whether this libvips can load $format once libvips.loaders lists it. --SKIPIF-- sections run without
// the test's --INI-- section, so Vips::loadableFormats() there reflects the default loaders (no AVIF or
// JPEG XL); a child PHP with every loader enabled answers instead. libvips.allow_untrusted_loaders is
// left at its default, as in the tests that use this.
function vips_test_loadable_when_enabled(string $format): bool
{
    $cmd = [PHP_BINARY, '-n', '-d', 'extension_dir=' . ini_get('extension_dir'), '-d', 'extension=libvips',
        '-d', 'libvips.loaders=jpeg,png,gif,webp,avif,jxl', '-r',
        'echo implode(",", array_map(fn ($f) => $f->value, Vips\Vips::loadableFormats()));'];
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($p)) {
        return false;
    }
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($p);
    return in_array($format, explode(',', trim((string) $out)), true);
}
