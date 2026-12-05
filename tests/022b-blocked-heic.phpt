--TEST--
HEIC (HEVC-compressed HEIF) is rejected even though heifload is allowed for AVIF, also when it is labelled AVIF
--EXTENSIONS--
libvips
--SKIPIF--
<?php
if (!is_file(__DIR__ . '/images/heic.heic')) die('skip heic.heic fixture missing');
// Where AVIF cannot be loaded, heifload is refused outright and the item check never runs.
require __DIR__ . '/loadable.inc';
if (!vips_test_loadable_when_enabled('avif')) die('skip avif not loadable');
--INI--
libvips.loaders=jpeg,png,gif,webp,avif,jxl
--FILE--
<?php
// libvips (8.12 to 8.19) reports heif-compression=av1 from the ftyp major brand, which the uploader
// writes; libheif decodes whatever the items are. Relabelling a HEIC's brand "avif" must not let its
// HEVC item through, by any path: fromString(), fromFile(), and the shrink-on-load re-read of
// thumbnail() and resize() (which reach the same bytes only through an Image that loaded).
$heic = file_get_contents(__DIR__ . '/images/heic.heic');
$sequence = file_get_contents(__DIR__ . '/images/heif/hevc-sequence.heif');
$path = __DIR__ . '/022b-relabelled.avif';
foreach ([
    'HEIC' => $heic,
    'HEIC labelled avif' => substr_replace($heic, 'avif', 8, 4),
    'HEIC labelled avif, every brand avif' => substr_replace($heic, 'avif' . "\0\0\0\0" . 'avifavifavif', 8, 20),
    'HEVC sequence labelled avif' => substr_replace($sequence, 'avif', 8, 4),
] as $name => $data) {
    file_put_contents($path, $data);
    foreach ([
        'fromString' => fn () => Vips\Image::fromString($data),
        'fromFile' => fn () => Vips\Image::fromFile($path),
        'thumbnail' => fn () => Vips\Image::fromString($data)->thumbnail(16),
        'resize' => fn () => Vips\Image::fromString($data)->resize(16, 12),
    ] as $how => $load) {
        try {
            $img = $load();
            echo "$name, $how: loaded as {$img->format()->name}\n";
        } catch (Vips\UnsupportedFormatException $e) {
            echo "$name, $how: ", get_class($e), ': ', $e->getMessage(), "\n";
        }
    }
}
--CLEAN--
<?php
@unlink(__DIR__ . '/022b-relabelled.avif');
--EXPECT--
HEIC, fromString: Vips\UnsupportedFormatException: AVIF input contains a hvc1 item; only AV1 items are accepted
HEIC, fromFile: Vips\UnsupportedFormatException: AVIF input contains a hvc1 item; only AV1 items are accepted
HEIC, thumbnail: Vips\UnsupportedFormatException: AVIF input contains a hvc1 item; only AV1 items are accepted
HEIC, resize: Vips\UnsupportedFormatException: AVIF input contains a hvc1 item; only AV1 items are accepted
HEIC labelled avif, fromString: Vips\UnsupportedFormatException: AVIF input contains a hvc1 item; only AV1 items are accepted
HEIC labelled avif, fromFile: Vips\UnsupportedFormatException: AVIF input contains a hvc1 item; only AV1 items are accepted
HEIC labelled avif, thumbnail: Vips\UnsupportedFormatException: AVIF input contains a hvc1 item; only AV1 items are accepted
HEIC labelled avif, resize: Vips\UnsupportedFormatException: AVIF input contains a hvc1 item; only AV1 items are accepted
HEIC labelled avif, every brand avif, fromString: Vips\UnsupportedFormatException: AVIF input contains a hvc1 item; only AV1 items are accepted
HEIC labelled avif, every brand avif, fromFile: Vips\UnsupportedFormatException: AVIF input contains a hvc1 item; only AV1 items are accepted
HEIC labelled avif, every brand avif, thumbnail: Vips\UnsupportedFormatException: AVIF input contains a hvc1 item; only AV1 items are accepted
HEIC labelled avif, every brand avif, resize: Vips\UnsupportedFormatException: AVIF input contains a hvc1 item; only AV1 items are accepted
HEVC sequence labelled avif, fromString: Vips\UnsupportedFormatException: AVIF input contains a hvc1 track; only AV1 tracks are accepted
HEVC sequence labelled avif, fromFile: Vips\UnsupportedFormatException: AVIF input contains a hvc1 track; only AV1 tracks are accepted
HEVC sequence labelled avif, thumbnail: Vips\UnsupportedFormatException: AVIF input contains a hvc1 track; only AV1 tracks are accepted
HEVC sequence labelled avif, resize: Vips\UnsupportedFormatException: AVIF input contains a hvc1 track; only AV1 tracks are accepted
