--TEST--
Image::fromFile() refuses a stream whose read fails part way instead of loading a partial image
--EXTENSIONS--
libvips
--FILE--
<?php
use Vips\Image;

final class VipsTestStream
{
    public $context;
    private string $data;
    private int $pos = 0;
    private int $failAt;

    public function stream_open(string $path, string $mode, int $options, ?string &$opened): bool
    {
        $this->data = file_get_contents(__DIR__ . '/images/quad.png');
        $this->failAt = str_contains($path, 'broken') ? 100 : PHP_INT_MAX;
        return true;
    }

    public function stream_read(int $count): string|false
    {
        if ($this->pos >= $this->failAt) {
            return false;
        }
        $chunk = substr($this->data, $this->pos, min($count, 50));
        $this->pos += strlen($chunk);
        return $chunk;
    }

    public function stream_eof(): bool
    {
        return $this->pos >= strlen($this->data);
    }

    public function stream_stat(): array|false
    {
        return false;
    }
}
stream_wrapper_register('vipstest', VipsTestStream::class);

var_dump(Image::fromFile('vipstest://whole')->width());
try {
    Image::fromFile('vipstest://broken/secret-token');
    echo "loaded\n";
} catch (Vips\Exception $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
--EXPECT--
int(64)
Vips\Exception: Unable to read 'vipstest://...'
