#include <stdlib.h>
#include <string.h>

#include "heif_check.h"

/*
 * Reads the boxes of an ISO-BMFF (HEIF) file the way libheif 1.23 does, and refuses it unless every
 * item it could decode is AV1. libheif finds the boxes that matter by their headers alone: the
 * top-level ftyp, meta, moov and mini (libheif/file_layout.cc, FileLayout::read()); meta's iinf, and
 * iinf's infe boxes (file.cc, HeifFile::parse_heif_images()); a track's sample descriptions through
 * moov, trak, mdia, minf, stbl and stsd (sequences/track.cc, Track::Track()). Every box is a size and a
 * type (box.cc, BoxHeader::parse_header()); libheif skips a box's whole declared size whatever its
 * content (Box::read() parses it inside a range of that size, then skips to its end), so siblings are
 * found from the headers alone, and this walk finds the same ones.
 *
 * Where libheif tolerates something, this walk refuses it rather than guess which box libheif picks:
 * libheif keeps the last of two top-level meta (or moov) boxes but the first of two iinf boxes, reads
 * only as many infe boxes as iinf's entry count says, and stops at the first top-level box that runs
 * past the end of the input. So: ftyp first; every box inside its parent and the input, the boxes of a
 * parent filling it exactly; size 0 (to the end of the file) only at the top level, as ISO/IEC 14496-12
 * allows; one meta, one moov, one iinf in the meta; iinf and stsd entry counts equal to the boxes found.
 *
 * Item types (infe item_type; libheif makes an image of each in ImageItem::alloc_for_infe_box(),
 * image-items/image_item.cc):
 *   av01                     coded with AV1, the one codec allowed.
 *   grid, iden, iovl, tmap   derived images: no codec of their own; their inputs are items, checked too.
 *   Exif, uri                metadata: libheif decodes no image from them.
 *   mime                     metadata (XMP, application/rdf+xml), except that libheif decodes a mime
 *                            item of content type image/jpeg as a JPEG image: any image/ type is refused;
 *                            and it inflates one with a content encoding: only uncompressed ones pass.
 * Everything else is refused, known codecs (hvc1, avc1, jpeg, j2k1, unci, vvc1, evc1, lhv1, mski, tili)
 * and unknown types alike: a later libheif may decode a type this one skips. Every item is checked, not
 * only the primary one: libvips can decode thumbnails, alpha and depth auxiliaries are items too.
 *
 * Tracks: every sample entry of every track's stsd must be av01. libheif 1.23 reads image sequences
 * from the moov box only (no fragments). It also reads a trak's own meta box, for a content ID, not an
 * image: only Exif and XMP items may be there (php_vips_heif_track_meta()).
 *
 * Item data: the meta's iloc must reference no more data than the input holds, counting the items
 * libheif reads with the header together and each av01 item on its own, and no more than four times
 * the input (or 16 MiB) in all (php_vips_heif_iloc()).
 */

/* The least the bound on all items' item data together allows (php_vips_heif_iloc()). */
#define PHP_VIPS_HEIF_ALL_FLOOR ((uint64_t)16 << 20)

#define PHP_VIPS_FOURCC(a, b, c, d)                                                                          \
	((uint32_t)(a) << 24 | (uint32_t)(b) << 16 | (uint32_t)(c) << 8 | (uint32_t)(d))

enum {
	PHP_VIPS_BOX_FTYP = PHP_VIPS_FOURCC('f', 't', 'y', 'p'),
	PHP_VIPS_BOX_META = PHP_VIPS_FOURCC('m', 'e', 't', 'a'),
	PHP_VIPS_BOX_MOOV = PHP_VIPS_FOURCC('m', 'o', 'o', 'v'),
	PHP_VIPS_BOX_MINI = PHP_VIPS_FOURCC('m', 'i', 'n', 'i'),
	PHP_VIPS_BOX_UUID = PHP_VIPS_FOURCC('u', 'u', 'i', 'd'),
	PHP_VIPS_BOX_IINF = PHP_VIPS_FOURCC('i', 'i', 'n', 'f'),
	PHP_VIPS_BOX_INFE = PHP_VIPS_FOURCC('i', 'n', 'f', 'e'),
	PHP_VIPS_BOX_ILOC = PHP_VIPS_FOURCC('i', 'l', 'o', 'c'),
	PHP_VIPS_BOX_IDAT = PHP_VIPS_FOURCC('i', 'd', 'a', 't'),
	PHP_VIPS_BOX_TRAK = PHP_VIPS_FOURCC('t', 'r', 'a', 'k'),
	PHP_VIPS_BOX_MDIA = PHP_VIPS_FOURCC('m', 'd', 'i', 'a'),
	PHP_VIPS_BOX_MINF = PHP_VIPS_FOURCC('m', 'i', 'n', 'f'),
	PHP_VIPS_BOX_STBL = PHP_VIPS_FOURCC('s', 't', 'b', 'l'),
	PHP_VIPS_BOX_STSD = PHP_VIPS_FOURCC('s', 't', 's', 'd'),
	PHP_VIPS_ITEM_AV01 = PHP_VIPS_FOURCC('a', 'v', '0', '1'),
	PHP_VIPS_ITEM_GRID = PHP_VIPS_FOURCC('g', 'r', 'i', 'd'),
	PHP_VIPS_ITEM_IDEN = PHP_VIPS_FOURCC('i', 'd', 'e', 'n'),
	PHP_VIPS_ITEM_IOVL = PHP_VIPS_FOURCC('i', 'o', 'v', 'l'),
	PHP_VIPS_ITEM_TMAP = PHP_VIPS_FOURCC('t', 'm', 'a', 'p'),
	PHP_VIPS_ITEM_EXIF = PHP_VIPS_FOURCC('E', 'x', 'i', 'f'),
	PHP_VIPS_ITEM_MIME = PHP_VIPS_FOURCC('m', 'i', 'm', 'e'),
	PHP_VIPS_ITEM_URI = PHP_VIPS_FOURCC('u', 'r', 'i', ' '),
};

typedef struct {
	const unsigned char *p;
	uint64_t len;
	uint32_t boxes; /* box headers read */
	uint32_t av1;	/* av01 items and sample entries */
	uint64_t *infe; /* each infe's item ID << 1, | 1 unless the item is av01; sorted after the iinf */
	uint32_t infes;
	bool track_meta; /* walking the iinf of a track's own meta box */
	php_vips_heif_result *out;
} php_vips_heif_walk;

typedef struct {
	uint64_t start; /* the first byte after the header */
	uint64_t end;	/* the first byte after the box */
	uint32_t type;
} php_vips_heif_box;

typedef bool (*php_vips_heif_check_fn)(php_vips_heif_walk *w, const php_vips_heif_box *b);

static uint32_t php_vips_be16(const unsigned char *p)
{
	return (uint32_t)p[0] << 8 | (uint32_t)p[1];
}

static uint32_t php_vips_be32(const unsigned char *p)
{
	return php_vips_be16(p) << 16 | php_vips_be16(p + 2);
}

static uint64_t php_vips_be64(const unsigned char *p)
{
	return (uint64_t)php_vips_be32(p) << 32 | php_vips_be32(p + 4);
}

/* Each check returns true to go on, or false with the verdict set. */
static bool php_vips_heif_refuse(php_vips_heif_walk *w, php_vips_heif_verdict verdict, const char *detail)
{
	w->out->verdict = verdict;
	w->out->detail = detail;
	return false;
}

/*
 * The box at at, inside a parent (or the input) ending at end, as libheif's BoxHeader::parse_header()
 * and Box::read() read it: a 32-bit size and a type; size 1 for a 64-bit size after the type; 16 more
 * header bytes (the extended type) for uuid. libheif takes size 0 as the rest of the enclosing range;
 * only a top-level box may have it here.
 */
static bool php_vips_heif_box_at(php_vips_heif_walk *w, uint64_t at, uint64_t end, bool top,
								 php_vips_heif_box *b)
{
	const unsigned char *p = w->p + at;
	uint64_t size;
	uint64_t header = 8;

	if (++w->boxes > PHP_VIPS_HEIF_MAX_BOXES) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_LIMIT, NULL);
	}
	if (end - at < 8) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "truncated box header");
	}
	size = php_vips_be32(p);
	b->type = php_vips_be32(p + 4);
	if (size == 1) {
		if (end - at < 16) {
			return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "truncated box header");
		}
		size = php_vips_be64(p + 8);
		header = 16;
	} else if (size == 0) {
		if (!top) {
			return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "box of size 0 inside another box");
		}
		size = end - at;
	}
	if (b->type == PHP_VIPS_BOX_UUID) {
		header += 16;
	}
	if (size < header) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "box smaller than its header");
	}
	if (size > end - at) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "box larger than what holds it");
	}
	b->start = at + header;
	b->end = at + size;
	return true;
}

/* Calls check on each child of parent of the given type, from the byte from of parent on. The children
 * must fill the rest of parent exactly. */
static bool php_vips_heif_children(php_vips_heif_walk *w, const php_vips_heif_box *parent, uint64_t from,
								   uint32_t type, php_vips_heif_check_fn check)
{
	php_vips_heif_box child;
	uint64_t at;

	for (at = from; at < parent->end; at = child.end) {
		if (!php_vips_heif_box_at(w, at, parent->end, false, &child)) {
			return false;
		}
		if (child.type == type && !check(w, &child)) {
			return false;
		}
	}
	return true;
}

/* The position of the first NUL in [at, end), or end. */
static uint64_t php_vips_heif_nul(const php_vips_heif_walk *w, uint64_t at, uint64_t end)
{
	const unsigned char *nul = memchr(w->p + at, 0, end - at);

	return nul != NULL ? (uint64_t)(nul - w->p) : end;
}

/*
 * A mime item: item_name, content_type and content_encoding, NUL-terminated strings (libheif reads them
 * with BitstreamRange::read_string(), which also ends a string at the last byte of the box, dropping that
 * byte: the name and the type must end with a NUL here, so libheif reads the same text). Refused when
 * the content type starts "image/" in any case. The encoding must be empty: absent (the box ends after
 * the type) or a lone NUL. libheif inflates deflate content from 1.15, and compress_zlib and br content
 * from 1.21 (file.cc, HeifFile::get_uncompressed_item_data()) when libvips collects the item as XMP during
 * the header read, before any pixel, memory or time limit applies: a 1 KB file can inflate to gigabytes. Any
 * other bytes there, terminated or not ("brX" at the end of the box reads as "br"), refuse the item.
 */
static bool php_vips_heif_mime(php_vips_heif_walk *w, uint64_t at, uint64_t end)
{
	static const char image[] = "image/";
	uint64_t name_end = php_vips_heif_nul(w, at, end);
	uint64_t type_end;

	if (name_end == end) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "mime item name not terminated");
	}
	at = name_end + 1;
	type_end = php_vips_heif_nul(w, at, end);
	if (type_end == end) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "mime item content type not terminated");
	}
	if (type_end - at >= sizeof(image) - 1) {
		size_t i;

		for (i = 0; i < sizeof(image) - 1; i++) {
			unsigned char c = w->p[at + i];

			if ((c >= 'A' && c <= 'Z' ? c + ('a' - 'A') : c) != (unsigned char)image[i]) {
				break;
			}
		}
		if (i == sizeof(image) - 1) {
			return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MIME_IMAGE, NULL);
		}
	}
	at = type_end + 1;
	if (at < end && w->p[at] != 0) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MIME_ENCODED, NULL);
	}
	return true;
}

/* An item info entry (FullBox): versions 2 and 3 carry item_ID (16-bit in version 2, 32-bit in 3),
 * item_protection_index (16-bit) and item_type. Versions 0 and 1 have no item_type (libheif gives
 * their items type 0, and decodes none), libheif refuses later ones. */
static bool php_vips_heif_infe(php_vips_heif_walk *w, const php_vips_heif_box *b)
{
	uint64_t at = b->start;
	uint32_t version;
	uint32_t type;
	uint32_t id;

	if (b->end - at < 4) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "infe box too small");
	}
	version = w->p[at];
	if (version != 2 && version != 3) {
		w->out->number = version;
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_ITEM_VERSION, NULL);
	}
	at += 4 + (version == 2 ? 2 : 4) + 2;
	if (b->end < at + 4) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "infe box too small");
	}
	type = php_vips_be32(w->p + at);
	if (w->track_meta) {
		/* libheif 1.20 to 1.23 read only a uri item (of the GIMI content ID type) from a track's meta. */
		if (type == PHP_VIPS_ITEM_EXIF) {
			return true;
		}
		if (type == PHP_VIPS_ITEM_MIME) {
			return php_vips_heif_mime(w, at + 4, b->end);
		}
		w->out->fourcc = type;
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_TRACK_ITEM, NULL);
	}
	/* For the iloc check: iinf's count (within the limit) already bounds its infe boxes. */
	if (w->infes == PHP_VIPS_HEIF_MAX_ITEMS) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_LIMIT, NULL);
	}
	id = version == 2 ? php_vips_be16(w->p + b->start + 4) : php_vips_be32(w->p + b->start + 4);
	w->infe[w->infes++] = (uint64_t)id << 1 | (type != PHP_VIPS_ITEM_AV01);
	switch (type) {
	case PHP_VIPS_ITEM_AV01:
		w->av1++;
		return true;
	case PHP_VIPS_ITEM_GRID:
	case PHP_VIPS_ITEM_IDEN:
	case PHP_VIPS_ITEM_IOVL:
	case PHP_VIPS_ITEM_TMAP:
	case PHP_VIPS_ITEM_EXIF:
	case PHP_VIPS_ITEM_URI:
		return true;
	case PHP_VIPS_ITEM_MIME:
		return php_vips_heif_mime(w, at + 4, b->end);
	default:
		w->out->fourcc = type;
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_ITEM_TYPE, NULL);
	}
}

static int php_vips_heif_u64_cmp(const void *a, const void *b)
{
	uint64_t x = *(const uint64_t *)a;
	uint64_t y = *(const uint64_t *)b;

	return x < y ? -1 : x > y;
}

/* The item information box (FullBox): an entry count, 16-bit in version 0 and 32-bit otherwise, then
 * that many infe boxes and nothing else. */
static bool php_vips_heif_iinf(php_vips_heif_walk *w, const php_vips_heif_box *b)
{
	php_vips_heif_box infe;
	uint64_t at = b->start;
	uint32_t count;
	uint32_t found = 0;

	if (b->end - at < 4 || b->end - at - 4 < (w->p[at] == 0 ? 2u : 4u)) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "iinf box too small");
	}
	if (w->p[at] == 0) {
		count = php_vips_be16(w->p + at + 4);
		at += 6;
	} else {
		count = php_vips_be32(w->p + at + 4);
		at += 8;
	}
	if (count > PHP_VIPS_HEIF_MAX_ITEMS) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_LIMIT, NULL);
	}
	for (; at < b->end; at = infe.end) {
		if (!php_vips_heif_box_at(w, at, b->end, false, &infe)) {
			return false;
		}
		if (infe.type != PHP_VIPS_BOX_INFE) {
			return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "iinf box holds a box other than infe");
		}
		if (++found > count) {
			return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED,
										"iinf entry count differs from its infe boxes");
		}
		if (!php_vips_heif_infe(w, &infe)) {
			return false;
		}
	}
	if (found != count) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED,
									"iinf entry count differs from its infe boxes");
	}
	if (!w->track_meta) {
		qsort(w->infe, w->infes, sizeof(w->infe[0]), php_vips_heif_u64_cmp);
	}
	return true;
}

/* A field of an iloc entry: size is 0 (absent, read as 0), 4 or 8 bytes. */
static uint64_t php_vips_heif_iloc_field(const unsigned char *p, unsigned size)
{
	return size == 4 ? php_vips_be32(p) : size == 8 ? php_vips_be64(p) : 0;
}

static int php_vips_heif_id_cmp(const void *a, const void *b)
{
	uint32_t x = *(const uint32_t *)a;
	uint32_t y = *(const uint32_t *)b;

	return x < y ? -1 : x > y;
}

/* Whether an iloc item is an av01 item: an infe gives the ID that type and none gives it another. */
static bool php_vips_heif_is_av01(const php_vips_heif_walk *w, uint32_t id)
{
	uint64_t key = (uint64_t)id << 1 | 1;

	if (bsearch(&key, w->infe, w->infes, sizeof(key), php_vips_heif_u64_cmp) != NULL) {
		return false;
	}
	key ^= 1;
	return bsearch(&key, w->infe, w->infes, sizeof(key), php_vips_heif_u64_cmp) != NULL;
}

/*
 * The item location box (FullBox, versions 0 to 2), as libheif's Box_iloc::parse() reads it in 1.12 to
 * 1.23: offset, length and base offset sizes of 0, 4 or 8 bytes (libheif reads any other size as an
 * absent field, so a different length of entry); a 16-bit item count and item IDs (32-bit in version
 * 2); in versions 1 and 2 a construction method; a data reference index, a base offset, an extent count,
 * then each extent's offset and length. libheif reads an item's data by concatenating its extents, at
 * the file offset base + offset (construction method 0) or that offset within the meta's idat box
 * (method 1), and nothing stops extents, or items, repeating the same bytes. Three bounds:
 * - It reads the data of every item but av01 (metadata, grid, iden, iovl, tmap) while libvips reads the
 *   header, before any pixel, memory or time limit applies, so the lengths of all their extents
 *   together may not exceed the input; an iloc item with no infe counts with them.
 * - Each av01 item's own extents may not exceed the input. Real files share data between av01 items
 *   (grid tiles of a colour image and its alpha or gain map, layers of a multilayer image), so av01
 *   items are not summed with the others.
 * - All items' extents together, av01 included, may not exceed four times the input, or 16 MiB if
 *   that is more (PHP_VIPS_HEIF_ALL_FLOOR). The 236-file corpus peaks at three times (Apple's
 *   multilayer a1op_lsel example), but avifenc writes identical grid tiles once, so a near-blank
 *   grid of a few KB can reference six times itself; the harm is in absolute bytes, hence the floor.
 *   libheif 1.12 to 1.18 also read every av01 item with a cdsc reference at the header and keep its
 *   data (interpret_heif_file(), add_metadata()); 1.19 and later read av01 data only to decode it (its
 *   configuration comes from the av1C property), and 1.21 and later keep each decoded item's data for
 *   the life of the context (DataExtent), so a grid of distinct tiles over the same bytes reads them
 *   once per tile.
 *
 * Refused besides: extent indexes (1.12 and 1.15 read them only in version 2, later releases in version
 * 1 too, so the entry length differs between releases; they serve construction method 2 only), any
 * construction method but 0 and 1 (libheif implements no other), an extent outside the file or the
 * idat, entries that do not fill the box exactly, and an item listed twice (libheif reads the first).
 * A length of 0 counts as the rest of the file or idat from its offset (libheif 1.12 to 1.23 read
 * nothing for it, but ISO/IEC 14496-12 gives it that meaning). Two passes: the structure and limits
 * first, so a run of zero-byte extents stops at the extent limit, then the bounds and the sums.
 */
static bool php_vips_heif_iloc(php_vips_heif_walk *w, const php_vips_heif_box *b,
							   const php_vips_heif_box *idat)
{
	static const char outside_file[] = "item extent outside the file";
	static const char outside_idat[] = "item extent outside the idat box";
	uint32_t ids[PHP_VIPS_HEIF_MAX_ITEMS];
	const unsigned char *p = w->p;
	uint64_t at = b->start;
	uint64_t items_at;
	uint64_t shared = 0;
	uint64_t all = 0;
	uint64_t all_limit = w->len > UINT64_MAX / 4 ? UINT64_MAX : w->len * 4;

	if (all_limit < PHP_VIPS_HEIF_ALL_FLOOR) {
		all_limit = PHP_VIPS_HEIF_ALL_FLOOR;
	}
	uint32_t version;
	uint32_t count;
	uint32_t extents = 0;
	uint32_t i;
	unsigned offset_size;
	unsigned length_size;
	unsigned base_size;
	unsigned id_size;
	unsigned entry_size;
	unsigned extent_size;

	if (b->end - at < 6) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "iloc box too small");
	}
	version = p[at];
	if (version > 2) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "iloc box version is above 2");
	}
	offset_size = p[at + 4] >> 4;
	length_size = p[at + 4] & 0xf;
	base_size = p[at + 5] >> 4;
	if ((offset_size != 0 && offset_size != 4 && offset_size != 8) ||
		(length_size != 0 && length_size != 4 && length_size != 8) ||
		(base_size != 0 && base_size != 4 && base_size != 8)) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "iloc field size other than 0, 4 or 8");
	}
	if (version >= 1 && (p[at + 5] & 0xf) != 0) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "iloc extent index");
	}
	id_size = version < 2 ? 2 : 4;
	at += 6;
	if (b->end - at < id_size) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "iloc box too small");
	}
	count = id_size == 2 ? php_vips_be16(p + at) : php_vips_be32(p + at);
	at += id_size;
	if (count > PHP_VIPS_HEIF_MAX_ITEMS) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_LIMIT, NULL);
	}
	entry_size = id_size + (version >= 1 ? 2 : 0) + 2 + base_size + 2;
	extent_size = offset_size + length_size;
	items_at = at;

	/* Pass 1: the structure. */
	for (i = 0; i < count; i++) {
		uint32_t n;

		if (b->end - at < entry_size) {
			return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "iloc box too small");
		}
		ids[i] = id_size == 2 ? php_vips_be16(p + at) : php_vips_be32(p + at);
		if (version >= 1 && (php_vips_be16(p + at + id_size) & 0xf) > 1) {
			return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED,
										"item construction method other than 0 or 1");
		}
		n = php_vips_be16(p + at + entry_size - 2);
		if (n > PHP_VIPS_HEIF_MAX_EXTENTS - extents) {
			return php_vips_heif_refuse(w, PHP_VIPS_HEIF_LIMIT, NULL);
		}
		extents += n;
		at += entry_size;
		if ((uint64_t)n * extent_size > b->end - at) {
			return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "iloc box too small");
		}
		at += (uint64_t)n * extent_size;
	}
	if (at != b->end) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "bytes after the last iloc item");
	}
	qsort(ids, count, sizeof(ids[0]), php_vips_heif_id_cmp);
	for (i = 1; i < count; i++) {
		if (ids[i] == ids[i - 1]) {
			return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "iloc lists an item twice");
		}
	}

	/* Pass 2: every extent inside the file or the idat, and the lengths within the input. */
	for (at = items_at, i = 0; i < count; i++) {
		uint32_t id = id_size == 2 ? php_vips_be16(p + at) : php_vips_be32(p + at);
		uint64_t own = 0;
		uint64_t *sum = php_vips_heif_is_av01(w, id) ? &own : &shared;
		bool in_idat = version >= 1 && (php_vips_be16(p + at + id_size) & 0xf) == 1;
		uint64_t base = php_vips_heif_iloc_field(p + at + entry_size - 2 - base_size, base_size);
		uint64_t limit = in_idat ? (idat != NULL ? idat->end - idat->start : 0) : w->len;
		const char *outside = in_idat ? outside_idat : outside_file;
		uint32_t n = php_vips_be16(p + at + entry_size - 2);
		uint32_t e;

		at += entry_size;
		for (e = 0; e < n; e++, at += extent_size) {
			uint64_t offset = php_vips_heif_iloc_field(p + at, offset_size);
			uint64_t length = php_vips_heif_iloc_field(p + at + offset_size, length_size);

			if ((in_idat && idat == NULL) || base > limit || offset > limit - base) {
				return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, outside);
			}
			if (length == 0) {
				length = limit - base - offset;
			} else if (length > limit - base - offset) {
				return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, outside);
			}
			if (length > w->len - *sum || length > all_limit - all) {
				return php_vips_heif_refuse(w, PHP_VIPS_HEIF_ITEM_DATA, NULL);
			}
			*sum += length;
			all += length;
		}
	}
	return true;
}

/* The meta box (FullBox, version 0, as libheif requires): its one iinf, and its one iloc, checked against
 * its one idat (libheif uses the first of each). */
static bool php_vips_heif_meta(php_vips_heif_walk *w, const php_vips_heif_box *b)
{
	php_vips_heif_box child;
	php_vips_heif_box iloc = {0, 0, 0};
	php_vips_heif_box idat = {0, 0, 0};
	bool iinf = false;
	bool have_iloc = false;
	bool have_idat = false;
	uint64_t at;

	if (b->end - b->start < 4) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "meta box too small");
	}
	if (w->p[b->start] != 0) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "meta box version is not 0");
	}
	for (at = b->start + 4; at < b->end; at = child.end) {
		if (!php_vips_heif_box_at(w, at, b->end, false, &child)) {
			return false;
		}
		if (child.type == PHP_VIPS_BOX_IINF) {
			if (iinf) {
				return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "second iinf box");
			}
			iinf = true;
			if (!php_vips_heif_iinf(w, &child)) {
				return false;
			}
		} else if (child.type == PHP_VIPS_BOX_ILOC) {
			if (have_iloc) {
				return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "second iloc box");
			}
			have_iloc = true;
			iloc = child;
		} else if (child.type == PHP_VIPS_BOX_IDAT) {
			if (have_idat) {
				return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "second idat box");
			}
			have_idat = true;
			idat = child;
		}
	}
	return !have_iloc || php_vips_heif_iloc(w, &iloc, have_idat ? &idat : NULL);
}

/* The sample descriptions of a track (FullBox, version 0, as libheif requires): a 32-bit entry count,
 * then that many sample entries, each av01. */
static bool php_vips_heif_stsd(php_vips_heif_walk *w, const php_vips_heif_box *b)
{
	php_vips_heif_box entry;
	uint64_t at = b->start;
	uint32_t count;
	uint32_t found = 0;

	if (b->end - at < 8) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "stsd box too small");
	}
	if (w->p[at] != 0) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "stsd box version is not 0");
	}
	count = php_vips_be32(w->p + at + 4);
	if (count > PHP_VIPS_HEIF_MAX_ITEMS) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_LIMIT, NULL);
	}
	for (at += 8; at < b->end; at = entry.end) {
		if (!php_vips_heif_box_at(w, at, b->end, false, &entry)) {
			return false;
		}
		if (++found > count) {
			return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED,
										"stsd entry count differs from its sample entries");
		}
		if (entry.type != PHP_VIPS_ITEM_AV01) {
			w->out->fourcc = entry.type;
			return php_vips_heif_refuse(w, PHP_VIPS_HEIF_TRACK_TYPE, NULL);
		}
		w->av1++;
	}
	if (found != count) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED,
									"stsd entry count differs from its sample entries");
	}
	return true;
}

/* moov, trak, mdia, minf and stbl are plain containers: every one of each is walked (libheif uses the
 * first; more are not refused, since walking them all checks a superset). */
static bool php_vips_heif_stbl(php_vips_heif_walk *w, const php_vips_heif_box *b)
{
	return php_vips_heif_children(w, b, b->start, PHP_VIPS_BOX_STSD, php_vips_heif_stsd);
}

static bool php_vips_heif_minf(php_vips_heif_walk *w, const php_vips_heif_box *b)
{
	return php_vips_heif_children(w, b, b->start, PHP_VIPS_BOX_STBL, php_vips_heif_stbl);
}

static bool php_vips_heif_mdia(php_vips_heif_walk *w, const php_vips_heif_box *b)
{
	return php_vips_heif_children(w, b, b->start, PHP_VIPS_BOX_MINF, php_vips_heif_minf);
}

/*
 * A track's own meta box (FullBox, version 0, as libheif requires). libheif 1.20 to 1.23 read the first
 * one (sequences/track.cc, Track::load()), and from its first iinf a uri item of the GIMI content ID
 * type, through the meta's iloc, while libvips reads the header: 1.21.2 aborts when that read fails,
 * 1.20 to 1.22 dereference a null iloc when there is none, and nothing bounds the extents. libavif writes a
 * sequence's Exif and XMP there. So one meta, one iinf in it, and only Exif and mime items (the mime
 * rules as at the top level); its iloc is then never read.
 */
static bool php_vips_heif_track_meta(php_vips_heif_walk *w, const php_vips_heif_box *b)
{
	php_vips_heif_box child;
	bool iinf = false;
	uint64_t at;

	if (b->end - b->start < 4) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "track meta box too small");
	}
	if (w->p[b->start] != 0) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "track meta box version is not 0");
	}
	for (at = b->start + 4; at < b->end; at = child.end) {
		if (!php_vips_heif_box_at(w, at, b->end, false, &child)) {
			return false;
		}
		if (child.type == PHP_VIPS_BOX_IINF) {
			bool ok;

			if (iinf) {
				return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "second iinf box in a track meta");
			}
			iinf = true;
			w->track_meta = true;
			ok = php_vips_heif_iinf(w, &child);
			w->track_meta = false;
			if (!ok) {
				return false;
			}
		}
	}
	return true;
}

static bool php_vips_heif_trak(php_vips_heif_walk *w, const php_vips_heif_box *b)
{
	php_vips_heif_box child;
	bool meta = false;
	uint64_t at;

	for (at = b->start; at < b->end; at = child.end) {
		if (!php_vips_heif_box_at(w, at, b->end, false, &child)) {
			return false;
		}
		if (child.type == PHP_VIPS_BOX_MDIA && !php_vips_heif_mdia(w, &child)) {
			return false;
		}
		if (child.type == PHP_VIPS_BOX_META) {
			if (meta) {
				return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "second meta box in a track");
			}
			meta = true;
			if (!php_vips_heif_track_meta(w, &child)) {
				return false;
			}
		}
	}
	return true;
}

static bool php_vips_heif_moov(php_vips_heif_walk *w, const php_vips_heif_box *b)
{
	return php_vips_heif_children(w, b, b->start, PHP_VIPS_BOX_TRAK, php_vips_heif_trak);
}

bool php_vips_heif_sniff(const unsigned char *p, size_t len)
{
	return p != NULL && len >= 8 && memcmp(p + 4, "ftyp", 4) == 0;
}

static bool php_vips_heif_top(php_vips_heif_walk *w)
{
	php_vips_heif_box b;
	bool meta = false;
	bool moov = false;
	uint64_t at;

	if (!php_vips_heif_box_at(w, 0, w->len, true, &b)) {
		return false;
	}
	if (b.type != PHP_VIPS_BOX_FTYP) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "the first box is not ftyp");
	}
	/* Major brand and minor version, as libheif's Box_ftyp::parse() requires. */
	if (b.end - b.start < 8) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "ftyp box too small");
	}
	for (at = b.end; at < w->len; at = b.end) {
		if (!php_vips_heif_box_at(w, at, w->len, true, &b)) {
			return false;
		}
		if (b.type == PHP_VIPS_BOX_MINI) {
			return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MINI, NULL);
		}
		if (b.type == PHP_VIPS_BOX_META) {
			if (meta) {
				return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "second meta box");
			}
			meta = true;
			if (!php_vips_heif_meta(w, &b)) {
				return false;
			}
		} else if (b.type == PHP_VIPS_BOX_MOOV) {
			if (moov) {
				return php_vips_heif_refuse(w, PHP_VIPS_HEIF_MALFORMED, "second moov box");
			}
			moov = true;
			if (!php_vips_heif_moov(w, &b)) {
				return false;
			}
		}
	}
	if ((!meta && !moov) || w->av1 == 0) {
		return php_vips_heif_refuse(w, PHP_VIPS_HEIF_NO_IMAGE, NULL);
	}
	return true;
}

void php_vips_heif_check(const unsigned char *p, size_t len, php_vips_heif_result *out)
{
	uint64_t infe[PHP_VIPS_HEIF_MAX_ITEMS];
	php_vips_heif_walk w = {p, len, 0, 0, infe, 0, false, out};

	out->verdict = PHP_VIPS_HEIF_ACCEPT;
	out->fourcc = 0;
	out->number = 0;
	out->detail = NULL;
	if (p == NULL) {
		out->verdict = PHP_VIPS_HEIF_MALFORMED;
		out->detail = "no input";
		return;
	}
	(void)php_vips_heif_top(&w);
}
