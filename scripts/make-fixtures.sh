#!/usr/bin/env bash
# Regenerate the committed test images in tests/images.
# Needs the vips and magick CLIs, and a Homebrew PHP for png-bomb.php.
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
out="$root/tests/images"
VIPS="${VIPS:-$(command -v vips || echo /opt/homebrew/bin/vips)}"
MAGICK="${MAGICK:-$(command -v magick || echo /opt/homebrew/bin/magick)}"
PHP="${PHP:-/opt/homebrew/opt/php@8.5/bin/php}"
for t in "$VIPS" "$MAGICK" "$PHP"; do
	[ -x "$t" ] || { echo "missing $t" >&2; exit 2; }
done

mkdir -p "$out"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

# quad: 64x48, quadrants TL red, TR green, BL blue, BR white.
"$MAGICK" -size 32x24 xc:'#ff0000' xc:'#00ff00' +append \
	\( -size 32x24 xc:'#0000ff' xc:'#ffffff' +append \) -append \
	-depth 8 -type TrueColor -strip "PNG24:$tmp/quad.png"
"$VIPS" copy "$tmp/quad.png" "$out/quad.png[strip]"
"$VIPS" copy "$tmp/quad.png" "$out/quad.jpg[Q=90,strip]"
"$VIPS" copy "$tmp/quad.png" "$out/quad.webp[lossless,strip]"
"$MAGICK" "$tmp/quad.png" "$out/quad.gif"
"$VIPS" copy "$tmp/quad.png" "$out/quad.avif[compression=av1,lossless,strip]" 2>/dev/null ||
	{ rm -f "$out/quad.avif"; echo "no AV1 encoder: quad.avif skipped"; }
"$VIPS" copy "$tmp/quad.png" "$out/quad.jxl[lossless,strip]" 2>/dev/null ||
	{ rm -f "$out/quad.jxl"; echo "no jxlsave: quad.jxl skipped"; }

# alpha: 32x32 RGBA, left half opaque red, right half fully transparent.
"$MAGICK" -size 16x32 xc:'rgba(255,0,0,1)' xc:'rgba(0,0,0,0)' +append -depth 8 -strip \
	"PNG32:$out/alpha.png"

# greyscale, greyscale + alpha, 16-bit RGB.
"$MAGICK" -size 32x32 gradient:black-white -depth 8 -strip "PNG8:$tmp/grey8.png"
"$VIPS" colourspace "$tmp/grey8.png" "$out/grey.png[strip]" b-w
"$VIPS" bandjoin_const "$out/grey.png" "$out/grey-alpha.png[strip]" 128
"$MAGICK" -size 32x32 gradient:red-blue -depth 16 -strip "PNG48:$out/rgb16.png"

# CMYK JPEG (no profile) and a JPEG carrying a Display P3 profile.
"$MAGICK" "$tmp/quad.png" -colorspace CMYK -quality 90 -strip "$out/cmyk.jpg"
"$VIPS" icc_transform "$tmp/quad.png" "$out/p3.jpg[Q=90]" p3 --input-profile srgb
# A CMYK JPEG carrying a (small, generated) CMYK profile.
"$PHP" "$root/scripts/fixtures/cmyk-icc.php" "$tmp/cmyk.icc"
"$VIPS" icc_transform "$tmp/quad.png" "$out/cmyk-icc.jpg[Q=90]" "$tmp/cmyk.icc" --input-profile srgb

# EXIF orientations 2-8 on the quad pixels.
"$VIPS" copy "$tmp/quad.png" "$tmp/orient.jpg[Q=90,strip]"
for i in 2 3 4 5 6 7 8; do
	"$PHP" "$root/scripts/fixtures/exif-orientation.php" "$tmp/orient.jpg" "$out/orient-$i.jpg" "$i"
done

# Animations: 3 frames 40x30 red, green, blue; 100/200/300 ms; loop forever.
"$MAGICK" -size 40x30 -delay 10 xc:'#ff0000' -delay 20 xc:'#00ff00' -delay 30 xc:'#0000ff' \
	-loop 0 "$out/anim.gif"
"$VIPS" copy "$out/anim.gif[n=-1]" "$out/anim.webp[lossless,strip]"
# The same animation tagged with EXIF orientation 6.
"$PHP" "$root/scripts/fixtures/webp-exif-orientation.php" "$out/anim.webp" "$out/anim-orient-6.webp" 6

# 1500 frames of 1x1.
"$MAGICK" -size 1x1 -delay 1 xc:'#ff0000' -duplicate 1499 -loop 0 "$out/many-frames.gif"

# A PNG declaring 30000x30000 with no pixel data.
"$PHP" "$root/scripts/fixtures/png-bomb.php" "$out/huge-header.png" 30000 30000
# A decompression bomb: 20000x20000 1-bit greyscale, all zero, deflated to about 50 KB.
"$PHP" "$root/scripts/fixtures/png-bomb.php" "$out/bomb-deflate.png" 20000 20000 deflate

# The first 60% of a 512x512 gradient JPEG.
"$MAGICK" -size 512x512 gradient:red-blue -quality 90 -strip "$tmp/gradient.jpg"
size=$(wc -c <"$tmp/gradient.jpg")
head -c $((size * 60 / 100)) "$tmp/gradient.jpg" >"$out/truncated.jpg"

# 4000x4000 diagonal greyscale gradient (slow to re-encode at compression 9).
"$VIPS" xyz "$tmp/xy.v" 4000 4000
"$VIPS" bandmean "$tmp/xy.v" "$tmp/diag.v"
"$VIPS" linear "$tmp/diag.v" "$tmp/big.v" 0.06376 0 --uchar
"$VIPS" copy "$tmp/big.v" "$out/big.png[compression=9,strip]"

# Formats that must never load, and data no loader recognises.
"$VIPS" copy "$tmp/quad.png" "$out/blocked.tif"
# libvips native format: what its disc temp files are written in, never accepted as input.
"$VIPS" copy "$tmp/quad.png" "$out/blocked.v"
cat >"$out/blocked.svg" <<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" width="64" height="48"><rect width="64" height="48" fill="red"/></svg>
SVG
"$VIPS" copy "$tmp/quad.png" "$out/heic.heic[compression=hevc,strip]" 2>/dev/null ||
	{ rm -f "$out/heic.heic"; echo "no HEVC encoder: heic.heic skipped"; }
printf 'This is not an image. %.0s' $(seq 1 20) >"$out/garbage.bin"

# HEIF item check (tests 022b, 103e-103g): AV1 files of each structure libheif reads, and an HEVC image
# sequence. In tests/images/heif, outside test 100's corpus: truncated AV1 data makes libaom and dav1d
# print to stderr on some releases. Needs avifenc and heif-enc (libheif's examples).
heif="$out/heif"
AVIFENC="${AVIFENC:-$(command -v avifenc || echo /opt/homebrew/bin/avifenc)}"
HEIFENC="${HEIFENC:-$(command -v heif-enc || echo /opt/homebrew/bin/heif-enc)}"
if [ -x "$AVIFENC" ] && [ -x "$HEIFENC" ]; then
	mkdir -p "$heif"
	"$VIPS" black "$tmp/b.v" 64 48 --bands 3
	"$VIPS" linear "$tmp/b.v" "$tmp/f1.png" 1 120
	"$VIPS" linear "$tmp/b.v" "$tmp/f2.png" 1 30
	"$VIPS" black "$tmp/a.v" 64 48 --bands 4
	"$VIPS" linear "$tmp/a.v" "$tmp/fa.png" "1 1 1 1" "10 200 30 128"
	"$VIPS" black "$tmp/g.v" 256 192 --bands 3
	"$VIPS" linear "$tmp/g.v" "$tmp/big.png" 1 90
	printf '<?xpacket begin="" id="W5M0MpCehiHzreSzNTczkc9d"?><x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#"/></x:xmpmeta><?xpacket end="w"?>' \
		>"$tmp/x.xmp"
	"$AVIFENC" -s 10 "$tmp/fa.png" "$heif/avif-alpha.avif" >/dev/null
	"$AVIFENC" -s 10 --grid 2x2 "$tmp/big.png" "$heif/avif-grid.avif" >/dev/null
	"$AVIFENC" -s 10 -d 10 "$tmp/f1.png" "$heif/avif-10bit.avif" >/dev/null
	"$AVIFENC" -s 10 --xmp "$tmp/x.xmp" "$tmp/f1.png" "$heif/avif-xmp.avif" >/dev/null
	"$AVIFENC" -s 10 "$tmp/f1.png" "$tmp/f2.png" "$heif/avif-anim.avif" >/dev/null
	"$HEIFENC" -A -t 16 "$tmp/f1.png" -o "$heif/avif-thumbnail.avif" >/dev/null
	"$HEIFENC" -A -S "$tmp/f1.png" "$tmp/f2.png" -o "$heif/avif-sequence.avif" >/dev/null
	"$HEIFENC" -S "$tmp/f1.png" "$tmp/f2.png" -o "$heif/hevc-sequence.heif" >/dev/null ||
		{ rm -f "$heif/hevc-sequence.heif"; echo "no HEVC encoder: heif/hevc-sequence.heif skipped"; }
else
	echo "no avifenc or heif-enc: tests/images/heif skipped"
fi

du -sh "$out"
