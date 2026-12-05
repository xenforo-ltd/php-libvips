--TEST--
Image::fromFile() propagates close callback exceptions when input exceeds the byte limit
--EXTENSIONS--
libvips
--INI--
libvips.max_input_bytes=1
--FILE--
<?php
use Vips\Image;

class CloseExceptionFilter extends php_user_filter
{
    public function onClose(): void
    {
        throw new RuntimeException('close');
    }
}

class CloseExceptionWrapper
{
    public $context;
    private $stream;

    public function stream_open($path, $mode, $options, &$openedPath)
    {
        $this->stream = fopen(__DIR__ . '/images/quad.png', 'rb');
        return true;
    }

    public function stream_read($count)
    {
        return fread($this->stream, $count);
    }

    public function stream_eof()
    {
        return feof($this->stream);
    }

    public function stream_close()
    {
        fclose($this->stream);
        throw new RuntimeException('close');
    }
}

stream_filter_register('throw-on-close', CloseExceptionFilter::class);
stream_wrapper_register('throwonclose', CloseExceptionWrapper::class);

foreach ([
    'php://filter/read=throw-on-close/resource=' . __DIR__ . '/images/quad.png',
    'throwonclose://image',
] as $path) {
    try {
        Image::fromFile($path);
        echo "loaded\n";
    } catch (Throwable $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
        if ($e->getPrevious() !== null) {
            echo 'Previous: ', get_class($e->getPrevious()), ': ', $e->getPrevious()->getMessage(), "\n";
        }
    }
}
?>
--EXPECT--
RuntimeException: close
RuntimeException: close
