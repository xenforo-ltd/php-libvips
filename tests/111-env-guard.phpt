--TEST--
Methods that run libvips refuse while a variable libvips reads per operation differs from its startup value
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Format;
use Vips\Image;
use Vips\Vips;

// The variables libvips and its codecs read on every operation (or first read after startup).
$guarded = ['TMPDIR', 'LIBHEIF_PLUGIN_PATH', 'LIBHEIF_SECURITY_LIMITS', 'VIPS_PROGRESS', 'IM_PROGRESS', 'JPEGMEM',
    'LANGUAGE', 'LC_ALL', 'LC_MESSAGES', 'LANG', 'GCONV_PATH', 'CHARSET', 'JSIMD_FORCENONE', 'JSIMD_FORCESSE2', 'JSIMD_FORCEAVX2',
    'JSIMD_FORCENEON', 'JSIMD_FASTLD3', 'JSIMD_FASTST3', 'JSIMD_NOHUFFENC', 'VIPS_VECTOR', 'VIPS_NOVECTOR', 'IM_NOVECTOR'];
$start = [];
foreach ($guarded as $name) {
    $start[$name] = getenv($name);
}
$restore = function (string $name) use ($start): void {
    putenv($start[$name] === false ? $name : "$name={$start[$name]}");
};
$try = function (callable $f): string {
    try {
        $f();
        return 'ok';
    } catch (\Vips\Exception $e) {
        // The first sentence; the second says how to recover (test 112).
        return get_class($e) . ': ' . strstr($e->getMessage(), '. ', true);
    }
};

// Before libvips has started in this process: set (or change) each one, then put it back.
foreach ($guarded as $name) {
    putenv("$name=" . ($start[$name] === false ? 'off' : $start[$name] . '/x'));
    echo $try(fn () => Vips::memoryStats()), "\n";
    $restore($name);
}
// An empty value differs from an unset variable, and unsetting one that was set is a change too.
putenv($start['TMPDIR'] === false ? 'TMPDIR=' : 'TMPDIR');
echo $try(fn () => Vips::loadableFormats()), "\n";
$restore('TMPDIR');
echo 'started: ', $try(fn () => Vips::memoryStats()), "\n";

// After startup, every kind of method that runs libvips is refused, and works again once the value is back.
$img = Image::fromString(file_get_contents(__DIR__ . '/images/quad.png'));
$calls = [
    'fromString' => fn () => Image::fromString(file_get_contents(__DIR__ . '/images/quad.png')),
    'fromFile' => fn () => Image::fromFile(__DIR__ . '/images/quad.png'),
    'pixelAt' => fn () => $img->pixelAt(0, 0),
    'resize' => fn () => $img->resize(2, 2),
    'writeToString' => fn () => $img->writeToString(Format::Jpeg),
    'blank' => fn () => Image::blank(4, 4),
];
foreach ($guarded as $i => $name) {
    putenv("$name=1");
    $method = array_keys($calls)[$i % count($calls)];
    echo "$method: ", $try($calls[$method]), "\n";
    $restore($name);
    echo "$method: ", $try($calls[$method]), "\n";
}

// The header getters only read what the Image already holds; they run nothing in libvips.
putenv('TMPDIR=/somewhere/else');
echo 'width: ', $try(fn () => $img->width()), "\n";
$restore('TMPDIR');

// A user stream wrapper runs PHP code in the middle of fromFile().
class EnvChangingStream
{
    public $context;
    private $data;

    public function stream_open($path, $mode, $options, &$opened_path)
    {
        $this->data = file_get_contents(__DIR__ . '/images/quad.png');
        return true;
    }

    public function stream_read($count)
    {
        putenv('TMPDIR=/somewhere/else');
        $chunk = substr($this->data, 0, $count);
        $this->data = (string) substr($this->data, $count);
        return $chunk;
    }

    public function stream_eof()
    {
        return $this->data === '';
    }

    public function stream_stat()
    {
        return [];
    }
}
stream_wrapper_register('envchange', 'EnvChangingStream');
echo 'wrapper: ', $try(fn () => Image::fromFile('envchange://x')), "\n";
$restore('TMPDIR');
echo 'wrapper restored: ', $try(fn () => Image::fromFile(__DIR__ . '/images/quad.png')), "\n";
--EXPECT--
Vips\Exception: Environment variable TMPDIR differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable LIBHEIF_PLUGIN_PATH differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable LIBHEIF_SECURITY_LIMITS differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable VIPS_PROGRESS differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable IM_PROGRESS differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable JPEGMEM differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable LANGUAGE differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable LC_ALL differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable LC_MESSAGES differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable LANG differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable GCONV_PATH differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable CHARSET differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable JSIMD_FORCENONE differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable JSIMD_FORCESSE2 differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable JSIMD_FORCEAVX2 differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable JSIMD_FORCENEON differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable JSIMD_FASTLD3 differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable JSIMD_FASTST3 differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable JSIMD_NOHUFFENC differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable VIPS_VECTOR differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable VIPS_NOVECTOR differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable IM_NOVECTOR differs from its value at startup; refusing to run libvips
Vips\Exception: Environment variable TMPDIR differs from its value at startup; refusing to run libvips
started: ok
fromString: Vips\Exception: Environment variable TMPDIR differs from its value at startup; refusing to run libvips
fromString: ok
fromFile: Vips\Exception: Environment variable LIBHEIF_PLUGIN_PATH differs from its value at startup; refusing to run libvips
fromFile: ok
pixelAt: Vips\Exception: Environment variable LIBHEIF_SECURITY_LIMITS differs from its value at startup; refusing to run libvips
pixelAt: ok
resize: Vips\Exception: Environment variable VIPS_PROGRESS differs from its value at startup; refusing to run libvips
resize: ok
writeToString: Vips\Exception: Environment variable IM_PROGRESS differs from its value at startup; refusing to run libvips
writeToString: ok
blank: Vips\Exception: Environment variable JPEGMEM differs from its value at startup; refusing to run libvips
blank: ok
fromString: Vips\Exception: Environment variable LANGUAGE differs from its value at startup; refusing to run libvips
fromString: ok
fromFile: Vips\Exception: Environment variable LC_ALL differs from its value at startup; refusing to run libvips
fromFile: ok
pixelAt: Vips\Exception: Environment variable LC_MESSAGES differs from its value at startup; refusing to run libvips
pixelAt: ok
resize: Vips\Exception: Environment variable LANG differs from its value at startup; refusing to run libvips
resize: ok
writeToString: Vips\Exception: Environment variable GCONV_PATH differs from its value at startup; refusing to run libvips
writeToString: ok
blank: Vips\Exception: Environment variable CHARSET differs from its value at startup; refusing to run libvips
blank: ok
fromString: Vips\Exception: Environment variable JSIMD_FORCENONE differs from its value at startup; refusing to run libvips
fromString: ok
fromFile: Vips\Exception: Environment variable JSIMD_FORCESSE2 differs from its value at startup; refusing to run libvips
fromFile: ok
pixelAt: Vips\Exception: Environment variable JSIMD_FORCEAVX2 differs from its value at startup; refusing to run libvips
pixelAt: ok
resize: Vips\Exception: Environment variable JSIMD_FORCENEON differs from its value at startup; refusing to run libvips
resize: ok
writeToString: Vips\Exception: Environment variable JSIMD_FASTLD3 differs from its value at startup; refusing to run libvips
writeToString: ok
blank: Vips\Exception: Environment variable JSIMD_FASTST3 differs from its value at startup; refusing to run libvips
blank: ok
fromString: Vips\Exception: Environment variable JSIMD_NOHUFFENC differs from its value at startup; refusing to run libvips
fromString: ok
fromFile: Vips\Exception: Environment variable VIPS_VECTOR differs from its value at startup; refusing to run libvips
fromFile: ok
pixelAt: Vips\Exception: Environment variable VIPS_NOVECTOR differs from its value at startup; refusing to run libvips
pixelAt: ok
resize: Vips\Exception: Environment variable IM_NOVECTOR differs from its value at startup; refusing to run libvips
resize: ok
width: ok
wrapper: Vips\Exception: Environment variable TMPDIR differs from its value at startup; refusing to run libvips
wrapper restored: ok
