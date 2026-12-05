--TEST--
Stream wrapper and filter close callbacks that rebind libvips' text domain during fromFile() cannot make libvips use its catalogue
--EXTENSIONS--
libvips
gettext
--SKIPIF--
<?php require __DIR__ . '/gettext-rebind-skip.inc';
--FILE--
<?php
require __DIR__ . '/116b-gettext.inc';
$dir = sys_get_temp_dir() . '/php-libvips-116d-' . getmypid();
[$major, $minor] = explode('.', Vips\Vips::version());
vips_test_116b_catalogue($dir, "vips$major.$minor", VIPS_TEST_116B_LOCALE_DIRS);
$child = <<<'PHP'
[, $catalogues, $domain, $webp] = $argv;
function rebindOnClose(string $callback): void
{
    global $catalogues, $domain;
    setlocale(LC_ALL, '');
    bindtextdomain($domain, $catalogues);
    echo $callback, ': ', dgettext($domain, 'unable to parse image'), "\n";
}

class ClosingStream
{
    public $context;
    private $data;

    public function stream_open($path, $mode, $options, &$opened_path)
    {
        global $webp;
        $this->data = file_get_contents($webp);
        return true;
    }

    public function stream_close()
    {
        rebindOnClose(__FUNCTION__);
    }

    public function stream_read($count)
    {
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

class ClosingFilter extends php_user_filter
{
    public function filter($in, $out, &$consumed, $closing): int
    {
        while ($bucket = stream_bucket_make_writeable($in)) {
            $consumed += $bucket->datalen;
            stream_bucket_append($out, $bucket);
        }
        return PSFS_PASS_ON;
    }

    public function onClose(): void
    {
        rebindOnClose(__FUNCTION__);
    }
}

stream_wrapper_register('rebind', ClosingStream::class);
stream_filter_register('rebind-close', ClosingFilter::class);
Vips\Vips::memoryStats();
foreach (['rebind://x', 'php://filter/read=rebind-close/resource=' . $webp] as $path) {
    try {
        Vips\Image::fromFile($path, ['failOn' => 'truncated']);
        echo "loaded\n";
    } catch (Vips\DecodeException $e) {
        echo get_class($e), ': ', $e->getMessage(), "\n";
    }
    echo bindtextdomain($domain, null), "\n";
}
PHP;
$webp = "$dir/truncated.webp";
file_put_contents($webp, substr(file_get_contents(__DIR__ . '/images/quad.webp'), 0, 40));
echo vips_test_child($child, ['LC_ALL' => vips_test_116b_locale()], [],
    ["$dir/locale", "vips$major.$minor", $webp], status: $status);
if ($status !== 0) {
    echo "Child process exited with status $status\n";
}
vips_test_rmdir($dir);
--EXPECTF--
stream_close: TRANSLATED
Vips\DecodeException: %swebp: unable to parse image
/dev/null/php-libvips-no-message-catalogues
onClose: TRANSLATED
Vips\DecodeException: %swebp: unable to parse image
/dev/null/php-libvips-no-message-catalogues
