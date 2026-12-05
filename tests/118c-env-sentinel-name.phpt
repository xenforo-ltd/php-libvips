--TEST--
A startup environment that already has a variable named like the extension's sentinel still starts libvips
--EXTENSIONS--
libvips
--ENV--
PHP_VIPS_ENV_SENTINEL=set-by-the-administrator
--FILE--
<?php
// The sentinel the extension puts in the startup environment while it swaps it in has a random name
// as well as a random value: no variable of the administrator's (or one PHP code sets) can shadow it.
putenv('PHP_VIPS_ENV_SENTINEL=set-by-php-code');
try {
    echo Vips\Image::blank(3, 2)->width(), "\n";
} catch (Vips\Exception $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
}
echo getenv('PHP_VIPS_ENV_SENTINEL'), "\n";
// Nothing of the sentinel is left in the environment.
echo count(array_filter(array_keys(getenv()), fn ($k) => str_starts_with($k, 'PHP_VIPS_ENV_SENTINEL'))), "\n";
?>
--EXPECT--
3
set-by-php-code
1
