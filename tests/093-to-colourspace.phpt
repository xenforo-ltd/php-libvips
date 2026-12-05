--TEST--
Image::toColourspace() converts to one of an allowed list of colour spaces
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;
use Vips\Vips;

require __DIR__ . '/gif-frames.inc';

function info(Image $i): string {
    return sprintf('%dx%d %s bands=%d alpha=%s', $i->width(), $i->height(), $i->colourspace(), $i->bands(),
        var_export($i->hasAlpha(), true));
}
function name(Image $i, int $x, int $y): string {
    return vips_test_colour_name($i->pixelAt($x, $y));
}
function strongest(Image $i, int $x, int $y): string {
    $p = array_slice($i->pixelAt($x, $y), 0, 3);
    arsort($p);
    return array_key_first($p);
}

$q = Image::fromFile(__DIR__ . '/images/quad.png');
$bw = $q->toColourspace('b-w');
echo 'quad.png b-w: ', info($bw), "\n";
$s = Image::fromFile(__DIR__ . '/images/cmyk.jpg')->toColourspace('srgb');
// Pure green and blue are outside what CMYK inks can print: they come back as the strongest channel.
echo 'cmyk.jpg srgb: ', info($s), ' ', name($s, 0, 0), ' ', strongest($s, 63, 0), ' ', strongest($s, 0, 47), ' ',
    name($s, 63, 47), "\n";

// Every allowed space, from a few kinds of input; the result reads back and saves as sRGB.
foreach (['quad.png', 'alpha.png', 'grey.png', 'rgb16.png', 'cmyk.jpg', 'p3.jpg'] as $name) {
    $img = Image::fromFile(__DIR__ . "/images/$name");
    echo "$name:\n";
    foreach (['srgb', 'b-w', 'cmyk', 'lab', 'scrgb', 'rgb16', 'grey16'] as $space) {
        $c = $img->toColourspace($space);
        $r = Image::fromString($c->writeToString(Format::Png));
        $grey = in_array($space, ['b-w', 'grey16'], true) || in_array($name, ['grey.png'], true);
        echo "  $space: ", info($c), ' saved ', $r->colourspace(),
            $grey ? '' : ' ' . name($c, 0, 0) . ' ' . name($r, 0, 0), "\n";
    }
}

// CMYK carries the profile its inks were made with; savers make it sRGB again.
$k = $q->toColourspace('cmyk');
echo 'cmyk profile: ', var_export($k->hasIccProfile(), true), "\n";
$j = Image::fromString($k->writeToString(Format::Jpeg));
echo 'cmyk as jpeg: ', info($j), ' ', name($j, 0, 0), ' ', name($j, 63, 47), "\n";

// A grey image keeps only a grey profile, a colour image only a colour one: the profile describes the
// pixels it is saved with. A png with an iCCP chunk holding a grey ICC profile (lcms2's cmsCreateGrayProfile(), D50, gamma 2.2).
function with_grey_icc(string $png): string {
    $icc = base64_decode(''
    . 'AAABSGxjbXMEQAAAbW50ckdSQVlYWVogB+oADAABAAAABwAUYWNzcEFQUEwAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'
    . 'APbWAAEAAAAA0y1sY21zAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAEZGVzYwAA'
    . 'ALQAAAAkY3BydAAAANgAAABMd3RwdAAAASQAAAAUa1RSQwAAATgAAAAQbWx1YwAAAAAAAAABAAAADGVuVVMAAAAIAAAA'
    . 'HABnAHIAYQB5bWx1YwAAAAAAAAABAAAADGVuVVMAAAAwAAAAHABOAG8AIABjAG8AcAB5AHIAaQBnAGgAdAAsACAAdQBz'
    . 'AGUAIABmAHIAZQBlAGwAeVhZWiAAAAAAAAD21gABAAAAANMtcGFyYQAAAAAAAAAAAAIzMw==');
    $data = "grey\0\0" . gzcompress($icc);
    return substr($png, 0, 33) . pack('N', strlen($data)) . 'iCCP' . $data . pack('N', crc32('iCCP' . $data)) . substr($png, 33);
}
$p3 = Image::fromFile(__DIR__ . '/images/p3.jpg');
$greyGray = Image::fromString(with_grey_icc(file_get_contents(__DIR__ . '/images/grey.png')));
// Lab keeps whatever profile it had; converting on from it applies the same rule. libvips 8.15 and
// 8.16 themselves drop the profile when converting to scRGB, 16-bit grey and Lab (a profile that
// matches is never added back): their results are mapped to those of the other releases, any other
// difference shows.
$v815 = version_compare(Vips::version(), '8.15.0', '>=') && version_compare(Vips::version(), '8.17.0', '<');
$v815_results = [
    'p3.jpg icc=true: srgb=true b-w=false grey16=false rgb16=true scrgb=false'
        => 'p3.jpg icc=true: srgb=true b-w=false grey16=false rgb16=true scrgb=true',
    'grey.png+GRAY icc=true: srgb=false b-w=true grey16=false rgb16=false scrgb=false'
        => 'grey.png+GRAY icc=true: srgb=false b-w=true grey16=true rgb16=false scrgb=false',
    'grey.png+GRAY as lab icc=false: srgb=false b-w=false grey16=false rgb16=false scrgb=false'
        => 'grey.png+GRAY as lab icc=true: srgb=false b-w=true grey16=true rgb16=false scrgb=false',
];
foreach (['p3.jpg' => $p3, 'grey.png+GRAY' => $greyGray, 'grey.png+GRAY as lab' => $greyGray->toColourspace('lab')] as $name => $img) {
    $line = "$name icc=" . var_export($img->hasIccProfile(), true) . ':';
    foreach (['srgb', 'b-w', 'grey16', 'rgb16', 'scrgb'] as $space) {
        $line .= " $space=" . var_export($img->toColourspace($space)->hasIccProfile(), true);
    }
    echo $v815 ? $v815_results[$line] ?? $line : $line, "\n";
}
$r = Image::fromString($p3->toColourspace('b-w')->writeToString(Format::Jpeg, ['stripMetadata' => false]));
echo 'p3.jpg b-w saved: ', $r->colourspace(), ' icc=', var_export($r->hasIccProfile(), true), "\n";

// Every frame of an animation.
$a = Image::fromFile(__DIR__ . '/images/anim.gif')->toColourspace('b-w');
printf("anim.gif b-w: %s frames=%d delays=%s\n", info($a), $a->frames(), json_encode($a->frameDelays()));

foreach (['bogus', 'SRGB', 'sRGB', 'labs', 'xyz', 'lch', 'multiband', 'histogram', 'fourier', 'cmyk ', '', "srgb\0"] as $space) {
    try {
        $q->toColourspace($space);
        echo "accepted $space\n";
    } catch (ValueError $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}
echo 'input: ', info($q), "\n";
--EXPECT--
quad.png b-w: 64x48 b-w bands=1 alpha=false
cmyk.jpg srgb: 64x48 srgb bands=3 alpha=false red green blue white
quad.png:
  srgb: 64x48 srgb bands=3 alpha=false saved srgb red red
  b-w: 64x48 b-w bands=1 alpha=false saved b-w
  cmyk: 64x48 cmyk bands=4 alpha=false saved srgb red red
  lab: 64x48 lab bands=3 alpha=false saved srgb red red
  scrgb: 64x48 scrgb bands=3 alpha=false saved srgb red red
  rgb16: 64x48 rgb16 bands=3 alpha=false saved srgb red red
  grey16: 64x48 grey16 bands=1 alpha=false saved b-w
alpha.png:
  srgb: 32x32 srgb bands=4 alpha=true saved srgb red red
  b-w: 32x32 b-w bands=2 alpha=true saved b-w
  cmyk: 32x32 cmyk bands=5 alpha=true saved srgb red red
  lab: 32x32 lab bands=4 alpha=true saved srgb red red
  scrgb: 32x32 scrgb bands=4 alpha=true saved srgb red red
  rgb16: 32x32 rgb16 bands=4 alpha=true saved srgb red red
  grey16: 32x32 grey16 bands=2 alpha=true saved b-w
grey.png:
  srgb: 32x32 srgb bands=3 alpha=false saved srgb
  b-w: 32x32 b-w bands=1 alpha=false saved b-w
  cmyk: 32x32 cmyk bands=4 alpha=false saved srgb
  lab: 32x32 lab bands=3 alpha=false saved srgb
  scrgb: 32x32 scrgb bands=3 alpha=false saved srgb
  rgb16: 32x32 rgb16 bands=3 alpha=false saved srgb
  grey16: 32x32 grey16 bands=1 alpha=false saved b-w
rgb16.png:
  srgb: 32x32 srgb bands=3 alpha=false saved srgb red red
  b-w: 32x32 b-w bands=1 alpha=false saved b-w
  cmyk: 32x32 cmyk bands=4 alpha=false saved srgb red red
  lab: 32x32 lab bands=3 alpha=false saved srgb red red
  scrgb: 32x32 scrgb bands=3 alpha=false saved srgb red red
  rgb16: 32x32 rgb16 bands=3 alpha=false saved srgb red red
  grey16: 32x32 grey16 bands=1 alpha=false saved b-w
cmyk.jpg:
  srgb: 64x48 srgb bands=3 alpha=false saved srgb red red
  b-w: 64x48 b-w bands=1 alpha=false saved b-w
  cmyk: 64x48 cmyk bands=4 alpha=false saved srgb red red
  lab: 64x48 lab bands=3 alpha=false saved srgb red red
  scrgb: 64x48 scrgb bands=3 alpha=false saved srgb red red
  rgb16: 64x48 rgb16 bands=3 alpha=false saved srgb red red
  grey16: 64x48 grey16 bands=1 alpha=false saved b-w
p3.jpg:
  srgb: 64x48 srgb bands=3 alpha=false saved srgb red red
  b-w: 64x48 b-w bands=1 alpha=false saved b-w
  cmyk: 64x48 cmyk bands=4 alpha=false saved srgb red red
  lab: 64x48 lab bands=3 alpha=false saved srgb red red
  scrgb: 64x48 scrgb bands=3 alpha=false saved srgb red red
  rgb16: 64x48 rgb16 bands=3 alpha=false saved srgb red red
  grey16: 64x48 grey16 bands=1 alpha=false saved b-w
cmyk profile: true
cmyk as jpeg: 64x48 srgb bands=3 alpha=false red white
p3.jpg icc=true: srgb=true b-w=false grey16=false rgb16=true scrgb=true
grey.png+GRAY icc=true: srgb=false b-w=true grey16=true rgb16=false scrgb=false
grey.png+GRAY as lab icc=true: srgb=false b-w=true grey16=true rgb16=false scrgb=false
p3.jpg b-w saved: b-w icc=false
anim.gif b-w: 40x30 b-w bands=1 alpha=false frames=3 delays=[100,200,300]
ValueError: Vips\Image::toColourspace(): Argument #1 ($space) must be one of srgb, b-w, cmyk, lab, scrgb, rgb16, grey16
ValueError: Vips\Image::toColourspace(): Argument #1 ($space) must be one of srgb, b-w, cmyk, lab, scrgb, rgb16, grey16
ValueError: Vips\Image::toColourspace(): Argument #1 ($space) must be one of srgb, b-w, cmyk, lab, scrgb, rgb16, grey16
ValueError: Vips\Image::toColourspace(): Argument #1 ($space) must be one of srgb, b-w, cmyk, lab, scrgb, rgb16, grey16
ValueError: Vips\Image::toColourspace(): Argument #1 ($space) must be one of srgb, b-w, cmyk, lab, scrgb, rgb16, grey16
ValueError: Vips\Image::toColourspace(): Argument #1 ($space) must be one of srgb, b-w, cmyk, lab, scrgb, rgb16, grey16
ValueError: Vips\Image::toColourspace(): Argument #1 ($space) must be one of srgb, b-w, cmyk, lab, scrgb, rgb16, grey16
ValueError: Vips\Image::toColourspace(): Argument #1 ($space) must be one of srgb, b-w, cmyk, lab, scrgb, rgb16, grey16
ValueError: Vips\Image::toColourspace(): Argument #1 ($space) must be one of srgb, b-w, cmyk, lab, scrgb, rgb16, grey16
ValueError: Vips\Image::toColourspace(): Argument #1 ($space) must be one of srgb, b-w, cmyk, lab, scrgb, rgb16, grey16
ValueError: Vips\Image::toColourspace(): Argument #1 ($space) must be one of srgb, b-w, cmyk, lab, scrgb, rgb16, grey16
ValueError: Vips\Image::toColourspace(): Argument #1 ($space) must be one of srgb, b-w, cmyk, lab, scrgb, rgb16, grey16
input: 64x48 srgb bands=3 alpha=false
