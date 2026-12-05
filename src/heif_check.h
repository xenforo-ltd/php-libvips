#ifndef PHP_VIPS_HEIF_CHECK_H
#define PHP_VIPS_HEIF_CHECK_H

/*
 * The HEIF item check: which codecs a HEIF file would hand libheif, read from the file's own boxes
 * before any of it reaches libvips. libvips (8.12 to 8.19) reports an input as AV1 from its ftyp major
 * brand, a label the uploader writes; libheif decodes whatever the items are. Plain C over the bytes,
 * with no allocation and no PHP or libvips calls, so a fuzz harness can build it on its own.
 */

#include <stdbool.h>
#include <stddef.h>
#include <stdint.h>

/* Bounds on the work: more items than libheif's default security limit (1000) allows; more boxes than
 * a file with that many items and a few tracks holds; about twice the item extents (iloc) of 1000 items
 * at libheif's default limit of 32 each. The walk itself is at most 7 boxes deep. */
#define PHP_VIPS_HEIF_MAX_ITEMS 4096
#define PHP_VIPS_HEIF_MAX_BOXES 16384
#define PHP_VIPS_HEIF_MAX_EXTENTS 65536

typedef enum {
	PHP_VIPS_HEIF_ACCEPT = 0,
	/* A box outside the structure libheif reads the same way; detail says which rule. */
	PHP_VIPS_HEIF_MALFORMED,
	/* More boxes, items or item extents than the limits above. */
	PHP_VIPS_HEIF_LIMIT,
	/* An item whose type is not on the allowlist; fourcc is the type. */
	PHP_VIPS_HEIF_ITEM_TYPE,
	/* A mime item whose content type is an image type (libheif decodes image/jpeg ones as JPEG). */
	PHP_VIPS_HEIF_MIME_IMAGE,
	/* An item info entry of a version other than 2 or 3; number is the version. */
	PHP_VIPS_HEIF_ITEM_VERSION,
	/* A sample entry in a track's sample descriptions other than av01; fourcc is its type. */
	PHP_VIPS_HEIF_TRACK_TYPE,
	/* A 'mini' box: the compact HEIF structure, whose codec libheif reads from fields of its own. */
	PHP_VIPS_HEIF_MINI,
	/* No av01 item and no av01 track, or neither a meta nor a moov box. */
	PHP_VIPS_HEIF_NO_IMAGE,
	/* A mime item with a content encoding (deflate, compress_zlib, br...): libheif inflates it while
	 * libvips reads the header, before any limit applies. */
	PHP_VIPS_HEIF_MIME_ENCODED,
	/* Item extents (iloc) whose lengths add up to more than the input, those of all items but av01
	 * together or those of one av01 item, or to more than four times the input (16 MiB at least) for
	 * all items: libheif reads each item's extents into memory, and extents may repeat the same bytes. */
	PHP_VIPS_HEIF_ITEM_DATA,
	/* An item in a track's own meta box other than Exif or uncompressed non-image mime (XMP); fourcc is
	 * its type. libheif 1.20 and later read a uri item there while the header is read. */
	PHP_VIPS_HEIF_TRACK_ITEM,
} php_vips_heif_verdict;

typedef struct {
	php_vips_heif_verdict verdict;
	uint32_t fourcc;	/* PHP_VIPS_HEIF_ITEM_TYPE, PHP_VIPS_HEIF_TRACK_TYPE, PHP_VIPS_HEIF_TRACK_ITEM */
	uint32_t number;	/* PHP_VIPS_HEIF_ITEM_VERSION */
	const char *detail; /* PHP_VIPS_HEIF_MALFORMED: a static string */
} php_vips_heif_result;

/* Whether the bytes are ISO-BMFF with an ftyp box first ("ftyp" at byte 4): every input libvips could
 * hand heifload, and more. */
bool php_vips_heif_sniff(const unsigned char *p, size_t len);

/* Walks the boxes of p and fills out. PHP_VIPS_HEIF_ACCEPT only when every item has an allowlisted type,
 * every track sample entry is av01, and the structure is one libheif reads the same way. */
void php_vips_heif_check(const unsigned char *p, size_t len, php_vips_heif_result *out);

#endif
