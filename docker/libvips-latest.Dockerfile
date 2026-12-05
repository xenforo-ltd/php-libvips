# The latest libvips release, built from its tarball with meson, on Debian 13 (PHP 8.4).
FROM debian:13
ENV DEBIAN_FRONTEND=noninteractive
ARG VIPS_VERSION=8.19.0
ARG VIPS_SHA256=a2eb91459bd12bbe25c5a76e186efb410f56291bec4b8939a40f80228c153464
RUN apt-get update \
	&& apt-get install -y --no-install-recommends \
		build-essential pkg-config autoconf git ca-certificates curl xz-utils meson ninja-build \
		php-dev php-cli php-cgi \
		libglib2.0-dev libexpat1-dev zlib1g-dev libjpeg-dev libpng-dev libspng-dev libwebp-dev \
		libheif-dev libheif-plugin-aomdec libheif-plugin-aomenc libheif-plugin-dav1d \
		libheif-plugin-libde265 libjxl-dev libcgif-dev libexif-dev liblcms2-dev libimagequant-dev \
		libhwy-dev libtiff-dev librsvg2-dev \
	&& rm -rf /var/lib/apt/lists/*
# TIFF and SVG are built in so that the extension's blocking of them is exercised.
RUN curl -fsSLo /tmp/vips.tar.xz \
		"https://github.com/libvips/libvips/releases/download/v${VIPS_VERSION}/vips-${VIPS_VERSION}.tar.xz" \
	&& echo "${VIPS_SHA256}  /tmp/vips.tar.xz" | sha256sum -c - \
	&& mkdir /tmp/vips && tar -xJf /tmp/vips.tar.xz -C /tmp/vips --strip-components=1 \
	&& cd /tmp/vips \
	&& meson setup build --prefix=/usr/local --libdir=lib --buildtype=release \
		-Dmodules=disabled -Dintrospection=disabled -Ddeprecated=false -Dexamples=false -Dcplusplus=false \
	&& meson compile -C build && meson install -C build && ldconfig \
	&& cd / && rm -rf /tmp/vips /tmp/vips.tar.xz
RUN useradd -m tester
USER tester
WORKDIR /home/tester
