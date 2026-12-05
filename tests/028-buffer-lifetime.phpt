--TEST--
The Image keeps its own reference to the input string, which may be freed by the caller
--EXTENSIONS--
libvips
--INI--
zend.exception_ignore_args=1
--FILE--
<?php
use Vips\Format;
use Vips\Image;

function refcount(string &$s): int
{
    ob_start();
    debug_zval_dump($s);
    preg_match('/refcount\((\d+)\)\s*$/', ob_get_clean(), $m);
    return (int)$m[1];
}

// file_get_contents() returns a fresh, non-interned string.
$data = file_get_contents(__DIR__ . '/images/quad.png');
$before = refcount($data);
$img = Image::fromString($data);
echo 'held by the Image: ', refcount($data) - $before, "\n";

// Failed loads keep no reference.
foreach ([['maxWidth' => 10], ['nope' => 1]] as $options) {
    try {
        Image::fromString($data, $options);
    } catch (Throwable $e) {
        echo get_class($e), "\n";
    }
}
unset($e);
echo 'held after failed loads (still the first Image only): ', refcount($data) - $before, "\n";

$second = Image::fromString($data);
echo 'held by two Images: ', refcount($data) - $before, "\n";
unset($second);
echo 'after freeing one: ', refcount($data) - $before, "\n";

unset($data);
gc_collect_cycles();
// Reuse the freed memory if it was freed.
$junk = [];
for ($i = 0; $i < 64; $i++) {
    $junk[] = str_repeat(chr($i), 170);
}
var_dump($img->width(), $img->height(), $img->format() === Format::Png, $img->bands());

// Pixels are decoded only now, from the Image's own reference to the freed string.
$out = $img->writeToString(Format::Png);
$fresh = Image::fromString(file_get_contents(__DIR__ . '/images/quad.png'))->writeToString(Format::Png);
echo 'write after unset: ', $out === $fresh ? 'same pixels as a fresh load' : 'DIFFERENT', "\n";
--EXPECT--
held by the Image: 1
Vips\LimitExceededException
ValueError
held after failed loads (still the first Image only): 1
held by two Images: 2
after freeing one: 1
int(64)
int(48)
bool(true)
int(3)
write after unset: same pixels as a fresh load
