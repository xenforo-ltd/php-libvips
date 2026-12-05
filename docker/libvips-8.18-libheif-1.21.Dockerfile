# libvips 8.18.8, built from its tarball, against Ubuntu 26.04's libheif 1.21.2: libvips flags heifload as untrusted
# with libheif before 1.23.2 (from 8.18.6), so the extension's refusal of AVIF input (test 113) runs here.
FROM ubuntu:26.04
ENV DEBIAN_FRONTEND=noninteractive
ARG VIPS_VERSION=8.18.8
ARG VIPS_SHA256=7871fc98498d90879d866b7de46cb52209dc859de7662dd6f596e7b0ff95014b
RUN apt-get update \
	&& apt-get install -y --no-install-recommends \
		build-essential pkg-config autoconf git ca-certificates curl xz-utils meson ninja-build \
		php-dev php-cli php-cgi locales \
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
# Test 113 must run here: it fails instead of skipping if libvips does not flag heifload.
ENV VIPS_TEST_REQUIRE_UNTRUSTED_HEIF=1
# A locale other than C, for the gettext tests (116b, 116c): glibc does not translate in C or C.UTF-8.
RUN localedef -i en_US -c -f UTF-8 en_US.UTF-8
ENV VIPS_TEST_REQUIRE_GETTEXT=1
# libimagequant 4 (Rust) quantises GIFs on a rayon thread pool: test 111c must run.
ENV VIPS_TEST_REQUIRE_RAYON=1
RUN useradd -m tester
USER tester
WORKDIR /home/tester
