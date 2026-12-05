# Ubuntu 24.04 LTS: PHP 8.3 and libvips 8.15.
FROM ubuntu:24.04
ENV DEBIAN_FRONTEND=noninteractive
# libheif loads its AV1 and HEVC codecs as plugins (recommended packages, so named here).
RUN apt-get update \
	&& apt-get install -y --no-install-recommends \
		build-essential pkg-config autoconf git ca-certificates \
		php-dev php-cli php-cgi libvips-dev libvips-tools \
		$(apt-cache search --names-only '^libheif-plugin-(aomdec|aomenc|dav1d|libde265)$' | cut -d' ' -f1) \
	&& rm -rf /var/lib/apt/lists/*
# Tests check file permissions, which root ignores.
RUN useradd -m tester
USER tester
WORKDIR /home/tester
