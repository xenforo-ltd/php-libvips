--TEST--
No prefix of an AVIF or of a relabelled HEIC loads a non-AV1 item: each is refused, or loads as the whole file does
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

// Runs of equal outcomes over every prefix length, as "first-last: outcome". The item check's verdicts
// are shown as they are; a prefix that ends after the meta, its item data cut off, is refused for an
// item extent outside the file. Past the check, libvips may load a file's header lazily or refuse it,
// depending on the release, so either is reported as "libvips: as the whole file, or refused". Any
// other load fails.
function prefixes(string $data): void
{
    $whole = heif_outcome($data);
    $runs = [];
    for ($n = 0; $n <= strlen($data); $n++) {
        $o = heif_outcome(substr($data, 0, $n));
        if (str_starts_with($o, 'UnsupportedFormatException: AVIF input')) {
            $o = substr($o, strlen('UnsupportedFormatException: '));
        } elseif ($n < 8) {
            $o = 'not HEIF: ' . $o;
        } elseif ($o === $whole || !str_starts_with($o, 'loaded')) {
            $o = 'libvips: as the whole file, or refused';
        } else {
            $o = "LOADED DIFFERENTLY: $o";
        }
        if ($runs && end($runs)[2] === $o) {
            $runs[array_key_last($runs)][1] = $n;
        } else {
            $runs[] = [$n, $n, $o];
        }
    }
    echo "  whole file: $whole\n";
    foreach ($runs as [$first, $last, $o]) {
        echo "  $first-$last: $o\n";
    }
}

$heic = file_get_contents(__DIR__ . '/images/heic.heic');
foreach ([
    'built AVIF' => heif_avif(),
    'quad.avif' => file_get_contents(__DIR__ . '/images/quad.avif'),
    'heif/avif-thumbnail.avif' => file_get_contents(__DIR__ . '/images/heif/avif-thumbnail.avif'),
    'heic.heic labelled avif' => substr_replace($heic, 'avif', 8, 4),
] as $name => $data) {
    echo "$name:\n";
    prefixes($data);
}
--EXPECT--
built AVIF:
  whole file: loaded 64x48 Avif
  0-7: not HEIF: UnsupportedFormatException: No allowed loader recognises this data
  8-27: AVIF input has a malformed HEIF structure: box larger than what holds it
  28-28: AVIF input contains no AV1 image
  29-35: AVIF input has a malformed HEIF structure: truncated box header
  36-237: AVIF input has a malformed HEIF structure: box larger than what holds it
  238-307: AVIF input has a malformed HEIF structure: item extent outside the file
  308-308: libvips: as the whole file, or refused
quad.avif:
  whole file: loaded 64x48 Avif
  0-7: not HEIF: UnsupportedFormatException: No allowed loader recognises this data
  8-27: AVIF input has a malformed HEIF structure: box larger than what holds it
  28-28: AVIF input contains no AV1 image
  29-35: AVIF input has a malformed HEIF structure: truncated box header
  36-261: AVIF input has a malformed HEIF structure: box larger than what holds it
  262-331: AVIF input has a malformed HEIF structure: item extent outside the file
  332-332: libvips: as the whole file, or refused
heif/avif-thumbnail.avif:
  whole file: loaded 64x48 Avif
  0-7: not HEIF: UnsupportedFormatException: No allowed loader recognises this data
  8-27: AVIF input has a malformed HEIF structure: box larger than what holds it
  28-28: AVIF input contains no AV1 image
  29-35: AVIF input has a malformed HEIF structure: truncated box header
  36-406: AVIF input has a malformed HEIF structure: box larger than what holds it
  407-670: AVIF input has a malformed HEIF structure: item extent outside the file
  671-671: libvips: as the whole file, or refused
heic.heic labelled avif:
  whole file: UnsupportedFormatException: AVIF input contains a hvc1 item; only AV1 items are accepted
  0-7: not HEIF: UnsupportedFormatException: No allowed loader recognises this data
  8-27: AVIF input has a malformed HEIF structure: box larger than what holds it
  28-28: AVIF input contains no AV1 image
  29-35: AVIF input has a malformed HEIF structure: truncated box header
  36-388: AVIF input has a malformed HEIF structure: box larger than what holds it
  389-566: AVIF input contains a hvc1 item; only AV1 items are accepted
