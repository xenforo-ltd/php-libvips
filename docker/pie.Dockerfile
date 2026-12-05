# Installs the extension with PIE from a local path repository, as docs/install.md describes. It is not
# part of the test images: scripts/docker-pie.sh builds it on top of one of them (BASE).
ARG BASE=php-libvips-test:ubuntu-26.04
FROM ghcr.io/php/pie:1.6.1-bin AS pie

FROM ${BASE}
USER root
COPY --from=pie /pie /usr/local/bin/pie
COPY src/ /src/libvips/
RUN pie repository:add path /src/libvips \
	&& pie install -n xenforo/libvips:@dev
RUN php -m | grep -x libvips && php -r 'echo Vips\Vips::version(), "\n";'
