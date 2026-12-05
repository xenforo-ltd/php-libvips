--TEST--
Image::writeToFile() restores libvips' gettext binding after an unknown-wrapper warning
--EXTENSIONS--
libvips
gettext
--SKIPIF--
<?php require __DIR__ . '/gettext-rebind-skip.inc';
--FILE--
<?php
require __DIR__ . '/116b-gettext.inc';
$dir = sys_get_temp_dir() . '/php-libvips-045b-' . getmypid();
[$major, $minor] = explode('.', Vips\Vips::version());
$domain = "vips$major.$minor";
vips_test_116b_catalogue($dir, $domain, VIPS_TEST_116B_LOCALE_DIRS);
mkdir("$dir/nosuch:");
echo vips_test_child(<<<'PHP'
[, $dir, $domain, $jpeg] = $argv;
chdir($dir);
$good = Vips\Image::blank(3, 2);
$truncated = Vips\Image::fromFile($jpeg, ['failOn' => 'truncated']);
set_error_handler(static function ($level, $message) use ($dir, $domain) {
    if (!str_contains($message, 'Unable to find the wrapper "nosuch"')) {
        return false;
    }
    setlocale(LC_ALL, '');
    bindtextdomain($domain, "$dir/locale");
    echo 'lookup warning: ', dgettext($domain, 'load error'), "\n";
    return true;
});
$good->writeToFile('nosuch://x.png', Vips\Format::Png);
echo bindtextdomain($domain, null), "\n";
$original = file_get_contents('nosuch:/x.png');
echo 'file fallback: ', Vips\Image::fromString($original)->width(), "\n";
try {
    $truncated->writeToFile('nosuch://x.png', Vips\Format::Png);
    echo "decoded\n";
} catch (Vips\DecodeException $e) {
    echo get_class($e), ': ', str_contains($e->getMessage(), 'TRANSLATED') ? 'translated' : 'untranslated', "\n";
}
echo bindtextdomain($domain, null), "\n";
var_dump(file_get_contents('nosuch:/x.png') === $original);
PHP, ['LC_ALL' => vips_test_116b_locale()], [], [$dir, $domain, __DIR__ . '/images/truncated.jpg'], status: $status);
if ($status !== 0) {
    echo "Child process exited with status $status\n";
}
vips_test_rmdir($dir);
--EXPECT--
lookup warning: TRANSLATED
/dev/null/php-libvips-no-message-catalogues
file fallback: 3
lookup warning: TRANSLATED
Vips\DecodeException: untranslated
/dev/null/php-libvips-no-message-catalogues
bool(true)
