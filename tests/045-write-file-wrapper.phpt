--TEST--
Image::writeToFile() writes through PHP stream wrappers other than plain files
--EXTENSIONS--
libvips
zlib
--FILE--
<?php
use Vips\Format;
use Vips\Image;

final class MemWrapper
{
    /** @var array<string,string> */
    public static array $files = [];
    public static int $writes = 0;
    /** @var resource */
    public $context;
    private string $name = '';

    public function stream_open(string $path, string $mode, int $options, ?string &$opened): bool
    {
        if (str_contains($path, 'refuse')) {
            return false;
        }
        $this->name = $path;
        self::$files[$path] = '';
        return true;
    }

    public function stream_write(string $data): int
    {
        if (str_contains($this->name, 'full')) {
            // Accepts the first 100 bytes only: a short write.
            $room = max(0, 100 - strlen(self::$files[$this->name]));
            $data = substr($data, 0, $room);
        }
        self::$files[$this->name] .= $data;
        self::$writes++;
        return strlen($data);
    }
}
stream_wrapper_register('mem', MemWrapper::class);

$img = Image::fromFile(__DIR__ . '/images/quad.png');
$img->writeToFile('mem://out.webp', Format::Webp);
$back = Image::fromString(MemWrapper::$files['mem://out.webp']);
var_dump($back->format() === Format::Webp, $back->width(), $back->height(), MemWrapper::$writes > 0);

// No format: the loaded one.
$img->writeToFile('mem://default');
var_dump(Image::fromString(MemWrapper::$files['mem://default'])->format() === Format::Png);

foreach (['mem://refuse.png', 'mem://full.png', 'data://text/plain,abc'] as $target) {
    try {
        $img->writeToFile($target, Format::Png);
        echo "written\n";
    } catch (Vips\Exception $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
}

// An encode failure happens before the wrapper is opened: the target is not touched.
MemWrapper::$files['mem://kept'] = 'original';
try {
    Image::fromFile(__DIR__ . '/images/truncated.jpg', ['failOn' => 'truncated'])
        ->writeToFile('mem://kept', Format::Png);
} catch (Vips\DecodeException $e) {
    echo get_class($e), "\n";
}
var_dump(MemWrapper::$files['mem://kept']);

// Built-in wrappers too: compress.zlib:// gzips the output.
$gz = sys_get_temp_dir() . '/vips-045-' . bin2hex(random_bytes(8)) . '.png.gz';
register_shutdown_function(fn () => @unlink($gz));
$img->writeToFile("compress.zlib://$gz", Format::Png);
var_dump(Image::fromString(gzdecode(file_get_contents($gz)))->format() === Format::Png);
--EXPECT--
bool(true)
int(64)
int(48)
bool(true)
bool(true)
Vips\Exception: Unable to open 'mem://...'
Vips\Exception: Unable to write 'mem://...'
Vips\Exception: Unable to write 'data://...'
Vips\DecodeException
string(8) "original"
bool(true)
