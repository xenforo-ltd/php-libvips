# Valgrind memcheck over the suite: Ubuntu 26.04, PHP 8.5, libvips 8.18.
FROM ubuntu:26.04
ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update \
	&& apt-get install -y --no-install-recommends \
		build-essential pkg-config autoconf git ca-certificates valgrind libc6-dbg \
		php-dev php-cli php-cgi libvips-dev libvips-tools \
		$(apt-cache search --names-only '^libheif-plugin-(aomdec|aomenc|dav1d|libde265)$' | cut -d' ' -f1) \
	&& rm -rf /var/lib/apt/lists/*
# libimagequant 4 (Rust) quantises GIFs on a rayon thread pool: test 111c must run.
ENV VIPS_TEST_REQUIRE_RAYON=1
# A uid of its own (each image a different one: runners and other containers commonly use 1000 and
# 1001), as in the other Ubuntu 26.04 images. Test 111e (RLIMIT_NPROC) is not opted in here: run-tests
# traces the tests' child processes under valgrind too, and a traced child under a tight limit
# crashes in valgrind's own thread handling; the test checks no memory errors anyway.
RUN useradd -m -u 54323 tester
USER tester
WORKDIR /home/tester
