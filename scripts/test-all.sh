#!/usr/bin/env bash
# Run the suite on every supported PHP, stopping at the first failure.
set -uo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
for ver in 8.1 8.2 8.3 8.4 8.5 8.6; do
	echo "=== PHP $ver ==="
	if ! "$root/scripts/test.sh" "$ver"; then
		echo "FAILED on PHP $ver" >&2
		exit 1
	fi
done
echo "All PHP versions passed."
