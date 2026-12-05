--TEST--
HEIF items may not reference more data than the file holds (the others than av01 together, each av01 item alone, all items within four times the file or 16 MiB), and a track's meta holds only Exif and XMP items
--EXTENSIONS--
libvips
--SKIPIF--
<?php
require __DIR__ . '/loadable.inc';
if (!vips_test_loadable_when_enabled('avif')) die('skip avif not loadable');
--INI--
libvips.loaders=jpeg,png,gif,webp,avif,jxl
--FILE--
<?php
require __DIR__ . '/heif-build.inc';

// libheif concatenates an item's extents (iloc), and every extent may point at the same bytes. It reads
// every item but av01 (Exif, XMP, uri, grid...) while libvips reads the header, before any limit
// applies, so the lengths of all their extents together may not exceed the input. av01 items are read
// only to decode them in libheif 1.21 and later, and real files share data between them, so each one
// alone is bounded instead, and all items together within four times the input: libheif 1.12 to 1.17
// read av01 items with a cdsc reference at the header too, and 1.21 and later keep each decoded item's
// data for the life of the context.
$cdsc = fn (int ...$ids) => heif_full('iref', 0, implode('', array_map(fn ($id) => heif_box('cdsc', pack('nnn', $id, 1, 1)), $ids)));
$uri = fn (int $id) => [$id, 'uri ', '', "\0urn:example\0"];
$av01 = fn (int $id) => [$id, 'av01', '', "\0"];
// The built AVIF with item 1 placed as heif_avif() placed it and the extra items given as iloc entries,
// uri items unless the option 'item' makes them otherwise; the option 'infe' => false leaves them out
// of the iinf.
$with = function (array $extra, array $o = []) use ($uri, $cdsc): string {
    $ids = array_map(fn ($e) => $e[0], $extra);
    return heif_avif($o + [
        'items' => ($o['infe'] ?? true) ? array_map($o['item'] ?? $uri, $ids) : [],
        'iref' => $ids && ($o['infe'] ?? true) ? $cdsc(...$ids) : '',
        'iloc' => fn (array $placed) => heif_iloc(array_merge([[1, [[$placed[0][1], $placed[0][2]]]]], $extra), $o['iloc_version'] ?? 1, $o['iloc_sizes'] ?? [4, 4, 0, 0]),
    ]);
};
$coded = strlen(heif_quad_parts()[1]);
$mdat_at = fn (string $d) => strpos($d, 'mdat') + 4;
$probe = $with([]);
$at = $mdat_at($probe);

echo "Accepted:\n";
// The file length does not depend on the values in the iloc, so a trial build gives it.
// Two uri items that read the file's length together, plus $over bytes.
$exact = function (int $over) use ($with): string {
    $len = strlen($with([[2, [[0, 1]]], [3, [[0, 1]]]]));
    return $with([[2, [[0, intdiv($len, 2)]]], [3, [[0, $len - intdiv($len, 2) + $over]]]]);
};
// An av01 item 2 that reads the file's length and $over bytes more on its own, besides item 1's coded data.
$av01_reading = function (int $over) use ($with, $av01): string {
    $len = strlen($with([[2, [[0, 1], [0, 1]]]], ['item' => $av01]));
    return $with([[2, [[0, intdiv($len, 2)], [0, $len - intdiv($len, 2) + $over]]]], ['item' => $av01]);
};
// av01 items 2 to 5 that read four times the file's length, plus $over bytes, with item 1's coded data.
// The bound is four times the file or 16 MiB, whichever is more: a file over 4 MiB is bounded at four
// times itself, a smaller one at 16 MiB (avifenc writes identical grid tiles once, so a near-blank grid
// of a few KB can reference six times itself).
$big = ['top' => ['ftyp', 'meta', 'mdat', heif_box('free', str_repeat("\0", 5 << 20))]];
$four = function (int $over, array $o = []) use ($with, $av01, $coded): string {
    $len = strlen($with(array_map(fn ($id) => [$id, [[0, 1]]], range(2, 5)), ['item' => $av01] + $o));
    return $with(array_merge(array_map(fn ($id) => [$id, [[0, $len]]], range(2, 4)), [[5, [[0, $len - $coded + $over]]]]), ['item' => $av01] + $o);
};
// av01 items with a cdsc reference, each over the same 1 MiB, more than four times the file together.
$over_mib = fn (int $n) => $with(array_map(fn ($id) => [$id, [[0, 1 << 20]]], range(2, $n + 1)), ['item' => $av01] + $big);
$many = 1;
while ($many << 20 <= 4 * strlen($over_mib($many))) {
    $many++;
}
// A track's meta box: an animated AVIF from avifenc keeps its Exif there; libheif 1.21 and later read a
// uri item with the GIMI content ID type from it (1.21.2 aborts when that read fails, and dereferences
// a null iloc when there is none).
$anim = substr_replace(file_get_contents(__DIR__ . '/images/heif/avif-anim.avif'), 'avif', 8, 4);
$hdlr = heif_full('hdlr', 0, "\0\0\0\0pict" . str_repeat("\0", 13));
$gimi = heif_infe(1, 'uri ', 2, "\0urn:uuid:15beb8e4-944d-5fc6-a3dd-cb5a7e655c73\0");
$trak_meta = fn (string $body, int $version = 0) => heif_replace_trak_meta($anim, heif_full('meta', $version, $hdlr . $body));
// Enough av01 items over the coded data that their lengths together exceed the file.
$shared = 2;
while ($shared * $coded <= strlen($with(array_map(fn ($id) => [$id, [[$at, $coded]]], range(2, $shared)), ['item' => $av01]))) {
    $shared++;
}
foreach ([
    'iloc version 1, construction method 0' => $with([]),
    'iloc version 2 (32-bit item IDs and count)' => $with([], ['iloc_version' => 2]),
    'iloc version 0' => $with([], ['iloc_version' => 0]),
    '64-bit offsets, lengths and base offsets' => $with([[2, [[0, 8]], 0, 0]], ['iloc_sizes' => [8, 8, 8, 0]]),
    'a uri item in idat (construction method 1)' => $with([[2, [[0, 4]], 1]], ['meta_extra' => heif_box('idat', 'abcd')]),
    'items referencing exactly as many bytes as the file holds' => $exact(0),
    'av01 items sharing the coded data, more than the file holds together' => $with(array_map(fn ($id) => [$id, [[$at, $coded]]], range(2, $shared)), ['item' => $av01]),
    'an av01 item repeating the coded data up to the file\'s length' => $with([[2, array_fill(0, intdiv(strlen($probe), $coded), [$at, $coded])]], ['item' => $av01]),
    'an av01 item reading exactly as many bytes as the file holds' => $av01_reading(0),
    'av01 items reading exactly four times a 5 MiB file together' => $four(0, $big),
    'av01 items reading more than four times a small file together, within 16 MiB' => $four(1),
    'av01 items with cdsc references, each over the same 1 MiB, within four times the file' => $over_mib($many - 1),
    'an animated AVIF whose track meta holds Exif (avifenc)' => $anim,
    'a track meta with Exif and XMP items' => $trak_meta(heif_iinf([heif_infe(1, 'Exif'), heif_infe(2, 'mime', 2, "\0application/rdf+xml\0")])),
] as $name => $data) {
    $o = heif_outcome($data);
    echo "  $name: ", str_starts_with($o, 'UnsupportedFormatException: AVIF input') ? $o : 'passes the item check', "\n";
}

// libvips' "source: bad seek to N" messages removed, without preg_replace(), whose JIT valgrind flags.
$without_seeks = function (string $s): string {
    while (($i = strpos($s, 'source: bad seek to ')) !== false) {
        $j = $i + strlen('source: bad seek to ');
        $j += strspn($s, '0123456789', $j);
        $j += strspn($s, " \t\r\n", $j);
        $s = substr($s, 0, $i) . substr($s, $j);
    }
    return $s;
};
echo "Refused:\n";
foreach ([
    'items referencing one byte more than the file holds' => $exact(1),
    'one item repeating the coded data in 32 extents' => $with([[2, array_fill(0, 32, [$at, $coded])]]),
    'three items each pointing at the same 4096 bytes' => $with(array_map(fn ($id) => [$id, [[0, 4096]]], range(2, 4)), ['top' => ['ftyp', 'meta', 'mdat', heif_box('free', str_repeat('x', 5000))]]),
    'an av01 item reading one byte more than the file holds' => $av01_reading(1),
    'av01 items reading four times a 5 MiB file and one byte more' => $four(1, $big),
    'av01 items with cdsc references, each over the same 1 MiB, more than four times the file' => $over_mib($many),
    'an av01 item repeating the coded data in 32 extents' => $with([[2, array_fill(0, 32, [$at, $coded])]], ['item' => $av01]),
    'three items without an infe each pointing at the same 4096 bytes' => $with(array_map(fn ($id) => [$id, [[0, 4096]]], range(2, 4)), ['infe' => false, 'top' => ['ftyp', 'meta', 'mdat', heif_box('free', str_repeat('x', 5000))]]),
    'a uri item and a grid item each pointing at the same 4096 bytes' => $with([[2, [[0, 4096]]], [3, [[0, 4096]]]], ['item' => fn ($id) => $id === 2 ? $uri($id) : [$id, 'grid', '', "\0"], 'top' => ['ftyp', 'meta', 'mdat', heif_box('free', str_repeat('x', 5000))]]),
    'an item that one infe calls av01 and another uri, sharing 4096 bytes with a uri item' => $with([[2, [[0, 4096]]], [3, [[0, 4096]]]], ['items' => [$av01(2), $uri(2), $uri(3)], 'iinf' => fn (array $e) => heif_iinf($e), 'top' => ['ftyp', 'meta', 'mdat', heif_box('free', str_repeat('x', 5000))]]),
    'an extent of length 0 (the rest of the file) and one byte more' => $with([[2, [[0, 0]]], [3, [[0, 1]]]]),
    'an extent past the end of the file' => $with([[2, [[$at, 1 << 20]]]]),
    'an extent past the end of its idat' => $with([[2, [[2, 4]], 1]], ['meta_extra' => heif_box('idat', 'abcd')]),
    'construction method 1 without an idat' => $with([[2, [[0, 4]], 1]]),
    'construction method 2 (item offset)' => $with([[2, [[0, 4]], 2]]),
    'a 64-bit base offset that wraps round' => $with([[2, [[2, 4]], 0, -1]], ['iloc_sizes' => [8, 8, 8, 0]]),
    'a 64-bit length of 2^64 - 1' => $with([[2, [[0, -1]]]], ['iloc_sizes' => [8, 8, 0, 0]]),
    'item extents over the HEIF item check\'s limit' => heif_avif([
        'items' => [$uri(2), $uri(3)],
        'iloc' => fn (array $placed) => heif_iloc([[1, [[$placed[0][1], $placed[0][2]]]], [2, array_fill(0, 65535, [0, 0])], [3, array_fill(0, 65535, [0, 0])]], 1, [0, 0, 0, 0]),
    ]),
    'iloc version 3' => $with([], ['iloc_version' => 3]),
    'an offset size of 2' => $with([], ['iloc_sizes' => [2, 4, 0, 0]]),
    'an index size of 4' => $with([], ['iloc_sizes' => [4, 4, 0, 4]]),
    'iloc item count over its items' => heif_avif(['iloc' => fn (array $p) => heif_iloc([[1, [[$p[0][1], $p[0][2]]]]], 1, [4, 4, 0, 0], 2)]),
    'iloc cut short in an extent' => heif_avif(['iloc' => function (array $p): string {
        $cut = substr(heif_iloc([[1, [[$p[0][1], $p[0][2]]]]]), 0, -2);
        return substr_replace($cut, pack('N', strlen($cut)), 0, 4);
    }]),
    'bytes after the last iloc item' => heif_avif(['iloc' => fn (array $p) => heif_full('iloc', 1, substr(heif_iloc([[1, [[$p[0][1], $p[0][2]]]]]), 12) . "\0\0")]),
    'an item listed twice in iloc' => heif_avif(['iloc' => fn (array $p) => heif_iloc([[1, [[$p[0][1], $p[0][2]]]], [1, [[0, 4]]]])]),
    'a second iloc box' => $with([], ['meta_extra' => heif_iloc([[1, [[0, 4]]]])]),
    'a second idat box' => $with([[2, [[0, 4]], 1]], ['meta_extra' => heif_box('idat', 'abcd') . heif_box('idat', 'efgh')]),
    'a track meta with a GIMI content ID item over 16 bytes of the file (libheif 1.21.2 aborts)' => $trak_meta(heif_iinf([$gimi]) . heif_iloc([[1, [[0, 16]]]], 0)),
    'a track meta with a GIMI content ID item and no iloc (libheif 1.21.2 crashes)' => $trak_meta(heif_iinf([$gimi])),
    'a track meta with an hvc1 item' => $trak_meta(heif_iinf([heif_infe(1, 'hvc1')])),
    'a track meta with an image/jpeg mime item' => $trak_meta(heif_iinf([heif_infe(1, 'mime', 2, "\0image/jpeg\0")])),
    'a track meta of version 1' => $trak_meta(heif_iinf([heif_infe(1, 'Exif')]), 1),
    'a track meta with two iinf boxes' => $trak_meta(heif_iinf([heif_infe(1, 'Exif')]) . heif_iinf([$gimi])),
    'a track with two meta boxes' => heif_avif(['top' => ['ftyp', 'meta', heif_moov(['av01'], 0, null, heif_full('meta', 0, $hdlr) . heif_full('meta', 0, $hdlr . heif_iinf([$gimi]))), 'mdat']]),
] as $name => $data) {
    echo "  $name: ", $without_seeks(heif_outcome($data)), "\n";
}
--EXPECT--
Accepted:
  iloc version 1, construction method 0: passes the item check
  iloc version 2 (32-bit item IDs and count): passes the item check
  iloc version 0: passes the item check
  64-bit offsets, lengths and base offsets: passes the item check
  a uri item in idat (construction method 1): passes the item check
  items referencing exactly as many bytes as the file holds: passes the item check
  av01 items sharing the coded data, more than the file holds together: passes the item check
  an av01 item repeating the coded data up to the file's length: passes the item check
  an av01 item reading exactly as many bytes as the file holds: passes the item check
  av01 items reading exactly four times a 5 MiB file together: passes the item check
  av01 items reading more than four times a small file together, within 16 MiB: passes the item check
  av01 items with cdsc references, each over the same 1 MiB, within four times the file: passes the item check
  an animated AVIF whose track meta holds Exif (avifenc): passes the item check
  a track meta with Exif and XMP items: passes the item check
Refused:
  items referencing one byte more than the file holds: UnsupportedFormatException: AVIF input's items reference more data than the file holds
  one item repeating the coded data in 32 extents: UnsupportedFormatException: AVIF input's items reference more data than the file holds
  three items each pointing at the same 4096 bytes: UnsupportedFormatException: AVIF input's items reference more data than the file holds
  an av01 item reading one byte more than the file holds: UnsupportedFormatException: AVIF input's items reference more data than the file holds
  av01 items reading four times a 5 MiB file and one byte more: UnsupportedFormatException: AVIF input's items reference more data than the file holds
  av01 items with cdsc references, each over the same 1 MiB, more than four times the file: UnsupportedFormatException: AVIF input's items reference more data than the file holds
  an av01 item repeating the coded data in 32 extents: UnsupportedFormatException: AVIF input's items reference more data than the file holds
  three items without an infe each pointing at the same 4096 bytes: UnsupportedFormatException: AVIF input's items reference more data than the file holds
  a uri item and a grid item each pointing at the same 4096 bytes: UnsupportedFormatException: AVIF input's items reference more data than the file holds
  an item that one infe calls av01 and another uri, sharing 4096 bytes with a uri item: UnsupportedFormatException: AVIF input's items reference more data than the file holds
  an extent of length 0 (the rest of the file) and one byte more: UnsupportedFormatException: AVIF input's items reference more data than the file holds
  an extent past the end of the file: UnsupportedFormatException: AVIF input has a malformed HEIF structure: item extent outside the file
  an extent past the end of its idat: UnsupportedFormatException: AVIF input has a malformed HEIF structure: item extent outside the idat box
  construction method 1 without an idat: UnsupportedFormatException: AVIF input has a malformed HEIF structure: item extent outside the idat box
  construction method 2 (item offset): UnsupportedFormatException: AVIF input has a malformed HEIF structure: item construction method other than 0 or 1
  a 64-bit base offset that wraps round: UnsupportedFormatException: AVIF input has a malformed HEIF structure: item extent outside the file
  a 64-bit length of 2^64 - 1: UnsupportedFormatException: AVIF input has a malformed HEIF structure: item extent outside the file
  item extents over the HEIF item check's limit: UnsupportedFormatException: AVIF input has more than 4096 items, 16384 boxes or 65536 item extents, the HEIF item check's limits
  iloc version 3: UnsupportedFormatException: AVIF input has a malformed HEIF structure: iloc box version is above 2
  an offset size of 2: UnsupportedFormatException: AVIF input has a malformed HEIF structure: iloc field size other than 0, 4 or 8
  an index size of 4: UnsupportedFormatException: AVIF input has a malformed HEIF structure: iloc extent index
  iloc item count over its items: UnsupportedFormatException: AVIF input has a malformed HEIF structure: iloc box too small
  iloc cut short in an extent: UnsupportedFormatException: AVIF input has a malformed HEIF structure: iloc box too small
  bytes after the last iloc item: UnsupportedFormatException: AVIF input has a malformed HEIF structure: bytes after the last iloc item
  an item listed twice in iloc: UnsupportedFormatException: AVIF input has a malformed HEIF structure: iloc lists an item twice
  a second iloc box: UnsupportedFormatException: AVIF input has a malformed HEIF structure: second iloc box
  a second idat box: UnsupportedFormatException: AVIF input has a malformed HEIF structure: second idat box
  a track meta with a GIMI content ID item over 16 bytes of the file (libheif 1.21.2 aborts): UnsupportedFormatException: AVIF input contains a uri  item in a track's meta box; only Exif and XMP track metadata are accepted
  a track meta with a GIMI content ID item and no iloc (libheif 1.21.2 crashes): UnsupportedFormatException: AVIF input contains a uri  item in a track's meta box; only Exif and XMP track metadata are accepted
  a track meta with an hvc1 item: UnsupportedFormatException: AVIF input contains a hvc1 item in a track's meta box; only Exif and XMP track metadata are accepted
  a track meta with an image/jpeg mime item: UnsupportedFormatException: AVIF input contains a mime item of an image type; only AV1 items are accepted
  a track meta of version 1: UnsupportedFormatException: AVIF input has a malformed HEIF structure: track meta box version is not 0
  a track meta with two iinf boxes: UnsupportedFormatException: AVIF input has a malformed HEIF structure: second iinf box in a track meta
  a track with two meta boxes: UnsupportedFormatException: AVIF input has a malformed HEIF structure: second meta box in a track
