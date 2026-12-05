#!/usr/bin/env bash
# Format policy under php-fpm. Each pool runs one worker, so its requests share one process.
#
#   scripts/fpm-policy-check.sh                Two pools: each pool's policy, and INI restoration across
#                                              consecutive requests (needs a libvips with JXL support).
#   scripts/fpm-policy-check.sh --same-worker  One worker starts libvips with libvips.loaders=jpeg and
#                                              libvips.savers=jpeg. Later requests widen both to jpeg,png
#                                              with the FastCGI PHP_ADMIN_VALUE parameter, then (where
#                                              libvips has JXL input) add jxl to libvips.loaders and
#                                              libvips.allow_untrusted_loaders. png and jxl must stay
#                                              unlisted and refused, naming the settings libvips started
#                                              without, with exactly one E_WARNING for the process.
#
# php-fpm writes PHP_ADMIN_VALUE (and PHP_VALUE) into the worker's master value, where it stays until
# another request replaces it or the worker is recycled; it is not restored at the end of the request.
# So --same-worker models a worker whose master value was changed after libvips started. The extension
# refuses the same way when the wider policy is truly per request (a mod_php per-vhost value, a php.ini
# [HOST=] or [PATH=] section). opcache is off in both modes, by -d on php-fpm's command line, which no
# scan-dir file can override (setup-php's 99-pecl.ini sets opcache.enable=1): PHP 8.5 and later build
# opcache in, and its optimiser folds ini_get() of a PHP_INI_SYSTEM setting into the script, which hides
# a per-request value.
#
# Homebrew PHP 8.5 by default (the extension is built first). PHP_BIN and PHP_FPM_BIN choose another
# PHP; the extension must then be built already, in modules/. --same-worker skips its jxl case where
# libvips has no JXL input; FPM_POLICY_REQUIRE_JXL=1 makes that a failure (CI sets it).
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
cd "$root"
mode=pools
case "${1:-}" in
"") ;;
--same-worker) mode=same-worker ;;
*)
	echo "usage: $0 [--same-worker]" >&2
	exit 2
	;;
esac
if [ -n "${PHP_BIN:-}" ]; then
	php="$PHP_BIN"
	fpm="${PHP_FPM_BIN:?PHP_FPM_BIN must be set with PHP_BIN}"
	[ -f modules/libvips.so ] || { echo "FAIL: modules/libvips.so is not built" >&2; exit 1; }
else
	php=/opt/homebrew/opt/php@8.5/bin/php
	fpm=/opt/homebrew/opt/php@8.5/sbin/php-fpm
	scripts/build.sh 8.5 >/dev/null
fi
tmp="$(mktemp -d /tmp/vips-policy.XXXXXX)"
pid=
cleanup() {
	[ -z "$pid" ] || { kill "$pid"; wait "$pid"; } 2>/dev/null || true
	rm -rf "$tmp"
}
trap cleanup EXIT

start_fpm() {
	env -i PATH=/usr/bin:/bin "$fpm" -d opcache.enable=0 -c "$tmp/php.ini" -y "$tmp/fpm.conf" -F &
	pid=$!
	for _ in $(seq 50); do
		local ready=1
		for sock in "$@"; do
			[ -S "$tmp/$sock.sock" ] || ready=0
		done
		[ "$ready" = 1 ] && return 0
		sleep 0.2
	done
	echo "FAIL: php-fpm did not start" >&2
	cat "$tmp/fpm.log" >&2 || true
	exit 1
}

if [ "$mode" = same-worker ]; then
	cat >"$tmp/php.ini" <<INI
extension=$root/modules/libvips.so
display_errors=0
log_errors=1
error_log=$tmp/php-errors.log
INI
	cat >"$tmp/fpm.conf" <<CONF
[global]
error_log = $tmp/fpm.log
[same-worker]
listen = $tmp/same-worker.sock
pm = static
pm.max_children = 1
php_admin_value[libvips.loaders] = jpeg
php_admin_value[libvips.savers] = jpeg
CONF
	cat >"$tmp/check.php" <<PHP
<?php
\$images = '$root/tests/images';
PHP
	cat >>"$tmp/check.php" <<'PHP'
use Vips\Format;
use Vips\Image;
use Vips\UnsupportedFormatException;
use Vips\Vips;
$names = static fn(array $formats): array => array_column($formats, 'value');
$refusal = static function (callable $call): string {
    try {
        $call();
        return 'no exception';
    } catch (UnsupportedFormatException $e) {
        return $e->getMessage();
    } catch (Throwable $e) {
        return get_class($e) . ': ' . $e->getMessage();
    }
};
$load = $names(Vips::loadableFormats());
$save = $names(Vips::savableFormats());
$result = ['pid' => getmypid(), 'load' => $load, 'save' => $save];
if ($_GET['w'] === 'start') {
    $checks = [
        'pool INI' => ini_get('libvips.loaders') === 'jpeg' && ini_get('libvips.savers') === 'jpeg',
        'load' => $load === ['jpeg'],
        'save' => $save === ['jpeg'],
    ];
} elseif ($_GET['w'] === 'widened-jxl') {
    $result['fromString'] = $refusal(static fn() => Image::fromString(file_get_contents("$images/quad.jxl")));
    $checks = [
        'request INI' => ini_get('libvips.loaders') === 'jpeg,jxl' && ini_get('libvips.allow_untrusted_loaders') === 'jxl',
        'load' => $load === ['jpeg'],
        'fromString' => $result['fromString'] === "Format jxl is enabled by {$_SERVER['EXPECT_SETTINGS']} "
            . 'for this request but was not enabled when libvips started in this process',
    ];
} else {
    $png = file_get_contents("$images/quad.png");
    $jpeg = Image::fromString(file_get_contents("$images/quad.jpg"));
    $result['fromString'] = $refusal(static fn() => Image::fromString($png));
    $result['writeToString'] = $refusal(static fn() => $jpeg->writeToString(Format::Png));
    $checks = [
        'request INI' => ini_get('libvips.loaders') === 'jpeg,png' && ini_get('libvips.savers') === 'jpeg,png',
        'load' => $load === ['jpeg'],
        'save' => $save === ['jpeg'],
        'fromString' => $result['fromString'] === 'Format png is enabled by libvips.loaders for this request '
            . 'but was not enabled when libvips started in this process',
        'writeToString' => $result['writeToString'] === 'Format png is enabled by libvips.savers for this request '
            . 'but was not enabled when libvips started in this process',
    ];
}
$result['checks'] = $checks;
if (in_array(false, $checks, true)) {
    $result['error'] = 'policy mismatch';
}
echo json_encode($result);
PHP
	# JXL input: none (skip that case, a clean "0"), or whether libvips flags jxlload as untrusted, which
	# decides the settings the refusal names. Any other probe output, or a probe that exits non-zero, is a
	# failure, not a skip: a failed probe gets its exit status appended, so it can never read as a count.
	jxl_count() {
		local out rc=0
		out="$("$php" -n -c /dev/null -d opcache.enable_cli=0 -d "extension=$root/modules/libvips.so" \
			-d libvips.loaders=jxl "$@" -r 'echo count(Vips\Vips::loadableFormats());' 2>&1)" || rc=$?
		if [ "$rc" -ne 0 ]; then
			printf '%s (exit %s)' "$out" "$rc"
		else
			printf '%s' "$out"
		fi
	}
	jxl_settings=
	opted_in="$(jxl_count -d libvips.allow_untrusted_loaders=jxl)"
	plain="$(jxl_count)"
	if [ "$opted_in" = 1 ] && [ "$plain" = 1 ]; then
		jxl_settings=libvips.loaders
	elif [ "$opted_in" = 1 ] && [ "$plain" = 0 ]; then
		jxl_settings='libvips.loaders and libvips.allow_untrusted_loaders'
	elif [ "$opted_in" = 0 ] && [ "$plain" = 0 ]; then
		if [ "${FPM_POLICY_REQUIRE_JXL:-0}" = 1 ]; then
			echo "FAIL: FPM_POLICY_REQUIRE_JXL=1, but this libvips has no JXL input" >&2
			exit 1
		fi
	else
		echo "FAIL: the JXL probe failed or printed something other than a count:" >&2
		printf 'with libvips.allow_untrusted_loaders=jxl: %s\nwithout: %s\n' "$opted_in" "$plain" >&2
		exit 1
	fi
	start_fpm same-worker
	status=0
	sock="unix://$tmp/same-worker.sock"
	# The first request starts libvips under the pool's policy; the next ones widen it.
	start="$("$php" -n scripts/fcgi-get.php "$sock" "$tmp/check.php" start 1)" || status=1
	echo "start: $start"
	widened="$("$php" -n scripts/fcgi-get.php "$sock" "$tmp/check.php" widened 2 \
		"PHP_ADMIN_VALUE=libvips.loaders=jpeg,png
libvips.savers=jpeg,png")" || status=1
	echo "widened: $widened"
	if [ -n "$jxl_settings" ]; then
		jxl="$("$php" -n scripts/fcgi-get.php "$sock" "$tmp/check.php" widened-jxl 1 \
			"PHP_ADMIN_VALUE=libvips.loaders=jpeg,jxl
libvips.allow_untrusted_loaders=jxl" "EXPECT_SETTINGS=$jxl_settings")" || status=1
		echo "widened-jxl: $jxl"
	else
		jxl='{"ok":1,"bad":0,"pids":{}}'
		echo "widened-jxl: skipped, this libvips has no JXL input"
	fi
	printf '%s\n%s\n%s\n' "$start" "$widened" "$jxl" | "$php" -n -r '
		[$start, $widened, $jxl] = array_map(fn($l) => json_decode($l, true), file("php://stdin"));
		$pids = array_keys($start["pids"] + $widened["pids"] + $jxl["pids"]);
		exit($start["ok"] === 1 && $widened["ok"] === 2 && $jxl["ok"] === 1 && count($pids) === 1 ? 0 : 1);
	' || { echo "FAIL: the requests did not all succeed in one worker" >&2; status=1; }
	# Every refusal's warning counts: the process must log exactly one, from the first refusal.
	warnings="$(grep -c 'PHP Warning: .*was not enabled when libvips started in this process' \
		"$tmp/php-errors.log" 2>/dev/null || true)"
	first='PHP Warning:  Vips\Image::fromString(): Format png is enabled by libvips.loaders for this request but was not enabled when libvips started in this process'
	echo "E_WARNING lines: ${warnings:-0}"
	cat "$tmp/php-errors.log" 2>/dev/null || true
	if [ "${warnings:-0}" != 1 ] || ! grep -qF "$first" "$tmp/php-errors.log"; then
		echo "FAIL: expected exactly one E_WARNING for the process, from the first refusal" >&2
		status=1
	fi
	exit "$status"
fi

cat >"$tmp/php.ini" <<INI
extension=$root/modules/libvips.so
libvips.loaders=jpeg,png,jxl
libvips.savers=jpeg,png
libvips.allow_untrusted_loaders=jxl
libvips.max_eval_time=15
libvips.fail_on=truncated
INI
cat >"$tmp/fpm.conf" <<CONF
[global]
error_log = $tmp/fpm.log
[restricted]
listen = $tmp/restricted.sock
pm = static
pm.max_children = 1
php_admin_value[libvips.loaders] = jpeg
php_admin_value[libvips.savers] = jpeg
php_admin_value[libvips.max_eval_time] = 10
php_admin_value[libvips.fail_on] = error
[clear-opt-in]
listen = $tmp/clear-opt-in.sock
pm = static
pm.max_children = 1
php_admin_value[libvips.allow_untrusted_loaders] = ""
CONF
cat >"$tmp/check.php" <<'PHP'
<?php
use Vips\Vips;
$names = static fn(array $formats): array => array_column($formats, 'value');
$load = $names(Vips::loadableFormats());
$save = $names(Vips::savableFormats());
$restricted = in_array('restricted', explode(',', $_GET['w']), true);
$time = $restricted ? '10' : '15';
$fail = $restricted ? 'error' : 'truncated';
$before = [ini_get('libvips.max_eval_time'), ini_get('libvips.fail_on')];
$checks = [
    'load' => $load === ($restricted ? ['jpeg'] : ['jpeg', 'png']),
    'save' => $save === ($restricted ? ['jpeg'] : ['jpeg', 'png']),
    'pool INI' => $restricted
        ? ini_get('libvips.loaders') === 'jpeg' && ini_get('libvips.savers') === 'jpeg'
        : ini_get('libvips.allow_untrusted_loaders') === '',
    'time' => ini_get('libvips.max_eval_time') === $time
        && ini_set('libvips.max_eval_time', '120') === false
        && ini_set('libvips.max_eval_time', '5') === ($restricted ? false : $time),
    'fail_on' => ini_get('libvips.fail_on') === $fail
        && ini_set('libvips.fail_on', 'none') === false
        && ini_set('libvips.fail_on', 'warning') === ($restricted ? false : $fail),
];
$result = ['pid' => getmypid(), 'load' => $load, 'save' => $save, 'before' => $before, 'checks' => $checks];
if (in_array(false, $checks, true)) {
    $result['error'] = 'policy mismatch';
}
echo json_encode($result);
PHP
if [ "$("$php" -n -c /dev/null -d opcache.enable_cli=0 -d "extension=$root/modules/libvips.so" \
	-d libvips.loaders=jxl -d libvips.allow_untrusted_loaders=jxl \
	-r 'echo count(Vips\Vips::loadableFormats());')" != 1 ]; then
	echo 'FAIL: this check requires a build with JXL input available when opted in' >&2
	exit 1
fi
start_fpm restricted clear-opt-in
status=0
for pool in restricted clear-opt-in; do
	res="$("$php" -n scripts/fcgi-get.php "unix://$tmp/$pool.sock" "$tmp/check.php" "$pool" 2)" || status=1
	echo "$pool: $res"
	printf '%s' "$res" | "$php" -n -r '
		$r = json_decode(stream_get_contents(STDIN), true);
		exit($r["ok"] === 2 && array_values($r["pids"]) === [2] ? 0 : 1);
	' || status=1
done
exit "$status"
