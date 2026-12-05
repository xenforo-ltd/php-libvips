#!/usr/bin/env bash
# Build docker/<name>.Dockerfile and run the phpt suite inside it: scripts/docker-test.sh ubuntu-22.04
#
# The checkout is mounted read-only; the files git tracks (plus new, unignored ones) are copied into
# the container's work dir, so no build artefact is ever written to the host. The exit status is the
# test run's. Extra arguments are passed to run-tests as TESTS (default: tests). DOCKER_TEST_SHARD=k/n
# runs only every nth test file, starting from the kth, so CI can split a slow image across n jobs.
#
#   valgrind: run-tests -m (USE_ZEND_ALLOC=0), docker/valgrind.supp; any valgrind error or
#             definitely-lost block makes the test LEAK, which fails the run.
#   asan:     ASan + UBSan PHP 8.5 debug build. Pass 1: USE_ZEND_ALLOC=0 with LeakSanitizer.
#             Pass 2: Zend MM on, so the debug build's own leak reporter checks every test.
#
# Failing tests print their diff in the log (--show-diff). DOCKER_TEST_OUT=<dir> (outside the checkout)
# receives the .diff/.out/.mem/.log files of failures; asan's passes go to pass1/ and pass2/, since
# run-tests deletes a test's old files when it runs the test again. They are copied out of the stopped
# container with docker cp, not through a bind mount: the images' test users have uids of their own
# (54321 and up), which cannot write to a directory the caller owns.
# VIPS_TEST_TIME_FACTOR scales the absolute time bounds of the timing tests on slow builds, and
# VIPS_TEST_REQUIRE_LEAK_GATE=1 makes test 105 fail (not skip) where libvips' leak report is unseen.
# A VIPS_TEST_TIME_FACTOR set by the caller replaces the image's default (valgrind 20, asan 3).
# EXTRA_CFLAGS augments the build flags. VIPS_TEST_REQUIRE_* selects required PHPT capabilities.
# DOCKER_TEST_REQUIRE_NO_SKIPS=1 also fails a plain test run with any skipped test.
# Containers carry a unique php-libvips-test.run=<token> label. Use the token printed on interruption
# to remove any late arrivals: docker ps -aq --filter label=php-libvips-test.run=<token> | xargs -r docker rm -f
set -euo pipefail
name="${1:?usage: scripts/docker-test.sh <name> [tests...]}"
shift
root="$(cd "$(dirname "$0")/.." && pwd)"
dockerfile="$root/docker/$name.Dockerfile"
[ -f "$dockerfile" ] || { echo "no such image: $dockerfile" >&2; exit 2; }
image="php-libvips-test:$name"
tests="${*:-tests}"
if [ -n "${DOCKER_TEST_SHARD:-}" ]; then
	if [ $# -gt 0 ]; then
		echo "DOCKER_TEST_SHARD can't be combined with test arguments" >&2
		exit 2
	fi
	if ! [[ "$DOCKER_TEST_SHARD" =~ ^([1-9][0-9]*)/([1-9][0-9]*)$ ]] || ((BASH_REMATCH[1] > BASH_REMATCH[2])); then
		echo "DOCKER_TEST_SHARD must be k/n with 1 <= k <= n, not $DOCKER_TEST_SHARD" >&2
		exit 2
	fi
	tests="$(cd "$root" && printf '%s\n' tests/*.phpt | LC_ALL=C sort |
		awk -v k="${BASH_REMATCH[1]}" -v n="${BASH_REMATCH[2]}" '(NR - 1) % n == k - 1' | tr '\n' ' ')"
	echo "Shard $DOCKER_TEST_SHARD: $(wc -w <<<"$tests" | tr -d ' ') test files"
fi

# docker buildx build uses the builder selected with docker buildx use (CI's layer-caching one), which
# plain docker build ignores; --load puts the image where docker run finds it whatever the builder.
build=(docker build)
if docker buildx version >/dev/null 2>&1; then
	build=(docker buildx build --load)
fi
"${build[@]}" -t "$image" -f "$dockerfile" "$root/docker"

env_args=(-e NO_INTERACTION=1 -e REPORT_EXIT_STATUS=1 -e VIPS_TEST_REQUIRE_LEAK_GATE=1 -e TESTS="$tests")
for var in EXTRA_CFLAGS DOCKER_TEST_REQUIRE_NO_SKIPS DOCKER_TEST_GETENV_TRACE ${!VIPS_TEST_REQUIRE_@}; do
	if [ -n "${!var:-}" ]; then
		env_args+=(-e "$var")
	fi
done
cflags="-O2 -g -Werror"
mode=plain
time_factor=
case "$name" in
valgrind)
	mode=valgrind
	cflags="-O1 -g -Werror"
	time_factor=20
	;;
asan)
	mode=asan
	cflags="-O1 -g -Werror -fno-omit-frame-pointer -fsanitize=address,undefined -fno-sanitize-recover=undefined"
	time_factor=3
	;;
esac
time_factor="${VIPS_TEST_TIME_FACTOR:-$time_factor}"
if [ -n "$time_factor" ]; then
	env_args+=(-e VIPS_TEST_TIME_FACTOR="$time_factor")
fi
run_args=()
case "$mode" in
valgrind | asan)
	# LeakSanitizer stops the process with ptrace to scan it; valgrind does not need it, but it is
	# harmless there.
	run_args=(--cap-add=SYS_PTRACE)
	;;
esac

# Runs inside the container, as the unprivileged user the images create.
read -r -d '' inner <<'SH' || true
set -euo pipefail
git config --global --add safe.directory /src
mkdir -p "$HOME/work"
git -C /src ls-files -z --cached --others --exclude-standard \
	| (cd /src && tar --null --files-from=- -cf -) | tar -xf - -C "$HOME/work"
cd "$HOME/work"
echo "PHP $(php -r 'echo PHP_VERSION;'), libvips $(pkg-config --modversion vips), $(uname -m)"
phpize >/dev/null
./configure --with-libvips CFLAGS="$CFLAGS" LDFLAGS="${LDFLAGS:-}" >/dev/null
make -j"$(nproc)" EXTRA_CFLAGS="${EXTRA_CFLAGS:-}" >/dev/null
if [ "${DOCKER_TEST_GETENV_TRACE:-0}" = 1 ]; then
	exec scripts/getenv-trace.sh --in-container
fi
# run-tests looks for the extensions a test needs (--EXTENSIONS--) in modules/ only; offer the
# distro's shared posix, gettext and pcntl there too (the environment tests use them).
for ext in posix gettext pcntl; do
	so="$(php-config --extension-dir)/$ext.so"
	if [ -f "$so" ] && ! php -n -m | grep -qx "$ext"; then ln -sf "$so" modules/; fi
done
if command -v php-cgi >/dev/null; then export TEST_PHP_CGI_EXECUTABLE="$(command -v php-cgi)"; fi
php -n -d extension="$PWD/modules/libvips.so" -r 'echo "loaders: ", implode(",", array_map(fn ($f) => $f->value, Vips\Vips::loadableFormats())), "\nsavers: ", implode(",", array_map(fn ($f) => $f->value, Vips\Vips::savableFormats())), "\n";'
# Copies the failure files of the run just finished to ~/out/$1, which the caller copies out.
collect() {
	if [ "${COLLECT:-0}" = 1 ]; then
		mkdir -p "$HOME/out/$1"
		find tests -maxdepth 1 \( -name '*.diff' -o -name '*.out' -o -name '*.mem' -o -name '*.log' \) -exec cp {} "$HOME/out/$1/" \;
	fi
}
status=0
case "$MODE" in
valgrind)
	export VALGRIND_OPTS="--suppressions=$HOME/work/docker/valgrind.supp --leak-check=full --show-leak-kinds=definite --errors-for-leak-kinds=definite --num-callers=40"
	# Under valgrind, run-tests gives each test 300 seconds and ignores --set-timeout. 098, 100 and 104
	# take longer on GitHub's 4-CPU runners, so make it honour --set-timeout (TEST_TIMEOUT) here too.
	grep -qF '$timeout = $valgrind ? 300 : ($env['"'"'TEST_TIMEOUT'"'"'] ?? 60);' run-tests.php ||
		{ echo "run-tests.php's timeout line has changed; update scripts/docker-test.sh" >&2; exit 2; }
	sed -i 's/\$timeout = \$valgrind ? 300 : (\$env\[.TEST_TIMEOUT.\] ?? 60);/$timeout = $env["TEST_TIMEOUT"] ?? ($valgrind ? 300 : 60);/' run-tests.php
	USE_ZEND_ALLOC=0 make test TESTS="$TESTS" TEST_PHP_ARGS="-m --show-mem --show-diff -j$(nproc) --set-timeout 900" || status=$?
	collect .
	;;
asan)
	export ASAN_OPTIONS="detect_leaks=1:abort_on_error=0:symbolize=1"
	export UBSAN_OPTIONS="halt_on_error=1:print_stacktrace=1"
	export LSAN_OPTIONS="suppressions=$HOME/work/docker/lsan.supp:print_suppressions=0"
	echo "=== pass 1: ASan + UBSan + LeakSanitizer, USE_ZEND_ALLOC=0"
	USE_ZEND_ALLOC=0 make test TESTS="$TESTS" TEST_PHP_ARGS=--show-diff || status=$?
	collect pass1
	echo "=== pass 2: debug PHP leak reporter (Zend MM on)"
	ASAN_OPTIONS="detect_leaks=0" USE_ZEND_ALLOC=1 make test TESTS="$TESTS" TEST_PHP_ARGS=--show-diff || status=$?
	collect pass2
	;;
*)
	log="$(mktemp)"
	make test TESTS="$TESTS" TEST_PHP_ARGS=--show-diff | tee "$log" || status=$?
	if [ "${DOCKER_TEST_REQUIRE_NO_SKIPS:-0}" = 1 ] && [ "$status" = 0 ] &&
		! grep -Eq '^Tests skipped[[:space:]]+:[[:space:]]+0[[:space:]]' "$log"; then
		echo "docker-test: expected a test summary with zero skips" >&2
		status=1
	fi
	# run-tests skips a test whose --EXTENSIONS-- cannot load before its SKIPIF can fail it.
	if [ "${VIPS_TEST_REQUIRE_GETTEXT:-0}" = 1 ] &&
		grep -E 'SKIP.*\[tests/(045b-write-wrapper-lookup-rebind|116[b-d]-gettext-[a-z-]+)\.phpt\]' "$log" >&2; then
		echo "docker-test: VIPS_TEST_REQUIRE_GETTEXT=1, but a gettext test was skipped" >&2
		status=1
	fi
	rm -f "$log"
	collect .
	;;
esac
exit "$status"
SH

# Where to copy the .diff/.out/.mem/.log files of failed tests (must be outside the checkout): from the
# test user's ~/out in the stopped container, which is then removed.
if [ -n "${DOCKER_TEST_OUT:-}" ]; then
	mkdir -p "$DOCKER_TEST_OUT"
	env_args+=(-e COLLECT=1)
fi
run_label="php-libvips-test.run=$(od -An -N16 -tx1 /dev/urandom | tr -d '[:space:]')"
state="$(mktemp -d)"
cidfile="$state/cid"
# shellcheck disable=SC2329 # Called by the EXIT trap.
cleanup() {
	local polls="${1:-1}" poll id ids found=0 empty=0
	if [ -s "$cidfile" ]; then
		id="$(cat "$cidfile")"
		docker rm -f "$id" >/dev/null 2>&1 || true
	fi
	# The daemon can register a container after the interrupted CLI has exited.
	for ((poll = 1; poll <= polls; poll++)); do
		if ! ids="$(docker ps -aq --filter "label=$run_label")"; then
			empty=0
		elif [ -n "$ids" ]; then
			found=1
			empty=0
			while IFS= read -r id; do
				docker rm -f "$id" >/dev/null 2>&1 || true
			done <<< "$ids"
		elif [ "$found" -eq 1 ]; then
			empty=$((empty + 1))
			if [ "$empty" -eq 2 ]; then
				break
			fi
		fi
		if [ "$poll" -lt "$polls" ]; then
			sleep 0.25
		fi
	done
	if [ "$polls" -gt 1 ]; then
		printf 'docker-test: if a container appears later, run: docker ps -aq --filter label=%s | xargs -r docker rm -f\n' "$run_label" >&2
	fi
	rm -rf "$state"
}
interrupt() {
	local status="$1" child="${2:-}" signal="${3:-TERM}"
	local id
	trap '' INT TERM
	trap 'cleanup 13' EXIT # Query immediately, then every 0.25 s for up to 3 s.
	# Wait for the interrupted CLI before the EXIT trap checks the CID and run label.
	if [ -n "$child" ]; then
		kill -s "$signal" "$child" 2>/dev/null || true
		wait "$child" 2>/dev/null || true
	fi
	if [ -s "$cidfile" ]; then
		id="$(cat "$cidfile")"
		docker stop -t 1 "$id" >/dev/null 2>&1 || true
	fi
	exit "$status"
}
trap 'cleanup' EXIT
trap 'interrupt 130' INT
trap 'interrupt 143' TERM

run_docker() {
	local signal="$1" child interrupted=0 status=0
	shift
	# Defer interrupts until the background CLI's PID is available.
	trap 'interrupted=130' INT
	trap 'interrupted=143' TERM
	docker "$@" &
	child=$!
	trap 'interrupt 130 "$child" "$signal"' INT
	trap 'interrupt 143 "$child" "$signal"' TERM
	if [ "$interrupted" -ne 0 ]; then
		interrupt "$interrupted" "$child" "$signal"
	fi
	wait "$child" || status=$?
	trap 'interrupt 130' INT
	trap 'interrupt 143' TERM
	return "$status"
}

run_docker TERM create --cidfile "$cidfile" --label "$run_label" --init ${run_args[@]+"${run_args[@]}"} \
	-v "$root:/src:ro" "${env_args[@]}" -e MODE="$mode" -e CFLAGS="$cflags" \
	"$image" bash -c "$inner" >/dev/null
container="$(cat "$cidfile")"
status=0
# The attached CLI forwards TERM to the container. Kill the CLI, then stop the container ourselves.
run_docker KILL start -a "$container" || status=$?
if [ -z "${DOCKER_TEST_OUT:-}" ]; then
	exit "$status"
fi
if ! home="$(docker inspect --format '{{.Config.WorkingDir}}' "$container")"; then
	echo "docker-test: unable to inspect container for failure files" >&2
elif ! docker cp "$container:$home/out/." "$DOCKER_TEST_OUT/" 2>/dev/null; then
	echo "docker-test: unable to copy failure files (there may be none)" >&2
fi
exit "$status"
