--TEST--
HEIF input reaches libheif only when every coded item and every track is AV1, whatever its brand says
--EXTENSIONS--
libvips
--SKIPIF--
<?php
// The check runs where heifload is allowed for AVIF; elsewhere HEIF input is refused outright.
require __DIR__ . '/loadable.inc';
if (!vips_test_loadable_when_enabled('avif')) die('skip avif not loadable');
--INI--
libvips.loaders=jpeg,png,gif,webp,avif,jxl
--FILE--
<?php
require __DIR__ . '/heif-build.inc';

$xmp = '<x:xmpmeta xmlns:x="adobe:ns:meta/"/>';
$exif = "\0\0\0\0MM\0\x2a\0\0\0\x08\0\0";
$thmb = fn (int $from, int $to) => heif_full('iref', 0, heif_box('thmb', pack('nnn', $from, 1, $to)));
// The XMP as one stored (uncompressed) deflate block, bare and in a zlib wrapper; built by hand, since the
// zlib extension may be absent.
$deflated = "\x01" . pack('v', strlen($xmp)) . pack('v', ~strlen($xmp) & 0xffff) . $xmp;
$zlibbed = "\x78\x01" . $deflated . hex2bin(hash('adler32', $xmp));
// The same XMP as brotli writes it (one uncompressed meta-block, brotli -c).
$brotlied = "\x0f\x12\x80" . $xmp . "\x03";
// Item 2 describes item 1: libheif hands such metadata to libvips, which reads it with the header.
$cdsc = heif_full('iref', 0, heif_box('cdsc', pack('nnn', 2, 1, 1)));
// The moov of a real HEVC image sequence (heif-enc -S), its trak, mdia, minf and stbl intact.
$sequence = file_get_contents(__DIR__ . '/images/heif/hevc-sequence.heif');
$hevc_moov = substr($sequence, 40, unpack('N', substr($sequence, 40, 4))[1]);
$anim = file_get_contents(__DIR__ . '/images/heif/avif-anim.avif');

// Accepted by the item check. Whether libheif then reads each one depends on its release (1.12 has no
// size-0 meta, and wants properties for every item), so the check's verdict is what is shown.
echo "Accepted:\n";
foreach ([
    'AV1 item' => heif_avif(),
    'meta with a 64-bit size' => heif_avif(['meta_form' => 'large']),
    'mdat with a 64-bit size' => heif_avif(['mdat_form' => 'large']),
    'last box, mdat, with size 0' => heif_avif(['mdat_form' => 'zero']),
    'last box, meta, with size 0' => heif_avif(['top' => ['ftyp', 'mdat', 'meta'], 'meta_form' => 'zero']),
    'free and uuid boxes' => heif_avif(['top' => ['ftyp', heif_box('free', 'x'), 'meta', heif_box('uuid', str_repeat("\x11", 16) . 'y'), 'mdat']]),
    'iinf version 1 (32-bit entry count)' => heif_avif(['iinf' => fn (array $e) => heif_iinf($e, 1)]),
    'infe version 3 (32-bit item ID)' => heif_avif(['iinf' => fn (array $e) => heif_iinf([heif_infe(1, 'av01', 3)])]),
    'Exif, XMP and uri items' => heif_avif(['items' => [
        [2, 'Exif', $exif, "Exif\0"],
        [3, 'mime', $xmp, "XMP\0application/rdf+xml\0"],
        [4, 'uri ', 'x', "\0urn:example\0"],
    ]]),
    'XMP item with an empty content encoding' => heif_avif(['items' => [[2, 'mime', $xmp, "XMP\0application/rdf+xml\0\0"]], 'iref' => $cdsc]),
    'AV1 item and AV1 thumbnail' => heif_avif(['items' => [[2, 'av01', '', "\0"]], 'iref' => $thmb(2, 1)]),
    'animated AV1 (avis), labelled avif' => substr_replace($anim, 'avif', 8, 4),
] as $name => $data) {
    $o = heif_outcome($data);
    echo "  $name: ", str_starts_with($o, 'UnsupportedFormatException: AVIF input') ? $o : 'passes the item check', "\n";
}
echo "  and the built AVIF loads: ", heif_outcome(heif_avif()), "\n";

echo "Refused, item types:\n";
foreach (['hvc1', 'jpeg', 'j2k1', 'unci', 'avc1', 'vvc1', 'evc1', 'mski', 'lhv1', 'tili', 'zzzz', "\0\0\0\0", "\xff\x01ab"] as $type) {
    $label = preg_match('/^[\x20-\x7e]{4}$/', $type) ? $type : '0x' . bin2hex($type);
    echo "  only a $label item: ", heif_outcome(heif_avif(['primary' => $type])), "\n";
}
foreach ([
    'AV1 item and hvc1 thumbnail' => heif_avif(['items' => [[2, 'hvc1', '', "\0"]], 'iref' => $thmb(2, 1)]),
    'AV1 item and a hidden jpeg item' => heif_avif(['items' => [[2, 'jpeg', '', "\0"]]]),
    'AV1 item and an unknown item' => heif_avif(['items' => [[2, 'abcd', '', "\0"]]]),
    'AV1 item and an image/jpeg mime item' => heif_avif(['items' => [[2, 'mime', '', "\0image/jpeg\0"]]]),
    'AV1 item and an IMAGE/PNG mime item' => heif_avif(['items' => [[2, 'mime', '', "\0IMAGE/PNG\0"]]]),
    'mime item, content type unterminated' => heif_avif(['items' => [[2, 'mime', '', "\0image/jpegX"]]]),
    'mime item without a content type' => heif_avif(['items' => [[2, 'mime', '', "\0"]]]),
    'mime item, name unterminated' => heif_avif(['items' => [[2, 'mime', '', "XMP"]]]),
    // libheif inflates a mime item's content while libvips reads the header, before any limit applies.
    'XMP item, deflate encoding' => heif_avif(['items' => [[2, 'mime', $deflated, "XMP\0application/rdf+xml\0deflate\0"]], 'iref' => $cdsc]),
    'XMP item, compress_zlib encoding' => heif_avif(['items' => [[2, 'mime', $zlibbed, "XMP\0application/rdf+xml\0compress_zlib\0"]], 'iref' => $cdsc]),
    'XMP item, br encoding' => heif_avif(['items' => [[2, 'mime', $brotlied, "XMP\0application/rdf+xml\0br\0"]], 'iref' => $cdsc]),
    'XMP item, identity encoding' => heif_avif(['items' => [[2, 'mime', $xmp, "XMP\0application/rdf+xml\0identity\0"]], 'iref' => $cdsc]),
    // libheif drops the last byte of a string the box ends: "brX" reads as "br".
    'XMP item, encoding unterminated at the end of the box' => heif_avif(['items' => [[2, 'mime', $brotlied, "XMP\0application/rdf+xml\0brX"]], 'iref' => $cdsc]),
    'only a mime image/jpeg item' => heif_avif(['primary' => 'mime', 'items' => [], 'iinf' => fn () => heif_iinf([heif_infe(1, 'mime', 2, "\0image/jpeg\0")])]),
    'AV1 item and a moov with an hvc1 sample entry' => heif_avif(['top' => ['ftyp', 'meta', heif_moov(['hvc1']), 'mdat']]),
    'AV1 item and a moov with av01 and hvc1 sample entries' => heif_avif(['top' => ['ftyp', 'meta', heif_moov(['av01', 'hvc1']), 'mdat']]),
    'AV1 item and the moov of a HEVC sequence' => heif_avif(['top' => ['ftyp', 'meta', $hevc_moov, 'mdat'], 'compat' => ['mif1', 'avif', 'msf1', 'isom']]),
] as $name => $data) {
    echo "  $name: ", heif_outcome($data), "\n";
}

echo "Refused, structure:\n";
$valid = heif_avif();
$meta_at = unpack('N', substr($valid, 0, 4))[1];
$meta = substr($valid, $meta_at, unpack('N', substr($valid, $meta_at, 4))[1]);
foreach ([
    'ftyp not first (not HEIF to libvips either)' => heif_box('free', '') . $valid,
    'no meta and no moov' => heif_box('ftyp', "avif\0\0\0\0mif1avif") . heif_box('mdat', 'xxxx'),
    'second meta' => heif_avif(['top' => ['ftyp', 'meta', 'mdat', $meta]]),
    'second meta, hvc1' => heif_avif(['top' => ['ftyp', 'meta', 'mdat', str_replace('av01', 'hvc1', $meta)]]),
    'second moov' => heif_avif(['top' => ['ftyp', 'meta', heif_moov(['av01']), heif_moov(['av01']), 'mdat']]),
    'second iinf' => heif_avif(['meta_extra' => heif_iinf([heif_infe(1, 'av01')])]),
    'second iinf, hvc1' => heif_avif(['meta_extra' => heif_iinf([heif_infe(1, 'hvc1')])]),
    'mini box' => heif_box('ftyp', "mif3avif") . heif_box('mini', str_repeat("\0", 16)),
    'mini box after the meta' => heif_avif(['top' => ['ftyp', 'meta', heif_box('mini', ''), 'mdat']]),
    'meta version 1' => heif_avif(['top' => ['ftyp', substr_replace($meta, "\x01", 8, 1), 'mdat']]),
    'iinf entry count 2, one infe' => heif_avif(['iinf' => fn (array $e) => heif_iinf($e, 0, 2)]),
    'iinf entry count 1, two infe (the second hvc1)' => heif_avif(['iinf' => fn (array $e) => heif_iinf([...$e, heif_infe(2, 'hvc1')], 0, 1)]),
    'iinf entry count 1, two infe (both av01)' => heif_avif(['iinf' => fn (array $e) => heif_iinf([...$e, heif_infe(2, 'av01')], 0, 1)]),
    'iinf entry count 0, one infe' => heif_avif(['iinf' => fn (array $e) => heif_iinf($e, 0, 0)]),
    'iinf with a free box' => heif_avif(['iinf' => fn (array $e) => heif_iinf([...$e, heif_box('free', '')], 0, 2)]),
    'iinf entry count over the limit' => heif_avif(['iinf' => fn (array $e) => heif_iinf(array_map(fn ($i) => heif_infe($i, 'av01'), range(1, 4097)), 1)]),
    'infe version 0' => heif_avif(['iinf' => fn () => heif_iinf([heif_infe(1, 'av01', 0)])]),
    'infe version 1' => heif_avif(['iinf' => fn () => heif_iinf([heif_infe(1, 'av01', 1)])]),
    'infe version 4' => heif_avif(['iinf' => fn () => heif_iinf([heif_full('infe', 4, pack('NnN', 1, 0, 0) . 'av01' . "\0")])]),
    'infe cut short before its item type' => heif_avif(['iinf' => fn () => heif_iinf([heif_full('infe', 2, pack('nn', 1, 0) . 'av')])]),
    'stsd version 1' => heif_avif(['top' => ['ftyp', 'meta', heif_moov(['av01'], 1), 'mdat']]),
    'stsd entry count 2, one entry' => heif_avif(['top' => ['ftyp', 'meta', heif_moov(['av01'], 0, 2), 'mdat']]),
    'stsd entry count 1, two entries (the second hvc1)' => heif_avif(['top' => ['ftyp', 'meta', heif_moov(['av01', 'hvc1'], 0, 1), 'mdat']]),
    '64-bit size under 16' => heif_avif(['top' => ['ftyp', heif_box('free', '', 'large', 8), 'meta', 'mdat']]),
    '64-bit size 0' => heif_avif(['top' => ['ftyp', heif_box('free', '', 'large', 0), 'meta', 'mdat']]),
    '64-bit size past the end' => heif_avif(['mdat_form' => 'large', 'top' => ['ftyp', 'meta', 'mdat', heif_box('free', '', 'large', 1 << 40)]]),
    '64-bit size 2^64 - 1' => heif_avif(['top' => ['ftyp', 'meta', 'mdat', heif_box('free', '', 'large', -1)]]),
    'size 0 inside the meta' => heif_avif(['meta_extra' => heif_box('free', '', 'zero')]),
    'size 0 before the meta (the meta is inside it)' => heif_box('ftyp', "avif\0\0\0\0mif1avif") . heif_box('free', '', 'zero') . $meta,
    'size 4' => heif_avif(['top' => ['ftyp', 'meta', 'mdat', heif_box('free', '', '', 4)]]),
    'uuid box under 24 bytes' => heif_avif(['top' => ['ftyp', 'meta', 'mdat', heif_box('uuid', 'short')]]),
    'child past the end of its meta' => heif_avif(['meta_extra' => heif_box('free', '', '', 1000)]),
    'last box truncated' => substr($valid, 0, -1),
    'three bytes after the last box' => $valid . "\0\0\0",
    'meta cut short' => substr($valid, 0, $meta_at + 20),
] as $name => $data) {
    echo "  $name: ", heif_outcome($data), "\n";
}
--EXPECT--
Accepted:
  AV1 item: passes the item check
  meta with a 64-bit size: passes the item check
  mdat with a 64-bit size: passes the item check
  last box, mdat, with size 0: passes the item check
  last box, meta, with size 0: passes the item check
  free and uuid boxes: passes the item check
  iinf version 1 (32-bit entry count): passes the item check
  infe version 3 (32-bit item ID): passes the item check
  Exif, XMP and uri items: passes the item check
  XMP item with an empty content encoding: passes the item check
  AV1 item and AV1 thumbnail: passes the item check
  animated AV1 (avis), labelled avif: passes the item check
  and the built AVIF loads: loaded 64x48 Avif
Refused, item types:
  only a hvc1 item: UnsupportedFormatException: AVIF input contains a hvc1 item; only AV1 items are accepted
  only a jpeg item: UnsupportedFormatException: AVIF input contains a jpeg item; only AV1 items are accepted
  only a j2k1 item: UnsupportedFormatException: AVIF input contains a j2k1 item; only AV1 items are accepted
  only a unci item: UnsupportedFormatException: AVIF input contains a unci item; only AV1 items are accepted
  only a avc1 item: UnsupportedFormatException: AVIF input contains a avc1 item; only AV1 items are accepted
  only a vvc1 item: UnsupportedFormatException: AVIF input contains a vvc1 item; only AV1 items are accepted
  only a evc1 item: UnsupportedFormatException: AVIF input contains a evc1 item; only AV1 items are accepted
  only a mski item: UnsupportedFormatException: AVIF input contains a mski item; only AV1 items are accepted
  only a lhv1 item: UnsupportedFormatException: AVIF input contains a lhv1 item; only AV1 items are accepted
  only a tili item: UnsupportedFormatException: AVIF input contains a tili item; only AV1 items are accepted
  only a zzzz item: UnsupportedFormatException: AVIF input contains a zzzz item; only AV1 items are accepted
  only a 0x00000000 item: UnsupportedFormatException: AVIF input contains a 0x00000000 item; only AV1 items are accepted
  only a 0xff016162 item: UnsupportedFormatException: AVIF input contains a 0xff016162 item; only AV1 items are accepted
  AV1 item and hvc1 thumbnail: UnsupportedFormatException: AVIF input contains a hvc1 item; only AV1 items are accepted
  AV1 item and a hidden jpeg item: UnsupportedFormatException: AVIF input contains a jpeg item; only AV1 items are accepted
  AV1 item and an unknown item: UnsupportedFormatException: AVIF input contains a abcd item; only AV1 items are accepted
  AV1 item and an image/jpeg mime item: UnsupportedFormatException: AVIF input contains a mime item of an image type; only AV1 items are accepted
  AV1 item and an IMAGE/PNG mime item: UnsupportedFormatException: AVIF input contains a mime item of an image type; only AV1 items are accepted
  mime item, content type unterminated: UnsupportedFormatException: AVIF input has a malformed HEIF structure: mime item content type not terminated
  mime item without a content type: UnsupportedFormatException: AVIF input has a malformed HEIF structure: mime item content type not terminated
  mime item, name unterminated: UnsupportedFormatException: AVIF input has a malformed HEIF structure: mime item name not terminated
  XMP item, deflate encoding: UnsupportedFormatException: AVIF input contains a compressed mime item; only uncompressed metadata items are accepted
  XMP item, compress_zlib encoding: UnsupportedFormatException: AVIF input contains a compressed mime item; only uncompressed metadata items are accepted
  XMP item, br encoding: UnsupportedFormatException: AVIF input contains a compressed mime item; only uncompressed metadata items are accepted
  XMP item, identity encoding: UnsupportedFormatException: AVIF input contains a compressed mime item; only uncompressed metadata items are accepted
  XMP item, encoding unterminated at the end of the box: UnsupportedFormatException: AVIF input contains a compressed mime item; only uncompressed metadata items are accepted
  only a mime image/jpeg item: UnsupportedFormatException: AVIF input contains a mime item of an image type; only AV1 items are accepted
  AV1 item and a moov with an hvc1 sample entry: UnsupportedFormatException: AVIF input contains a hvc1 track; only AV1 tracks are accepted
  AV1 item and a moov with av01 and hvc1 sample entries: UnsupportedFormatException: AVIF input contains a hvc1 track; only AV1 tracks are accepted
  AV1 item and the moov of a HEVC sequence: UnsupportedFormatException: AVIF input contains a hvc1 track; only AV1 tracks are accepted
Refused, structure:
  ftyp not first (not HEIF to libvips either): UnsupportedFormatException: No allowed loader recognises this data
  no meta and no moov: UnsupportedFormatException: AVIF input contains no AV1 image
  second meta: UnsupportedFormatException: AVIF input has a malformed HEIF structure: second meta box
  second meta, hvc1: UnsupportedFormatException: AVIF input has a malformed HEIF structure: second meta box
  second moov: UnsupportedFormatException: AVIF input has a malformed HEIF structure: second moov box
  second iinf: UnsupportedFormatException: AVIF input has a malformed HEIF structure: second iinf box
  second iinf, hvc1: UnsupportedFormatException: AVIF input has a malformed HEIF structure: second iinf box
  mini box: UnsupportedFormatException: AVIF input uses the compact HEIF structure (a mini box), which is not accepted
  mini box after the meta: UnsupportedFormatException: AVIF input uses the compact HEIF structure (a mini box), which is not accepted
  meta version 1: UnsupportedFormatException: AVIF input has a malformed HEIF structure: meta box version is not 0
  iinf entry count 2, one infe: UnsupportedFormatException: AVIF input has a malformed HEIF structure: iinf entry count differs from its infe boxes
  iinf entry count 1, two infe (the second hvc1): UnsupportedFormatException: AVIF input has a malformed HEIF structure: iinf entry count differs from its infe boxes
  iinf entry count 1, two infe (both av01): UnsupportedFormatException: AVIF input has a malformed HEIF structure: iinf entry count differs from its infe boxes
  iinf entry count 0, one infe: UnsupportedFormatException: AVIF input has a malformed HEIF structure: iinf entry count differs from its infe boxes
  iinf with a free box: UnsupportedFormatException: AVIF input has a malformed HEIF structure: iinf box holds a box other than infe
  iinf entry count over the limit: UnsupportedFormatException: AVIF input has more than 4096 items, 16384 boxes or 65536 item extents, the HEIF item check's limits
  infe version 0: UnsupportedFormatException: AVIF input contains an item info entry of version 0; only versions 2 and 3 are accepted
  infe version 1: UnsupportedFormatException: AVIF input contains an item info entry of version 1; only versions 2 and 3 are accepted
  infe version 4: UnsupportedFormatException: AVIF input contains an item info entry of version 4; only versions 2 and 3 are accepted
  infe cut short before its item type: UnsupportedFormatException: AVIF input has a malformed HEIF structure: infe box too small
  stsd version 1: UnsupportedFormatException: AVIF input has a malformed HEIF structure: stsd box version is not 0
  stsd entry count 2, one entry: UnsupportedFormatException: AVIF input has a malformed HEIF structure: stsd entry count differs from its sample entries
  stsd entry count 1, two entries (the second hvc1): UnsupportedFormatException: AVIF input has a malformed HEIF structure: stsd entry count differs from its sample entries
  64-bit size under 16: UnsupportedFormatException: AVIF input has a malformed HEIF structure: box smaller than its header
  64-bit size 0: UnsupportedFormatException: AVIF input has a malformed HEIF structure: box smaller than its header
  64-bit size past the end: UnsupportedFormatException: AVIF input has a malformed HEIF structure: box larger than what holds it
  64-bit size 2^64 - 1: UnsupportedFormatException: AVIF input has a malformed HEIF structure: box larger than what holds it
  size 0 inside the meta: UnsupportedFormatException: AVIF input has a malformed HEIF structure: box of size 0 inside another box
  size 0 before the meta (the meta is inside it): UnsupportedFormatException: AVIF input contains no AV1 image
  size 4: UnsupportedFormatException: AVIF input has a malformed HEIF structure: box smaller than its header
  uuid box under 24 bytes: UnsupportedFormatException: AVIF input has a malformed HEIF structure: box smaller than its header
  child past the end of its meta: UnsupportedFormatException: AVIF input has a malformed HEIF structure: box larger than what holds it
  last box truncated: UnsupportedFormatException: AVIF input has a malformed HEIF structure: item extent outside the file
  three bytes after the last box: UnsupportedFormatException: AVIF input has a malformed HEIF structure: truncated box header
  meta cut short: UnsupportedFormatException: AVIF input has a malformed HEIF structure: box larger than what holds it
