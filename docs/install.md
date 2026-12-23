# Installing and configuring

The extension is called `libvips` (`extension=libvips`, `ext-libvips`), and the PIE package is
`xenforo/libvips`. It needs:

- PHP 8.1 or later (NTS or ZTS);
- libvips 8.12 or later, with its development files;
- `pkg-config` and a C toolchain.

[PIE](https://github.com/php/pie) builds it from source for the PHP you point it at, then enables it.

## 1. Install the prerequisites

### Debian and Ubuntu

```sh
sudo apt-get install build-essential autoconf pkg-config unzip php-dev php-cli libvips-dev
```

On Debian 13, Ubuntu 24.04 and later, saving AVIF also needs `libheif-plugin-aomenc`. It's a recommended
package, so `--no-install-recommends` leaves it out. Debian 12 and Ubuntu 22.04 have it built in.

| Distribution | libvips | Notes |
|---|---|---|
| Ubuntu 22.04 | 8.12 | No JPEG XL. SIMD is turned off (see [below](#simd-on-libvips-before-815)). |
| Debian 12 | 8.14 | SIMD is turned off. |
| Ubuntu 24.04 | 8.15.1 | **Avoid for untrusted input**: 8.15.0 to 8.15.3 can abort a worker on some bad files. |
| Debian 13 | 8.16 | |
| Ubuntu 26.04 | 8.18 | |

### AlmaLinux, Rocky Linux and other EL9 and EL10

Neither the distribution nor EPEL has libvips, and EL9's own PHP (8.0) is too old. [Remi's
repository](https://rpms.remirepo.net/) has both libvips and newer versions of PHP:

```sh
sudo dnf install epel-release dnf-plugins-core
sudo dnf config-manager --set-enabled crb
sudo dnf install https://rpms.remirepo.net/enterprise/remi-release-$(rpm -E %rhel).rpm
sudo dnf module reset php
sudo dnf module enable php:remi-8.5
sudo dnf install php-cli php-devel php-zip vips-devel gcc make autoconf automake libtool pkgconf git
```

### macOS (Homebrew)

```sh
brew install vips pie php
export PKG_CONFIG_PATH="$(brew --prefix libarchive)/lib/pkgconfig${PKG_CONFIG_PATH:+:$PKG_CONFIG_PATH}"
```

The `PKG_CONFIG_PATH` line is needed because Homebrew's libvips depends on the keg-only `libarchive`.

### Docker

In images based on the [official PHP ones](https://hub.docker.com/_/php),
[install-php-extensions](https://github.com/mlocati/install-php-extensions) 0.14.0 or later installs
libvips, then builds and enables the extension, so you can skip step 2:

```dockerfile
FROM php:8.4-fpm

ADD --chmod=0755 https://github.com/mlocati/install-php-extensions/releases/latest/download/install-php-extensions /usr/local/bin/

RUN install-php-extensions xenforo/libvips
```

Use the full name: `libvips` on its own isn't accepted. The older `docker-php-extension-installer`
project, whose script has the same name, doesn't support this extension.

That leaves out some optional libraries. To save AVIF (and, on Alpine, JPEG XL), add them too:

```dockerfile
# Debian 13 (Debian 12 doesn't need it)
RUN apt-get update \
    && apt-get install -y --no-install-recommends libheif-plugin-aomenc \
    && rm -rf /var/lib/apt/lists/*
```

```dockerfile
# Alpine
RUN apk add --no-cache vips-heif libheif-aom vips-jxl
```

## 2. Install the extension

Install PIE if you don't have it ([PIE's documentation](https://github.com/php/pie) covers the options),
then:

```sh
pie install xenforo/libvips
```

To build for a PHP other than the one PIE runs on, add `--with-php-config=/path/to/php-config`. PIE
enables the extension with a `conf.d` file; add `--skip-enable-extension` to do that yourself
(`extension=libvips`). Add `-n` in scripts and containers so PIE never prompts.

Check it:

```sh
php -m | grep -x libvips
php -r 'echo Vips\Vips::version(), "\n";'
php -r 'var_dump(Vips\Vips::loadableFormats());'
```

### Building by hand

```sh
phpize
./configure --with-libvips
make
make test
sudo make install
```

## 3. Configure

All settings go in `php.ini` (or a `conf.d` file, or the FPM pool's `php_admin_value`). Most are system
settings: `ini_set()`, `.user.ini` and `.htaccess` can't change them.

| Setting | Default | Meaning |
|---|---|---|
| `libvips.loaders` | `jpeg,png,gif,webp` | Formats that may be loaded. Add `avif` or `jxl` to accept them (see [below](#avif-and-jpeg-xl-input)). |
| `libvips.savers` | `jpeg,png,gif,webp,avif,jxl` | Formats that may be saved. |
| `libvips.allow_untrusted_loaders` | (empty) | `avif` and/or `jxl`: use these loaders even where libvips marks them as untrusted. |
| `libvips.max_width` | `16384` | Largest input width, in pixels. |
| `libvips.max_height` | `16384` | Largest input height, in pixels. |
| `libvips.max_pixels` | `50000000` | Largest width × height of one frame. |
| `libvips.max_frames` | `1000` | Most frames in an animation. |
| `libvips.max_total_pixels` | `50000000` | Largest number of pixels across all frames. Keep it at least `libvips.max_pixels`. |
| `libvips.max_input_bytes` | `0` | Largest input, in bytes. Set it to your upload limit. |
| `libvips.max_eval_time` | `60` | Seconds one evaluation (a save, a thumbnail, ...) may take; fractions allowed. Scripts can only lower it. |
| `libvips.fail_on` | `none` | How strict decoding is: `none`, `truncated`, `error` or `warning`. Scripts can only make it stricter. |
| `libvips.concurrency` | `0` | libvips worker threads per image; `0` uses libvips' default (the CPU count). |
| `libvips.cache_max_ops` | `0` | libvips' operation cache; `0` turns it off. Keep it off on shared hosting. |
| `libvips.cache_max_mem` | `0` | The operation cache's memory limit, in bytes. |
| `libvips.cache_max_files` | `0` | The operation cache's open-file limit. |

For the limits, `0` means unlimited. Integer settings accept a `K`, `M` or `G` suffix. An invalid value
is reported at startup, and the default is used instead.

Each load can lower the limits further with options: `maxWidth`, `maxHeight`, `maxPixels`, `maxFrames`,
`maxTotalPixels` and `failOn` (see [api.md](api.md#loading)). They can never raise them.

### Scripts can only tighten

`libvips.max_eval_time` and `libvips.fail_on` can be changed at run time, but only to be stricter than the
value the administrator set:

```php
// php.ini: libvips.max_eval_time = 10
ini_set('libvips.max_eval_time', '5');   // accepted
ini_set('libvips.max_eval_time', '60');  // refused: returns false
```

### AVIF and JPEG XL input

They're off by default because their decoders are the largest attack surface of the six formats. To
accept them:

```ini
libvips.loaders = jpeg,png,gif,webp,avif,jxl
```

libvips itself marks some loaders as untrusted: JPEG XL always, and AVIF from libvips 8.18.6 when libheif
is older than 1.23.2. The extension respects that, so on those systems you also need:

```ini
libvips.allow_untrusted_loaders = avif,jxl
```

`phpinfo()` shows the state of each. Prefer libheif 1.23.2 or later for AVIF. Before libvips reads an
AVIF file, the extension checks that every image in it is AV1, so libheif's other decoders (HEVC, JPEG
2000 and others) are never reached.

### Use one format policy per process

libvips starts once per process, with the formats allowed for the first request that uses it. Later
requests in that process can't use a format that wasn't allowed then. So give every site in a process
the same `libvips.loaders`, `libvips.savers` and `libvips.allow_untrusted_loaders`, set in `php.ini` or
the FPM pool, or give each site its own FPM pool.

Don't set them with FPM's `PHP_VALUE` or `PHP_ADMIN_VALUE` FastCGI parameters: FPM keeps those values in
the worker after the request, so they leak into the next requests.

## 4. Run it in production

### Set environment variables for the process

libvips reads settings from the environment: `TMPDIR`, `VIPS_DISC_THRESHOLD`, `VIPS_CONCURRENCY` and
others. The extension records the environment when the process starts its first request, and libvips
uses those values for the life of the process. `putenv()` in PHP code doesn't change them; while it
changes one libvips reads later (such as `TMPDIR`), the extension refuses to run until it's restored.

Set them where the process starts:

- PHP-FPM: `env[TMPDIR] = /var/lib/php-libvips/tmp/<pool>` in the pool (FPM clears the environment by
  default).
- CLI, cron and queue workers: the command's environment, or the service unit.
- mod_php: the web server's environment (such as `/etc/apache2/envvars`), not `SetEnv`.

The extension can't be used from `opcache.preload` scripts, or in a process forked after it was used.

### Temporary files

Decoded images larger than `VIPS_DISC_THRESHOLD` (100 MB by default) go to a temporary file in
`TMPDIR` (else `/tmp`). A 48-megapixel photo or a long animation will use one. On shared hosting, give
each FPM pool its own `TMPDIR` (mode `0700`, owned by the pool's user), with room for the decodes it
runs at once.

### Memory

libvips' memory is not counted in PHP's `memory_limit`; the pixel limits are what bound it.

With glibc, set `MALLOC_ARENA_MAX=1` in the FPM master's environment (systemd `Environment=`, or the
container's environment). In our tests it halved worker memory and kept it flat. On hosts with several
CPUs, `libvips.concurrency = 1` lowers memory per worker further, at some cost in latency.

### Time limits

`libvips.max_eval_time` applies to each evaluation, not to a whole request, and a single codec call
(an AVIF encode, say) can run past it. If FPM's `request_terminate_timeout` or a proxy timeout is set,
keep `libvips.max_eval_time` well below it. On a busy single-CPU server, raise it for large photos.

### SIMD on libvips before 8.15

libvips before 8.15 compiles its SIMD code with orc into a temporary file that another process of the
same user could change. On those versions the extension runs orc in emulation mode and turns SIMD off.
Thumbnails are a few percent slower. If another library in the same process starts orc first, the
extension refuses to run; set `ORC_CODE=emulate` in the process environment to fix that.

### macOS

If `LANG` is unset or empty, the extension sets `LANG=C` when it starts libvips. Without it, a forked FPM
worker with an empty environment crashed in the system's locale lookup.

## Tested versions

CI runs the test suite on every change against:

| | PHP | libvips |
|---|---|---|
| Ubuntu 22.04 | 8.1 | 8.12 |
| Debian 12 | 8.2 | 8.14 |
| Ubuntu 24.04 | 8.3 | 8.15 |
| Debian 13 | 8.4 | 8.16 |
| Ubuntu 26.04 | 8.5 | 8.18 |
| libvips from source | 8.4 | 8.19 |
| libvips 8.18.8 with libheif 1.21 | 8.5 | 8.18.8 |
| GitHub's Ubuntu runner | 8.1 to 8.6, NTS and ZTS | distribution |
| macOS (Homebrew) | 8.5 | latest |

It also runs under AddressSanitizer and UndefinedBehaviorSanitizer on every change, and under Valgrind
nightly and before each release.
