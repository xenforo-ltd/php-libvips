--TEST--
A message catalogue that the locale variables point at is never used for libvips' messages
--EXTENSIONS--
libvips
gettext
--SKIPIF--
<?php
if (!function_exists('proc_open')) {
    die('skip proc_open() is not available');
}
require __DIR__ . '/116b-gettext.inc';
$locale = vips_test_116b_locale();
if ($locale === null) {
    die('skip no locale other than C');
}
// The control: gettext honours LANGUAGE for a test domain of our own here.
$dir = sys_get_temp_dir() . '/php-libvips-116b-skip-' . getmypid();
vips_test_116b_catalogue($dir, 'php-libvips-test');
$out = vips_test_child(VIPS_TEST_116B_SETLOCALE . <<<'PHP'
if (!function_exists('dgettext')) {
    exit('no gettext extension');
}
bindtextdomain('php-libvips-test', $argv[1]);
echo dgettext('php-libvips-test', 'load error');
PHP, ['LANGUAGE' => 'xx', 'LC_ALL' => $locale], [], ["$dir/locale"]);
vips_test_rmdir($dir);
if (trim($out) !== 'TRANSLATED') {
    die('skip gettext does not translate through LANGUAGE here: ' . trim($out));
}
--FILE--
<?php
// libvips binds its text domain to <prefix>/share/locale; a LANGUAGE value with "../" leaves that
// directory. Here the administrator's environment points it at a catalogue (PHP code cannot: the
// variable is guarded), and libvips' error text still comes untranslated, because the extension
// binds libvips' domain to a directory that cannot exist.
require __DIR__ . '/116b-gettext.inc';
$dir = sys_get_temp_dir() . '/php-libvips-116b-' . getmypid();
[$major, $minor] = explode('.', Vips\Vips::version());
vips_test_116b_catalogue($dir, "vips$major.$minor");
$language = str_repeat('../', 24) . ltrim("$dir/locale/xx", '/');
echo vips_test_child(VIPS_TEST_116B_SETLOCALE . <<<'PHP'
try {
    Vips\Image::fromString(file_get_contents($argv[1]), ['failOn' => 'truncated'])->writeToString(Vips\Format::Png);
    echo "decoded\n";
} catch (Vips\DecodeException $e) {
    echo str_contains($e->getMessage(), 'TRANSLATED') ? "translated\n" : "untranslated\n";
}
PHP, ['LANGUAGE' => $language, 'LC_ALL' => vips_test_116b_locale()], [], [__DIR__ . '/images/truncated.jpg']);
vips_test_rmdir($dir);
--EXPECT--
untranslated
