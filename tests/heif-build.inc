<?php
/* Builds HEIF files box by box for the HEIF item pre-check tests (103e to 103h). */

/* A box: $form '' is the usual 32-bit size, 'large' the 64-bit largesize (size field 1), 'zero' size 0
 * (to the end of the file). $size overrides the size written, for broken boxes. */
function heif_box(string $type, string $body, string $form = '', ?int $size = null): string
{
    if ($form === 'large') {
        return pack('N', 1) . $type . pack('J', $size ?? 16 + strlen($body)) . $body;
    }
    if ($form === 'zero') {
        return pack('N', 0) . $type . $body;
    }
    return pack('N', $size ?? 8 + strlen($body)) . $type . $body;
}

function heif_full(string $type, int $version, string $body, string $form = ''): string
{
    return heif_box($type, pack('N', $version << 24) . $body, $form);
}

/* An item info entry. $tail follows item_type: the item name and, for a mime item, its content type. */
function heif_infe(int $id, string $type, int $version = 2, string $tail = "\0"): string
{
    $item_id = $version === 3 ? pack('N', $id) : pack('n', $id);
    if ($version < 2) {
        // Versions 0 and 1 have no item_type: name, content type and content encoding follow.
        return heif_full('infe', $version, pack('n', $id) . pack('n', 0) . "\0application/octet-stream\0\0");
    }
    return heif_full('infe', $version, $item_id . pack('n', 0) . $type . $tail);
}

function heif_iinf(array $entries, int $version = 0, ?int $count = null): string
{
    $count ??= count($entries);
    return heif_full('iinf', $version, ($version === 0 ? pack('n', $count) : pack('N', $count)) . implode('', $entries));
}

/* The AV1 configuration and coded data of tests/images/quad.avif (64x48), read from its boxes. */
function heif_quad_parts(): array
{
    $d = file_get_contents(__DIR__ . '/images/quad.avif');
    $av1c = substr($d, strpos($d, 'av1C') - 4, 12);
    $mdat = strpos($d, 'mdat') - 4;
    return [$av1c, substr($d, $mdat + 8, unpack('N', substr($d, $mdat, 4))[1] - 8)];
}

/*
 * A loadable 64x48 AVIF from quad.avif's AV1 data, with these options:
 * - brand: the ftyp major brand ('avif'); compat: its compatible brands.
 * - items: more items after the primary av01 item 1, each [id, type, data, tail]; each gets its data
 *   in the mdat. primary: the type of item 1 ('av01').
 * - iinf: a callable(array $entries) that returns the iinf box, to break it.
 * - iloc: a callable(array $placed) that returns the iloc box, where $placed lists [id, offset, length]
 *   for each item's data in the mdat. Its size must not depend on the offsets (one trial build places
 *   the mdat).
 * - meta_extra: boxes appended inside the meta; iref: the iref box ('' for none).
 * - top: the order of the top-level boxes: 'ftyp', 'meta' and 'mdat', and literal boxes.
 * - meta_form, mdat_form: '', 'large' or 'zero' (see heif_box()).
 */
function heif_avif(array $o = []): string
{
    [$av1c, $coded] = heif_quad_parts();
    $items = array_merge([[1, $o['primary'] ?? 'av01', $coded, "\0"]], $o['items'] ?? []);
    $ftyp = heif_box('ftyp', ($o['brand'] ?? 'avif') . "\0\0\0\0" . implode('', $o['compat'] ?? ['mif1', 'avif', 'miaf']));
    $top = $o['top'] ?? ['ftyp', 'meta', 'mdat'];
    $mdat_header = ($o['mdat_form'] ?? '') === 'large' ? 16 : 8;

    $meta = function (int $data_at) use ($o, $items, $av1c): string {
        $iloc = '';
        $placed = [];
        $entries = [];
        $at = $data_at;
        foreach ($items as [$id, $type, $data, $tail]) {
            $iloc .= pack('nnnNN', $id, 0, 1, $at, strlen($data));
            $placed[] = [$id, $at, strlen($data)];
            $at += strlen($data);
            $entries[] = heif_infe($id, $type, 2, $tail);
        }
        $iloc = isset($o['iloc']) ? $o['iloc']($placed) : heif_full('iloc', 0, "\x44\x00" . pack('n', count($items)) . $iloc);
        $ipco = heif_box('ipco', heif_full('ispe', 0, pack('NN', 64, 48)) . $av1c
            . heif_full('pixi', 0, "\x03\x08\x08\x08"));
        return heif_full('meta', 0,
            heif_full('hdlr', 0, "\0\0\0\0pict" . str_repeat("\0", 13))
            . heif_full('pitm', 0, pack('n', 1))
            . $iloc
            . (isset($o['iinf']) ? $o['iinf']($entries) : heif_iinf($entries))
            . ($o['iref'] ?? '')
            . heif_box('iprp', $ipco . heif_full('ipma', 0, pack('NnC', 1, 1, 3) . "\x81\x82\x83"))
            . ($o['meta_extra'] ?? ''),
            $o['meta_form'] ?? '');
    };
    $data = implode('', array_map(fn ($item) => $item[2], $items));
    $build = function (int $data_at) use ($top, $ftyp, $meta, $data, $o): string {
        $out = '';
        foreach ($top as $part) {
            $out .= match ($part) {
                'ftyp' => $ftyp,
                'meta' => $meta($data_at),
                'mdat' => heif_box('mdat', $data, $o['mdat_form'] ?? ''),
                default => $part,
            };
        }
        return $out;
    };
    // The meta box has the same size wherever the data is, so one trial build places the mdat.
    $trial = $build(0);
    $mdat_at = 0;
    foreach ($top as $part) {
        if ($part === 'mdat') {
            break;
        }
        $mdat_at += strlen(match ($part) { 'ftyp' => $ftyp, 'meta' => $meta(0), default => $part });
    }
    return $build($mdat_at + $mdat_header);
}

/*
 * An iloc box. $items lists [id, extents, method, base_offset], extents being [offset, length] pairs;
 * $sizes is [offset_size, length_size, base_offset_size, index_size] (index_size is written as given,
 * with no index fields, so a non-zero one describes the box falsely); $count overrides the item count.
 */
function heif_iloc(array $items, int $version = 1, array $sizes = [4, 4, 0, 0], ?int $count = null): string
{
    [$os, $ls, $bs, $is] = $sizes;
    $field = fn (int $size, int $v) => match ($size) { 0 => '', 4 => pack('N', $v), 8 => pack('J', $v), default => str_repeat("\0", $size) };
    $body = pack('n', $os << 12 | $ls << 8 | $bs << 4 | $is) . ($version < 2 ? pack('n', $count ?? count($items)) : pack('N', $count ?? count($items)));
    foreach ($items as $item) {
        [$id, $extents] = $item;
        $body .= ($version < 2 ? pack('n', $id) : pack('N', $id)) . ($version >= 1 ? pack('n', $item[2] ?? 0) : '')
            . pack('n', 0) . $field($bs, $item[3] ?? 0) . pack('n', count($extents));
        foreach ($extents as [$off, $len]) {
            $body .= $field($os, $off) . $field($ls, $len);
        }
    }
    return heif_full('iloc', $version, $body);
}

/* A moov box with one track whose sample descriptions are $entries (sample entry types); $trak_extra
 * is appended inside the trak (a track's own meta box, say). */
function heif_moov(array $entries, int $stsd_version = 0, ?int $count = null, string $trak_extra = ''): string
{
    $sample = fn (string $type) => heif_box($type, str_repeat("\0", 6) . pack('n', 1) . str_repeat("\0", 70));
    $stsd = heif_full('stsd', $stsd_version, pack('N', $count ?? count($entries)) . implode('', array_map($sample, $entries)));
    return heif_box('moov', heif_full('mvhd', 0, str_repeat("\0", 96))
        . heif_box('trak', heif_box('mdia', heif_box('minf', heif_box('stbl', $stsd))) . $trak_extra));
}

/*
 * $data (an animated AVIF: ftyp, meta, moov, mdat) with the meta box inside its first trak replaced by
 * $meta: the moov and trak sizes, the top-level iloc's offsets (version 0 or 1, 32-bit fields, no base
 * offset) and the track's stco chunk offsets past the meta move with it.
 */
function heif_replace_trak_meta(string $data, string $meta): string
{
    $u32 = fn (int $at) => unpack('N', $data, $at)[1];
    $add = function (int $at, int $by) use (&$data, $u32): void {
        $data = substr_replace($data, pack('N', $u32($at) + $by), $at, 4);
    };
    $moov = strpos($data, 'moov') - 4;
    $trak = strpos($data, 'trak', $moov) - 4;
    $at = strpos($data, 'meta', $trak) - 4;
    $size = $u32($at);
    $by = strlen($meta) - $size;
    $iloc = strpos($data, 'iloc') - 4;
    if ($iloc > $moov || $data[$iloc + 8] > "\1" || substr($data, $iloc + 12, 2) !== "\x44\x00") {
        throw new UnexpectedValueException('unexpected top-level iloc');
    }
    for ([$i, $e] = [0, $iloc + 16]; $i < unpack('n', $data, $iloc + 14)[1]; $i++) {
        $e += $data[$iloc + 8] === "\1" ? 6 : 4;
        $n = unpack('n', $data, $e)[1];
        for ($e += 2; $n-- > 0; $e += 8) {
            if ($u32($e) > $at) {
                $add($e, $by);
            }
        }
    }
    $stco = strpos($data, 'stco', $trak) - 4;
    for ($i = 0; $i < $u32($stco + 12); $i++) {
        if ($u32($stco + 16 + 4 * $i) > $at) {
            $add($stco + 16 + 4 * $i, $by);
        }
    }
    $add($moov, $by);
    $add($trak, $by);
    return substr_replace($data, $meta, $at, $size);
}

/* "loaded WxH Format" or the exception's class and message. */
function heif_outcome(string $data): string
{
    try {
        $img = \Vips\Image::fromString($data);
        return "loaded {$img->width()}x{$img->height()} " . $img->format()->name;
    } catch (\Throwable $e) {
        return substr(strrchr('\\' . get_class($e), '\\'), 1) . ': ' . $e->getMessage();
    }
}
