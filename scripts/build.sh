#!/usr/bin/env bash
# Build the extension against a Homebrew PHP: scripts/build.sh 8.5
set -euo pipefail
ver="${1:?usage: scripts/build.sh <8.x>}"
prefix="/opt/homebrew/opt/php@${ver}"
for t in phpize php-config php; do
	[ -x "$prefix/bin/$t" ] || { echo "missing $prefix/bin/$t" >&2; exit 2; }
done
root="$(cd "$(dirname "$0")/.." && pwd)"
cd "$root"
export PATH="$prefix/bin:$PATH"
stamp=.build-php-version
# vips.pc requires Homebrew's keg-only libarchive, which pkg-config cannot see by default.
d="/opt/homebrew/opt/libarchive/lib/pkgconfig"
[ -d "$d" ] && export PKG_CONFIG_PATH="$d${PKG_CONFIG_PATH:+:$PKG_CONFIG_PATH}"

if [ ! -f Makefile ] || [ config.m4 -nt Makefile ] || [ Makefile.frag -nt Makefile ] || [ "$(cat "$stamp" 2>/dev/null || true)" != "$ver" ]; then
	# Different PHP (or first build): drop all previous build state.
	if [ -f config.m4 ]; then
		"$prefix/bin/phpize" --clean >/dev/null 2>&1 || true
	fi
	rm -rf .libs modules autom4te.cache build src/.libs
	find . -path ./.git -prune -o \( -name '*.lo' -o -name '*.o' -o -name '*.dep' -o -name '*.la' \) -type f -print0 | xargs -0 rm -f
	rm -f Makefile Makefile.fragments Makefile.objects config.h config.h.in config.log \
		config.nice config.status configure configure.ac libtool run-tests.php "$stamp"
	"$prefix/bin/phpize"
	./configure --with-php-config="$prefix/bin/php-config" --with-libvips
	echo "$ver" >"$stamp"
fi
make -j"$(sysctl -n hw.ncpu 2>/dev/null || echo 4)" EXTRA_CFLAGS="${EXTRA_CFLAGS:-}"
