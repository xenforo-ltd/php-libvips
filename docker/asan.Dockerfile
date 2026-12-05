# AddressSanitizer + UndefinedBehaviorSanitizer: PHP 8.5 built from source as a debug build (so its
# own leak reporter runs too), with Ubuntu 26.04's libvips 8.18. Built with clang, as php-src's CI.
FROM ubuntu:26.04
ENV DEBIAN_FRONTEND=noninteractive
ARG PHP_VERSION=8.5.13
ARG PHP_SHA256=607602acaf0c3061818e9916ec44a058e8b3d43959a83862b9cd3ec7bf5b785f
RUN apt-get update \
	&& apt-get install -y --no-install-recommends \
		clang llvm libclang-rt-dev build-essential pkg-config autoconf git ca-certificates curl xz-utils \
		zlib1g-dev libvips-dev libvips-tools acl \
		$(apt-cache search --names-only '^libheif-plugin-(aomdec|aomenc|dav1d|libde265)$' | cut -d' ' -f1) \
	&& rm -rf /var/lib/apt/lists/*
ENV CC=clang CXX=clang++
RUN curl -fsSLo /tmp/php.tar.xz "https://www.php.net/distributions/php-${PHP_VERSION}.tar.xz" \
	&& echo "${PHP_SHA256}  /tmp/php.tar.xz" | sha256sum -c - \
	&& mkdir /tmp/php && tar -xJf /tmp/php.tar.xz -C /tmp/php --strip-components=1 \
	&& cd /tmp/php \
	&& ./configure --prefix=/opt/php --enable-debug --enable-address-sanitizer --enable-undefined-sanitizer \
		--disable-all --with-zlib --enable-posix --disable-phpdbg \
	&& make -j"$(nproc)" && make install \
	&& cd / && rm -rf /tmp/php /tmp/php.tar.xz
ENV PATH=/opt/php/bin:$PATH
# Test 108b's getenv() logger works here: it must run.
ENV VIPS_TEST_REQUIRE_GETENV_LOGGER=1
# libimagequant 4 (Rust) quantises GIFs on a rayon thread pool: test 111c must run.
ENV VIPS_TEST_REQUIRE_RAYON=1
# setfacl and getfacl (the acl package): test 046d must run, and 046f, 046g and 046j in
# the fault-injection build.
ENV VIPS_TEST_REQUIRE_ACL=1
# A uid of its own (each image a different one: runners and other containers commonly use 1000 and
# 1001): RLIMIT_NPROC counts every task of a uid across containers and the host, and test 111e lowers it.
ENV VIPS_TEST_RUN_NPROC=1
RUN useradd -m -u 54322 tester
USER tester
WORKDIR /home/tester
