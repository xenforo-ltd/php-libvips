--TEST--
loadableFormats() / savableFormats()
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Vips;
foreach ([Vips::loadableFormats(), Vips::savableFormats()] as $list) {
    var_dump(array_is_list($list));
    foreach ($list as $f) { if (!$f instanceof Format) echo "bad\n"; }
    foreach ([Format::Jpeg, Format::Png, Format::Gif, Format::Webp] as $need) {
        var_dump(in_array($need, $list, true));
    }
    $idx = array_map(fn($f) => array_search($f, Format::cases(), true), $list);
    $sorted = $idx; sort($sorted);
    var_dump($idx === $sorted);
}
--EXPECT--
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
bool(true)
