# PHP-FPM on Ubuntu 26.04 with the extension installed by PIE, as docs/install.md describes.
# Build context: a directory holding this Dockerfile and src/ (the files git tracks);
# scripts/fpm-check.sh assembles it.
FROM ghcr.io/php/pie:1.6.1-bin AS pie

FROM ubuntu:26.04
ENV DEBIAN_FRONTEND=noninteractive
# libheif loads its AV1 codecs as plugins (recommended packages, so named here).
RUN apt-get update \
	&& apt-get install -y --no-install-recommends \
		build-essential pkg-config autoconf git ca-certificates procps \
		php-dev php-cli php-fpm libvips-dev \
		$(apt-cache search --names-only '^libheif-plugin-(aomdec|aomenc|dav1d|libde265)$' | cut -d' ' -f1) \
	&& rm -rf /var/lib/apt/lists/*
COPY --from=pie /pie /usr/local/bin/pie
COPY src/ /src/libvips/
RUN pie repository:add path /src/libvips \
	&& pie install -n xenforo/libvips:@dev

# Site configuration: ffi.enable=false, zend.max_allowed_stack_size untouched, static pool of four.
COPY src/docker/fpm/php.ini /tmp/fpm-check.ini
COPY src/docker/fpm/www.conf /tmp/www.conf
RUN v="$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')" \
	&& for sapi in cli fpm; do cp /tmp/fpm-check.ini /etc/php/$v/$sapi/conf.d/99-fpm-check.ini; done \
	&& cp /tmp/www.conf /etc/php/$v/fpm/pool.d/www.conf \
	&& ln -s /usr/sbin/php-fpm$v /usr/local/sbin/php-fpm \
	&& mkdir -p /run/php /var/www/app/images \
	&& php -m | grep -x libvips

COPY src/docker/fpm/app/index.php /var/www/app/index.php
COPY src/tests/images/orient-6.jpg src/tests/images/anim.gif /var/www/app/images/
EXPOSE 9000
CMD ["php-fpm", "-F", "-R"]
