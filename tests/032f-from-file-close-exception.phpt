--TEST--
Image::fromFile() propagates a wrapper's close exception whether or not the read succeeded
--EXTENSIONS--
libvips
--FILE--
<?php
class CloseFailureStream
{
    public $context;
    private $stream;
    public static $failure;
    public static bool $readFails;

    public function stream_open($path, $mode, $options, &$openedPath)
    {
        $this->stream = fopen(__DIR__ . '/images/quad.png', 'rb');
        return true;
    }
    public function stream_read($count)
    {
        return self::$readFails ? false : fread($this->stream, $count);
    }
    public function stream_eof()
    {
        return feof($this->stream);
    }
    public function stream_stat()
    {
        return fstat($this->stream);
    }
    public function stream_close()
    {
        fclose($this->stream);
        throw self::$failure;
    }
}

stream_wrapper_register('closefailure', CloseFailureStream::class);
foreach ([false, true] as $readFails) {
    CloseFailureStream::$readFails = $readFails;
    CloseFailureStream::$failure = new RuntimeException('close failed');
    try {
        Vips\Image::fromFile('closefailure://image');
    } catch (Throwable $e) {
        var_dump($e === CloseFailureStream::$failure);
        echo $e->getMessage(), "\n";
    }
}
?>
--EXPECT--
bool(true)
close failed
bool(true)
close failed
