--TEST--
A user stream wrapper that rebinds libvips' text domain during fromFile() cannot make libvips use its catalogue
--EXTENSIONS--
libvips
gettext
--SKIPIF--
<?php require __DIR__ . '/gettext-rebind-skip.inc';
--FILE--
<?php
// The wrapper runs inside fromFile(), after the method's own checks: it binds libvips' domain to a
// catalogue of its own (translated strings are printf formats in libvips) and sets the locale, then
// returns a truncated WebP whose header error libvips reports through gettext.
require __DIR__ . '/116b-gettext.inc';
$dir = sys_get_temp_dir() . '/php-libvips-116c-' . getmypid();
[$major, $minor] = explode('.', Vips\Vips::version());
vips_test_116b_catalogue($dir, "vips$major.$minor", VIPS_TEST_116B_LOCALE_DIRS);
$child = <<<'PHP'
[, $catalogues, $domain, $webp] = $argv;
class RebindingStream
{
    public $context;
    private $data;

    public function stream_open($path, $mode, $options, &$opened_path)
    {
        global $catalogues, $domain, $webp;
        setlocale(LC_ALL, '');
        bindtextdomain($domain, $catalogues);
        $this->data = substr(file_get_contents($webp), 0, 40);
        return true;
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
stream_wrapper_register('rebind', 'RebindingStream');
Vips\Vips::memoryStats();
try {
    Vips\Image::fromFile('rebind://x', ['failOn' => 'truncated']);
    echo "loaded\n";
} catch (Vips\Exception $e) {
    echo get_class($e), ': ', str_contains($e->getMessage(), 'TRANSLATED') ? 'translated' : 'untranslated', "\n";
}
echo bindtextdomain($domain, null), "\n";
PHP;
echo vips_test_child($child, ['LC_ALL' => vips_test_116b_locale()], [],
    ["$dir/locale", "vips$major.$minor", __DIR__ . '/images/quad.webp'], status: $status);
if ($status !== 0) {
    echo "Child process exited with status $status\n";
}
vips_test_rmdir($dir);
--EXPECT--
Vips\DecodeException: untranslated
/dev/null/php-libvips-no-message-catalogues
