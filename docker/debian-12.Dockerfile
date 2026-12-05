# Debian 12 (bookworm): PHP 8.2 and libvips 8.14.
FROM debian:12
ENV DEBIAN_FRONTEND=noninteractive
# libheif loads its AV1 and HEVC codecs as plugins (recommended packages, so named here).
RUN apt-get update \
	&& apt-get install -y --no-install-recommends \
		build-essential pkg-config autoconf git ca-certificates \
		php-dev php-cli php-cgi libvips-dev libvips-tools \
		$(apt-cache search --names-only '^libheif-plugin-(aomdec|aomenc|dav1d|libde265)$' | cut -d' ' -f1) \
	&& rm -rf /var/lib/apt/lists/*
# libvips 8.14 uses orc: test 120 (orc JIT off) must run here.
ENV VIPS_TEST_REQUIRE_ORC_CHECK=1
# Tests check file permissions, which root ignores.
RUN useradd -m tester
USER tester
WORKDIR /home/tester
