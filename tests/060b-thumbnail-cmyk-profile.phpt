--TEST--
A thumbnail of a CMYK image without a profile keeps a profile of its own once its pipeline is gone
--EXTENSIONS--
libvips
--INI--
libvips.cache_max_ops=0
--FILE--
<?php
use Vips\Format;
use Vips\Image;

// libvips (8.18 at least; 8.15 and 8.16 attach none) tags such a thumbnail with its fallback CMYK
// profile without owning it: the profile lives in the operation that loaded it. thumbnail() copies
// its result to memory and drops that pipeline, and with the operation cache off nothing else holds
// the profile. Reading it afterwards (every save does) read freed memory: valgrind and ASan report
// it, a plain build may crash or write garbage.
$data = file_get_contents(__DIR__ . '/images/cmyk.jpg');
$t = Image::fromString($data)->thumbnail(16);
unset($data);
gc_collect_cycles();
// Churn the allocator so freed memory is reused.
$junk = [];
for ($i = 0; $i < 64; $i++) {
    $junk[] = str_repeat(chr($i), 65536);
}
unset($junk);
// The profile is still there (libvips 8.15 and 8.16 attach none), and survives a metadata copy. Every
// saver then drops it (it is not an sRGB profile), so the saves read it but do not show it.
$v815 = version_compare(Vips\Vips::version(), '8.15.0', '>=') && version_compare(Vips\Vips::version(), '8.17.0', '<');
echo 'profile: ', $t->hasIccProfile() ? 'attached' : 'none' . ($v815 ? ' (libvips 8.15/8.16)' : ''),
    ', after stripMetadata(): ', $t->stripMetadata()->hasIccProfile() ? 'attached' : 'none', "\n";
$a = $t->writeToString(Format::Jpeg, ['stripMetadata' => false]);
$b = $t->writeToString(Format::Jpeg, ['stripMetadata' => false]);
var_dump($a === $b);
echo $t->colourspace(), ' ', implode(',', array_slice($t->pixelAt(0, 0), 0, 3)) !== '' ? 'pixels' : 'none', "\n";
--EXPECTF--
profile: %r(attached, after stripMetadata\(\): attached|none \(libvips 8\.15\/8\.16\), after stripMetadata\(\): none)%r
bool(true)
srgb pixels
