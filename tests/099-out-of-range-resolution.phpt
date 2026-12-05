--TEST--
An image whose header claims a resolution beyond libvips' range is cropped without GLib criticals
--EXTENSIONS--
libvips
zlib
--FILE--
<?php
use Vips\Crop;
use Vips\Format;
use Vips\Image;

// A 64x48 PNG whose pHYs chunk claims 2348813 pixels per mm vertically (libvips accepts at most
// 1e6 for its xres/yres properties): libvips' attention search used to log a
// GLib-GObject-CRITICAL to stderr for it.
$chunk = fn (string $type, string $data) => pack('N', strlen($data)) . $type . $data
    . pack('N', crc32($type . $data));
$raw = str_repeat("\0" . str_repeat("\x80\x40\x20", 64), 48);
$png = "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', 64, 48, 8, 2, 0, 0, 0))
    . $chunk('pHYs', pack('NNC', 2834, 2348813074, 1))
    . $chunk('IDAT', gzcompress($raw)) . $chunk('IEND', '');

$img = Image::fromString($png);
foreach ([Crop::Attention, Crop::Entropy, Crop::Centre] as $crop) {
    $t = $img->thumbnail(20, 20, $crop);
    $back = Image::fromString($t->writeToString(Format::Png));
    echo $crop->name, ': ', $back->width(), 'x', $back->height(), "\n";
}
--EXPECT--
Attention: 20x20
Entropy: 20x20
Centre: 20x20
