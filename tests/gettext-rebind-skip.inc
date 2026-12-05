<?php
// VIPS_TEST_REQUIRE_GETTEXT=1 turns every missing prerequisite into a failure. scripts/docker-test.sh
// also fails such a run when a gettext test is skipped before this file runs (--EXTENSIONS--).
$skip = getenv('VIPS_TEST_REQUIRE_GETTEXT') === '1' ? 'fail' : 'skip';
if (!function_exists('proc_open')) {
    die("$skip proc_open() is not available");
}
if (!function_exists('bindtextdomain')) {
    die("$skip the gettext extension is not available");
}
require_once __DIR__ . '/116b-gettext.inc';
$locale = vips_test_116b_locale();
if ($locale === null) {
    die("$skip no locale other than C");
}
// The control: with that binding and locale, gettext does translate the message.
$dir = sys_get_temp_dir() . '/php-libvips-gettext-rebind-skip-' . getmypid();
[$major, $minor] = explode('.', Vips\Vips::version());
vips_test_116b_catalogue($dir, "vips$major.$minor", VIPS_TEST_116B_LOCALE_DIRS);
$out = vips_test_child(VIPS_TEST_116B_SETLOCALE . <<<'PHP'
bindtextdomain($argv[2], $argv[1]);
echo dgettext($argv[2], 'unable to parse image');
PHP, ['LC_ALL' => $locale], [], ["$dir/locale", "vips$major.$minor"], status: $status);
vips_test_rmdir($dir);
if ($status !== 0) {
    die("fail gettext control process exited with status $status: " . trim($out));
}
if ($out === 'unable to parse image' && getenv('VIPS_TEST_REQUIRE_GETTEXT') !== '1') {
    die('skip gettext does not translate here');
}
if ($out !== 'TRANSLATED') {
    die('fail unexpected gettext control output: ' . trim($out));
}
