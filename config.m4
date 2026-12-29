PHP_ARG_WITH([libvips],
  [for libvips support],
  [AS_HELP_STRING([--with-libvips], [Include libvips support])],
  [yes])

if test "$PHP_LIBVIPS" != "no"; then
  PKG_PROG_PKG_CONFIG
  PKG_CHECK_MODULES([VIPS], [vips >= 8.12])
  dnl The shared module is libvips.la, so libtool would resolve -lvips to this build's own earlier
  dnl libvips.la (it searches the build directory before pkg-config's -L directories) and fail to relink.
  dnl Pass -lvips straight to the linker instead; libtool still places it after the objects.
  if test "$ext_shared" = "yes"; then
    php_libvips_libs=
    for php_libvips_flag in $VIPS_LIBS; do
      AS_IF([test "$php_libvips_flag" = "-lvips"],
        [LIBVIPS_SHARED_LIBADD="$LIBVIPS_SHARED_LIBADD -Wl,-lvips"],
        [php_libvips_libs="$php_libvips_libs $php_libvips_flag"])
    done
    PHP_EVAL_LIBLINE($php_libvips_libs, LIBVIPS_SHARED_LIBADD)
  else
    PHP_EVAL_LIBLINE($VIPS_LIBS, LIBVIPS_SHARED_LIBADD)
  fi
  PHP_EVAL_INCLINE($VIPS_CFLAGS)
  PHP_SUBST(LIBVIPS_SHARED_LIBADD)

  dnl Access ACLs that writeToFile() copies to an atomic replacement (src/compat.h): <sys/acl.h> on
  dnl macOS, the system.posix_acl_access extended attribute through <sys/xattr.h> on Linux.
  AC_CHECK_HEADERS([sys/acl.h sys/xattr.h])

  dnl PHP's headers as system headers (an -isystem directory overrides the same -I one): warnings in
  dnl them are not ours to fix, and CI builds with -Werror. GCC 15 flags PHP 8.5's php_streams.h
  dnl under -Wshadow, for example.
  VIPS_PHP_SYSTEM_INCLUDES=`$PHP_CONFIG --includes | $SED -e 's/^-I/-isystem /' -e 's/ -I/ -isystem /g'`

  dnl PHP marks get_module with ZEND_DLEXPORT.
  AC_CACHE_CHECK([whether the compiler accepts -fvisibility=hidden], [php_vips_cv_visibility_hidden], [
    php_vips_saved_CFLAGS="$CFLAGS"
    CFLAGS="$CFLAGS -Werror -fvisibility=hidden"
    AC_COMPILE_IFELSE([AC_LANG_PROGRAM([], [])],
      [php_vips_cv_visibility_hidden=yes], [php_vips_cv_visibility_hidden=no])
    CFLAGS="$php_vips_saved_CFLAGS"
  ])
  VIPS_VISIBILITY_CFLAGS=
  AS_IF([test "$php_vips_cv_visibility_hidden" = yes], [VIPS_VISIBILITY_CFLAGS="-fvisibility=hidden"])

  PHP_NEW_EXTENSION(libvips, m4_normalize([
    src/vips.c src/ini.c src/runtime.c src/env.c src/errors.c src/limits.c src/heif_check.c
    src/formats.c src/format_policy.c src/options.c
    src/image.c src/image_load.c src/image_pipeline.c src/image_metadata.c src/image_output.c
    src/io.c src/atomic_output.c src/save.c src/save_prepare.c src/deadline.c
    src/colour.c src/pixels.c src/adjust.c src/alpha.c src/composite.c src/embed.c src/animation.c
    src/transform.c src/orientation.c src/rotate.c src/thumbnail.c src/thumbnail_evaluate.c
  ]), $ext_shared,, [$VIPS_PHP_SYSTEM_INCLUDES $VIPS_VISIBILITY_CFLAGS -std=gnu17 -Wall -Wextra -Wshadow -Wstrict-prototypes -Wmissing-prototypes -Wformat=2 -Wno-unused-parameter -DZEND_ENABLE_STATIC_TSRMLS_CACHE=1])
  PHP_ADD_BUILD_DIR([$ext_builddir/src])
  PHP_ADD_MAKEFILE_FRAGMENT
fi
