#!/usr/bin/env bash
# Prove that PIE installs the extension from this checkout: scripts/docker-pie.sh ubuntu-26.04
#
# Builds docker/<name>.Dockerfile (PHP, libvips-dev and the build tools), adds PIE on top
# (docker/pie.Dockerfile), installs xenforo/libvips from a local path repository holding the files git
# tracks (plus new, unignored ones) and checks that php -m lists libvips and Vips\Vips::version() works.
set -euo pipefail
name="${1:?usage: scripts/docker-pie.sh <name>}"
root="$(cd "$(dirname "$0")/.." && pwd)"
[ -f "$root/docker/$name.Dockerfile" ] || { echo "no such image: $root/docker/$name.Dockerfile" >&2; exit 2; }

build=(docker build)
if docker buildx version >/dev/null 2>&1; then
	build=(docker buildx build --load)
fi
"${build[@]}" -t "php-libvips-test:$name" -f "$root/docker/$name.Dockerfile" "$root/docker"

ctx="$(mktemp -d)"
trap 'rm -rf "$ctx"' EXIT
mkdir "$ctx/src"
(cd "$root" && git ls-files -z --cached --others --exclude-standard | tar --null -T - -cf -) | tar -xf - -C "$ctx/src"
cp "$root/docker/pie.Dockerfile" "$ctx/Dockerfile"
"${build[@]}" --progress=plain -t "php-libvips-pie:$name" --build-arg "BASE=php-libvips-test:$name" "$ctx"
