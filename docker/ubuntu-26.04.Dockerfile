# Ubuntu 26.04 LTS: PHP 8.5 and libvips 8.18.
FROM ubuntu:26.04
ENV DEBIAN_FRONTEND=noninteractive
# libheif loads its AV1 and HEVC codecs as plugins (recommended packages, so named here).
RUN apt-get update \
	&& apt-get install -y --no-install-recommends \
		build-essential pkg-config autoconf git ca-certificates \
		php-dev php-cli php-cgi libvips-dev libvips-tools locales acl \
		$(apt-cache search --names-only '^libheif-plugin-(aomdec|aomenc|dav1d|libde265)$' | cut -d' ' -f1) \
	&& rm -rf /var/lib/apt/lists/*
# A locale other than C, for the gettext tests (116b, 116c): glibc does not translate in C or C.UTF-8.
RUN localedef -i en_US -c -f UTF-8 en_US.UTF-8
ENV VIPS_TEST_REQUIRE_GETTEXT=1
# libvips' ImageMagick module loads libgomp during initialisation here, so test 108c (ACC_PROFLIB) must run.
ENV VIPS_TEST_REQUIRE_GOMP=1
# Test 108b's getenv() logger works here: it must run.
ENV VIPS_TEST_REQUIRE_GETENV_LOGGER=1
# libimagequant 4 (Rust) quantises GIFs on a rayon thread pool: test 111c must run.
ENV VIPS_TEST_REQUIRE_RAYON=1
# setfacl and getfacl (the acl package): test 046d must run, and 046f, 046g and 046j in
# the fault-injection build.
ENV VIPS_TEST_REQUIRE_ACL=1
# Tests check file permissions, which root ignores.
# A uid of its own (each image a different one: runners and other containers commonly use 1000 and
# 1001): RLIMIT_NPROC counts every task of a uid across containers and the host, and test 111e lowers it.
ENV VIPS_TEST_RUN_NPROC=1
RUN useradd -m -u 54321 tester
USER tester
WORKDIR /home/tester
