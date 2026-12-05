#!/usr/bin/env bash
# Trace library getenv() calls outside the startup-environment window.
set -euo pipefail
[ "$#" = 1 ] || { echo "usage: scripts/getenv-trace.sh <image>" >&2; exit 2; }
cd "$(dirname "$0")/.."
if [ "$1" != --in-container ]; then
	DOCKER_TEST_GETENV_TRACE=1 EXTRA_CFLAGS="${EXTRA_CFLAGS:+$EXTRA_CFLAGS }-DPHP_VIPS_TEST_TRACE_MARKER" \
		exec scripts/docker-test.sh "$1"
fi

tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
cc -O2 -Wall -Wextra -Werror -shared -fPIC -o "$tmp/getenv-logger.so" tests/tools/getenv-logger.c -ldl

# As in vips_test_preload_env(), preload the extension too so PHP's RTLD_DEEPBIND cannot
# bind its dependencies' getenv() to libc ahead of the logger. Only names go into the trace.
extension="$PWD/modules/libvips.so"
trace_workload() {
	PHP_VIPS_TEST_TRACE_POST_RESTORE="$1" GETENV_TRACE_FD=3 LD_PRELOAD="$tmp/getenv-logger.so:$extension" \
		php -n -d "extension=$extension" -d libvips.allow_untrusted_loaders=avif,jxl \
		tests/tools/getenv-workload.php 3>"$tmp/trace"
}

outside_reads() {
	awk '
		$0 == "PHP_VIPS_ENV_INSTALLED" {
			if (phase != 0) bad = 1
			phase = 1
			next
		}
		$0 == "PHP_VIPS_ENV_RESTORED" {
			if (phase != 1) bad = 1
			phase = 2
			next
		}
		phase == 1 && $0 == "VIPSHOME" { startup = 1 }
		phase == 0 { print "pre-install " $0 }
		phase == 2 { print; reads++ }
		END {
			if (bad || phase != 2 || !startup || !reads) {
				print "getenv-trace: expected one ordered marker pair, VIPSHOME inside, and reads after restore" > "/dev/stderr"
				exit 1
			}
		}
	' "$tmp/trace" | LC_ALL=C sort -u >"$tmp/observed"
	LC_ALL=C comm -23 "$tmp/observed" "$tmp/allowed" >"$tmp/unexpected"
}

check_trace() {
	if [ -s "$tmp/unexpected" ]; then
		echo "getenv-trace: unexpected environment reads outside the startup window:" >&2
		cat "$tmp/unexpected" >&2
		return 1
	fi
}

# Accept bare names only if the extension checks them in php_vips_env_guard().
awk '
	FNR == NR {
		if (/^static const char \*const env_vars\[\] = \{$/) in_guard = 1
		if (/^};$/) in_guard = 0
		if (in_guard && /^[[:space:]]+"[A-Za-z_][A-Za-z_0-9]*",$/) {
			split($0, field, "\"")
			guarded[field[2]] = 1
		}
		next
	}
	/^[[:space:]]*(#|$)/ { next }
	$1 !~ /^[A-Za-z_][A-Za-z_0-9]*$/ ||
		(NF > 1 && ($2 != "#" || NF < 3)) ||
		($3 == "pre-install:" && NF < 4) ||
		(!($1 in guarded) && NF == 1) {
		print "getenv-trace: invalid or unjustified allowlist entry: " $0 > "/dev/stderr"
		bad = 1
		next
	}
	{
		print "pre-install " $1
		if ($3 != "pre-install:") print $1
	}
	END { exit bad }
' src/env.c tests/tools/getenv-allowlist.txt | LC_ALL=C sort -u >"$tmp/allowed"

trace_workload 0
outside_reads
echo "Environment reads outside the startup window:"
cat "$tmp/observed"
check_trace

trace_workload 1 >/dev/null
outside_reads
if check_trace 2>/dev/null || [ "$(cat "$tmp/unexpected")" != PHP_VIPS_POST_RESTORE_PROBE ]; then
	echo "getenv-trace: expected the post-restore probe to be the only unlisted read" >&2
	cat "$tmp/unexpected" >&2
	exit 1
fi
echo "getenv-trace: detected the unlisted post-restore probe"
