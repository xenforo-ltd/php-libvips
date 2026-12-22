# Ubuntu 22.04 LTS: PHP 8.1 and libvips 8.12, the oldest libvips the extension supports.
FROM ubuntu:22.04
ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update \
	&& apt-get install -y --no-install-recommends \
		build-essential pkg-config autoconf git ca-certificates \
		php-dev php-cli php-cgi libvips-dev libvips-tools acl \
	&& rm -rf /var/lib/apt/lists/*
# PHP 8.1 loads extensions with RTLD_DEEPBIND: test 108d (environ defined ahead of libc's) must run
# here, and so must 108b (the getenv() logger). libvips 8.12 uses orc: test 120 (orc JIT off) must run.
ENV VIPS_TEST_REQUIRE_ENVIRON_STANDIN=1 VIPS_TEST_REQUIRE_GETENV_LOGGER=1 VIPS_TEST_REQUIRE_ORC_CHECK=1
# libvips 8.12 leaves the threads' default stack size alone: test 121 must run.
ENV VIPS_TEST_REQUIRE_STACK_CHECK=1
# setfacl and getfacl (the acl package): test 046d must run, and 046f, 046g and 046j in
# the fault-injection build.
ENV VIPS_TEST_REQUIRE_ACL=1
# Tests check file permissions, which root ignores.
RUN useradd -m tester
USER tester
WORKDIR /home/tester
