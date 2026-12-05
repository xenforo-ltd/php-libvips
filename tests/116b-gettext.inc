<?php
require_once __DIR__ . '/env-marker.inc';

/* The child takes its locale from LC_ALL (vips_test_116b_locale()): gettext ignores LANGUAGE in the
 * "C" locale, and GNU libintl (macOS) reads the locale from the environment. */
const VIPS_TEST_116B_SETLOCALE = 'setlocale(LC_ALL, "");';

/* A locale other than "C" that this system has, or null. */
function vips_test_116b_locale(): ?string
{
    $old = setlocale(LC_ALL, 0);
    foreach (['en_US.UTF-8', 'en_US.utf8', 'C.UTF-8', 'C.utf8'] as $name) {
        if (setlocale(LC_ALL, $name) !== false) {
            setlocale(LC_ALL, $old);
            return $name;
        }
    }
    return null;
}

/* A GNU .mo catalogue (little-endian, no hash table) of $messages, msgid => msgstr. */
function vips_test_116b_mo(array $messages): string
{
    $messages = ['' => "Content-Type: text/plain; charset=UTF-8\n"] + $messages;
    ksort($messages, SORT_STRING);
    $n = count($messages);
    $originals = 28;
    $translations = $originals + 8 * $n;
    $offset = $translations + 8 * $n;
    $tables = ['', ''];
    $strings = '';
    foreach ([array_keys($messages), array_values($messages)] as $t => $list) {
        foreach ($list as $text) {
            $tables[$t] .= pack('VV', strlen($text), $offset + strlen($strings));
            $strings .= "$text\0";
        }
    }
    return pack('VVVVVVV', 0x950412de, 0, $n, $originals, $translations, 0, $offset) . $tables[0] . $tables[1]
        . $strings;
}

/* Writes $dir/locale/<name>/LC_MESSAGES/$domain.mo for each of $names (default "xx"), translating
 * libvips' "load error" and "unable to parse image" to "TRANSLATED". */
function vips_test_116b_catalogue(string $dir, string $domain, array $names = ['xx']): void
{
    $mo = vips_test_116b_mo(['load error' => 'TRANSLATED', 'unable to parse image' => 'TRANSLATED']);
    foreach ($names as $name) {
        @mkdir("$dir/locale/$name/LC_MESSAGES", 0777, true);
        file_put_contents("$dir/locale/$name/LC_MESSAGES/$domain.mo", $mo);
    }
}

/* Every name gettext may look the locale up by. */
const VIPS_TEST_116B_LOCALE_DIRS = ['en_US.UTF-8', 'en_US.utf8', 'en_US', 'en', 'C.UTF-8', 'C.utf8', 'C'];
