#!/usr/bin/env bash
# Build and run the phpt suite: scripts/test.sh 8.5 [tests/001-loaded.phpt ...]
set -euo pipefail
ver="${1:?usage: scripts/test.sh <8.x> [tests...]}"
shift
root="$(cd "$(dirname "$0")/.." && pwd)"
cd "$root"
"$root/scripts/build.sh" "$ver"
prefix="/opt/homebrew/opt/php@${ver}"
export NO_INTERACTION=1
export REPORT_EXIT_STATUS=1
export TEST_PHP_EXECUTABLE="$prefix/bin/php"
if [ "$#" -gt 0 ]; then
	export TESTS="$*"
else
	export TESTS="tests"
fi
make test TESTS="$TESTS"
