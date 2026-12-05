#!/usr/bin/env bash
# PHP-FPM compatibility check.
#   scripts/fpm-check.sh [requests]   Docker: 10000 requests by default (multiple of 500, at least 4000)
#   scripts/fpm-check.sh --herd       macOS: Herd's (or Homebrew's) php-fpm, 1 info + 200 workload requests
#
# Docker mode builds docker/fpm (Ubuntu 26.04, distro PHP-FPM, extension installed by PIE), runs it behind
# nginx with ffi.enable=false and the default zend.max_allowed_stack_size, drives it with oha at
# concurrency 8, and fails on: a workload that does not return the expected output, any non-200 response,
# a replaced worker, workers that never start libvips threads, or a per-worker RSS that keeps growing
# (projects to 5% growth or more and does not fall across the run). Idempotent: always brings the stack down. Needs docker (compose, buildx) and python3.
#
# Herd mode runs a private php-fpm in the foreground with clear_env=yes and no LANG, which crashed the
# first libvips call in a worker on macOS before the extension set a fallback locale. Skips (exit 0) when
# there is no Herd php85-fpm or Homebrew php@8.5 php-fpm, or no Homebrew php@8.5 phpize to build the
# module. Needs php (CLI) and python3.
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
fail() { echo "FAIL: $*" >&2; failed=1; }
failed=0
py() { python3 -I -c "$@"; }

# Files git tracks plus new, unignored ones, minus any deleted in the working tree.
export_tree() {
	(cd "$root" && git ls-files -z --cached --others --exclude-standard | while IFS= read -r -d '' f; do
		if [ -e "$f" ]; then printf '%s\0' "$f"; fi
	done | tar --null -T - -cf -) | tar -xf - -C "$1"
}

herd_check() {
	local fpm="$HOME/Library/Application Support/Herd/bin/php85-fpm" brew=/opt/homebrew/opt/php@8.5
	[ -x "$fpm" ] || fpm="$brew/sbin/php-fpm"
	if [ ! -x "$fpm" ]; then
		echo "SKIP: neither Herd's php85-fpm nor Homebrew's php@8.5 php-fpm is installed"
		exit 0
	fi
	if [ ! -x "$brew/bin/phpize" ]; then
		echo "SKIP: Homebrew's php@8.5 (phpize) is needed to build the libvips.so that $fpm loads"
		exit 0
	fi
	local t port src fpmpid=""
	t="$(mktemp -d /tmp/fpm-herd.XXXXXX)"
	src="$t/src"
	mkdir "$src"
	export_tree "$src"
	trap '[ -n "$fpmpid" ] && { kill "$fpmpid"; wait "$fpmpid"; } 2>/dev/null; rm -rf "$t"' EXIT
	local d="/opt/homebrew/opt/libarchive/lib/pkgconfig"
	[ -d "$d" ] && export PKG_CONFIG_PATH="$d${PKG_CONFIG_PATH:+:$PKG_CONFIG_PATH}"
	(cd "$src" && "$brew/bin/phpize" && ./configure --with-php-config="$brew/bin/php-config" && make -j4) >"$t/build.log" 2>&1 \
		|| { tail -20 "$t/build.log"; echo "FAIL: build" >&2; exit 1; }
	port=$((19000 + RANDOM % 1000))
	mkdir -p "$t/app/images"
	cp "$root/docker/fpm/app/index.php" "$t/app/"
	cp "$root/tests/images/orient-6.jpg" "$root/tests/images/anim.gif" "$t/app/images/"
	printf 'extension=%s/modules/libvips.so\nffi.enable=false\n' "$src" >"$t/php.ini"
	# clear_env is left at its default (yes) and the master gets no LANG either.
	printf '[global]\nerror_log = %s/fpm.log\ndaemonize = no\n[www]\nlisten = 127.0.0.1:%s\npm = static\npm.max_children = 2\ncatch_workers_output = yes\n' "$t" "$port" >"$t/fpm.conf"
	env -i PATH=/usr/bin:/bin "$fpm" -n -c "$t/php.ini" -y "$t/fpm.conf" -F >"$t/out.log" 2>&1 &
	fpmpid=$!
	local before after res
	for _ in $(seq 20); do
		before="$(pgrep -P "$fpmpid" | sort -n | tr '\n' ' ' || true)"
		[ "$(wc -w <<<"$before")" -eq 2 ] && break
		sleep 0.5
	done
	[ "$(wc -w <<<"$before")" -eq 2 ] || { cat "$t/out.log" "$t/fpm.log"; echo "FAIL: FPM did not start" >&2; exit 1; }
	res="$(php "$root/scripts/fcgi-get.php" "$port" "$t/app/index.php" info 1)" || fail "info request failed"
	echo "info: $res"
	printf '%s' "$res" | py 'import json,sys; i=json.load(sys.stdin)["first"]; sys.exit(0 if i["sapi"]=="fpm-fcgi" and i["ffi.enable"] in ("","0") and i["zend.max_allowed_stack_size"]=="0" else 1)' \
		|| fail "info shows unexpected FPM settings"
	res="$(php "$root/scripts/fcgi-get.php" "$port" "$t/app/index.php" avatar,gif,webp,avif 200)" || fail "requests failed: $res"
	echo "200 workload requests: $res"
	after="$(pgrep -P "$fpmpid" | sort -n | tr '\n' ' ' || true)"
	[ "$before" = "$after" ] || fail "worker PIDs changed: $before -> $after"
	if grep -Eq 'exited on signal|exited with code' "$t/fpm.log"; then
		fail "FPM logged a worker exit"; grep -E 'exited' "$t/fpm.log" >&2
	fi
	[ "$failed" -eq 0 ] && echo "PASS: FPM at $fpm, 1 info + 200 workload requests, 0 failures, workers unchanged ($before)"
	exit "$failed"
}

[ "${1:-}" = "--herd" ] && herd_check

total="${1:-10000}"
batch=500
case "$total" in ''|*[!0-9]*) echo "requests must be a number" >&2; exit 2 ;; esac
{ [ "$total" -ge 4000 ] && [ $((total % batch)) -eq 0 ]; } || { echo "requests must be at least 4000 and a multiple of $batch" >&2; exit 2; }
date="$(date +%F)"
# Per-worker RSS samples are kept on success; FPM_RSS_OUT chooses where.
rss_out="${FPM_RSS_OUT:-${TMPDIR:-/tmp}/libvips-fpm-rss-$date.csv}"

ctx="$(mktemp -d)"
csv="$ctx/rss.csv"
export FPM_CTX="$ctx/build"
compose=(docker compose -f "$root/docker/fpm/compose.yaml")
cleanup() {
	"${compose[@]}" --profile load down -v --remove-orphans >/dev/null 2>&1 || true
	rm -rf "$ctx"
}
trap cleanup EXIT

mkdir -p "$ctx/build/src"
export_tree "$ctx/build/src"
cp "$root/docker/fpm/Dockerfile" "$ctx/build/Dockerfile"

"${compose[@]}" --profile load down -v --remove-orphans >/dev/null 2>&1 || true
"${compose[@]}" up -d --build php nginx

# 127.0.0.1, not localhost: busybox wget tries ::1 first and nginx listens on IPv4 only.
get() { "${compose[@]}" exec -T nginx wget -qO- "http://127.0.0.1/$1"; }
pids() { "${compose[@]}" exec -T php pgrep -f 'php-fpm: pool www' | sort -n | tr '\n' ' '; }
# The status page is answered by FPM itself, so waiting on it starts no libvips.
for _ in $(seq 60); do get status >/dev/null 2>&1 && break; sleep 1; done
get status >/dev/null || { "${compose[@]}" logs; echo "FAIL: FPM never answered" >&2; exit 1; }

pids0="$(pids)"
[ "$(wc -w <<<"$pids0")" -eq 4 ] || fail "expected 4 workers, found: $pids0"
echo "workers at start: $pids0"

sample() { # sample <requests-done>: one CSV row per worker
	for p in $pids0; do
		"${compose[@]}" exec -T php awk -v n="$1" -v p="$p" '/^VmRSS:/{r=$2} /^Threads:/{t=$2} END{print n "," p "," r "," t}' "/proc/$p/status"
	done >>"$csv"
}
echo "requests,pid,vmrss_kb,threads" >"$csv"
sample 0
# No worker has served a PHP request yet, so none has started libvips: one thread each.
py 'import csv,sys; t=[int(r["threads"]) for r in csv.DictReader(open(sys.argv[1]))]; sys.exit(0 if t and set(t)=={1} else 1)' "$csv" \
	|| fail "workers already had extra threads before any image request: $(cut -d, -f4 "$csv" | tail -n +2 | tr '\n' ' ')"

# Probe each workload once and check its output, not just its status.
probe() { # probe <workload> <python expression over j (the decoded JSON)>
	local out
	out="$(get "?w=$1")" || { fail "workload $1 did not return 200"; return; }
	echo "$1: $out"
	printf '%s' "$out" | py 'import json,sys; j=json.load(sys.stdin); sys.exit(0 if eval(sys.argv[1]) else 1)' "$2" \
		|| fail "workload $1 returned unexpected output"
}
probe info 'j["sapi"]=="fpm-fcgi" and j["ffi.enable"] in ("","0") and j["zend.max_allowed_stack_size"]=="0" and j["libvips.concurrency"]=="0" and "webp" in j["savable"] and "avif" in j["savable"]'
probe avatar '[(s["width"],s["height"]) for s in j["sizes"]]==[(384,384),(96,96),(48,48)] and all(s["bytes"]>0 for s in j["sizes"])'
probe gif 'j["frames"]>1 and j["frames"]==j["input_frames"] and j["width"]==32 and j["bytes"]>0'
probe webp '(j["width"],j["height"],j["frames"])==(384,384,1) and j["bytes"]>0'
probe avif '(j["width"],j["height"],j["frames"])==(384,384,1) and j["bytes"]>0'
cli="$("${compose[@]}" exec -T php php -r 'var_dump(ini_get("ffi.enable"), ini_get("zend.max_allowed_stack_size"), extension_loaded("libvips"));' | tr '\n' ' ')"
echo "CLI: $cli"
case "$cli" in 'string(0) "" string(1) "0" bool(true) '*) ;; *) fail "unexpected CLI settings: $cli" ;; esac

done_n=0
while [ "$done_n" -lt "$total" ]; do
	out="$("${compose[@]}" run --rm -T oha -n "$batch" -c 8 --no-tui --output-format json --urls-from-file /urls.txt)"
	bad="$(printf '%s' "$out" | py 'import json,sys; d=json.load(sys.stdin)["statusCodeDistribution"]; print(sum(v for k,v in d.items() if k!="200"), sum(d.values()))')"
	set -- $bad
	{ [ "$1" -eq 0 ] && [ "$2" -eq "$batch" ]; } || fail "batch ending at $((done_n + batch)): $1 non-200 of $2 responses"
	done_n=$((done_n + batch))
	sample "$done_n"
	echo "$done_n requests done"
done

[ "$(pids)" = "$pids0" ] || fail "worker PIDs changed: $pids0 -> $(pids)"
logs="$("${compose[@]}" logs php 2>&1)"
if grep -Eq 'exited on signal|exited with code|SIGSEGV|SIGABRT' <<<"$logs"; then
	fail "FPM logged a worker exit"; grep -E 'exited|SIG' <<<"$logs" >&2
fi
status="$(get 'status?json')"
echo "pm.status: $status"
printf '%s' "$status" | py 'import json,sys; d=json.load(sys.stdin); sys.exit(0 if d["process manager"]=="static" and d["total processes"]==4 else 1)' || fail "pm.status shows an odd pool"

# libvips threading: every worker went from one thread to several (libvips' pool) once it served images.
py 'import csv,sys
rows=[r for r in csv.DictReader(open(sys.argv[1])) if int(r["requests"])>0]
t=[int(r["threads"]) for r in rows]; print("worker threads after load: min", min(t), "max", max(t)); sys.exit(0 if min(t)>1 else 1)' "$csv" \
	|| fail "a worker never started libvips threads"

# RSS trend per worker. Allocators move RSS in ~2 MB steps even when memory is stable, and one persistent
# step mid-run would fool a plain slope projection. A leak keeps growing, so a worker fails only if BOTH
# (1) the least-squares slope of the samples from request 1000 on, projected over the rest of the run,
# is 5% or more of the fitted RSS at request 1000, and (2) the median RSS never falls across each third of those
# samples (first <= middle <= last, not all equal), the last third by 2% or more over the first.
py 'import csv,sys,collections,statistics as st
total=int(sys.argv[2]); by=collections.defaultdict(list)
for r in csv.DictReader(open(sys.argv[1])):
    if int(r["requests"])>=1000: by[r["pid"]].append((int(r["requests"]),int(r["vmrss_kb"])))
bad=0
print("pid  rss@1000  rss@end  slope kB/1000req  projected growth  thirds (median kB)  verdict")
for pid,pts in sorted(by.items()):
    n=len(pts)
    if n<7: sys.exit("not enough samples for a trend ("+str(n)+" per worker, need 7: run at least 4000 requests)")
    mx=sum(x for x,_ in pts)/n; my=sum(y for _,y in pts)/n
    sxx=sum((x-mx)**2 for x,_ in pts); slope=sum((x-mx)*(y-my) for x,y in pts)/sxx
    fit=my+slope*(1000-mx); g=slope*(total-1000)/fit*100
    ys=[y for _,y in pts]; k=n//3
    t=[st.median(ys[:k]),st.median(ys[k:n-k]),st.median(ys[n-k:])]
    rising=t[0]<=t[1]<=t[2] and t[0]<t[2] and t[2]>=t[0]*1.02
    leak=g>=5 and rising; bad|=leak
    verdict="LEAK" if leak else "ok"
    print(f"{pid} {pts[0][1]} {pts[-1][1]} {slope*1000:+.1f} {g:+.2f}% {[int(v) for v in t]} {verdict}")
sys.exit(bad)' "$csv" "$total" || fail "a worker's RSS keeps growing (projected 5% or more over the run)"

if [ "$failed" -eq 0 ]; then
	mv "$csv" "$rss_out"
	echo "PASS: $total requests, 0 failures, workers unchanged ($pids0), RSS in $rss_out"
fi
exit "$failed"
