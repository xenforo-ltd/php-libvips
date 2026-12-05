--TEST--
A save whose encoder runs past libvips.max_eval_time in one uninterruptible call still throws TimeoutException
--EXTENSIONS--
libvips
zlib
--INI--
; No limit for the reference save (it takes minutes under valgrind); the runtime limit below tightens it.
libvips.max_eval_time=0
--SKIPIF--
<?php
if (!in_array(Vips\Format::Avif, Vips\Vips::savableFormats(), true)) {
    die('skip avif not savable');
}
--FILE--
<?php
// libaom encodes a frame in one call that has no libvips eval point, so no eval point can see the
// deadline pass during it: the save checks the clock when the saver returns.
require __DIR__ . '/noise-png.inc';
$img = Vips\Image::fromString(vips_test_noise_png(600, 600));
$start = hrtime(true);
$img->writeToString(Vips\Format::Avif, ['effort' => 9]);
$full = (hrtime(true) - $start) / 1e9;
// A third of what the whole save takes: past the decode (the eval points), inside the encode.
ini_set('libvips.max_eval_time', (string) max(0.001, round($full / 3, 3)));
try {
    $img->writeToString(Vips\Format::Avif, ['effort' => 9]);
    echo "saved\n";
} catch (Vips\TimeoutException $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
--EXPECT--
Vips\TimeoutException: Image processing exceeded libvips.max_eval_time
