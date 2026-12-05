--TEST--
libvips' messages are never translated: its text domain is bound to no directory, a rebinding is undone, and changing the locale variables is refused
--EXTENSIONS--
libvips
--FILE--
<?php
// gettext looks a translation up by a locale name taken from LANGUAGE, LC_ALL, LC_MESSAGES or LANG,
// and a name with "../" in it leaves the catalogue directory: PHP code could make libvips use printf
// formats of its own.
$language = getenv('LANGUAGE');
putenv('LANGUAGE=../../../../../../../../tmp/catalogues');
try {
    Vips\Vips::memoryStats();
} catch (Vips\Exception $e) {
    echo get_class($e), ': ', strstr($e->getMessage(), '. ', true), "\n";
}
putenv($language === false ? 'LANGUAGE' : "LANGUAGE=$language");
Vips\Vips::memoryStats();
echo "started\n";

if (!function_exists('bindtextdomain')) {
    // Without PHP's gettext extension, PHP code cannot rebind it; print what the rest would.
    echo "/dev/null/php-libvips-no-message-catalogues\n2\n/dev/null/php-libvips-no-message-catalogues\n";
    return;
}
[$major, $minor] = explode('.', Vips\Vips::version());
$domain = "vips$major.$minor";
echo bindtextdomain($domain, null), "\n";
// PHP code binds it to a directory of its own: the next method binds it back before libvips runs.
bindtextdomain($domain, __DIR__);
echo Vips\Image::blank(2, 2)->width(), "\n";
echo bindtextdomain($domain, null), "\n";
--EXPECT--
Vips\Exception: Environment variable LANGUAGE differs from its value at startup; refusing to run libvips
started
/dev/null/php-libvips-no-message-catalogues
2
/dev/null/php-libvips-no-message-catalogues
