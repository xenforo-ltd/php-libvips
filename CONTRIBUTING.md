# Contributing

Bug reports and pull requests are welcome. For a security problem, follow [SECURITY.md](SECURITY.md)
instead of opening an issue.

## Building

You need libvips with its development files, `pkg-config`, a C toolchain, and a PHP with `phpize`
(see [docs/install.md](docs/install.md) for the packages).

```sh
phpize
./configure --with-libvips
make -j
make test
```

On macOS with Homebrew, `scripts/build.sh 8.5` builds against `/opt/homebrew/opt/php@8.5`. Use a
Homebrew PHP (or your distribution's) rather than a static build such as Laravel Herd's, which has no
`phpize`.

### Loading into Herd's PHP

An extension built for one PHP loads into another with the same minor version, thread safety, debug flag
and `PHP_API` number. So a `libvips.so` built for Homebrew's `php@8.5` loads into Herd's PHP 8.5:

```sh
php85 -d extension=$PWD/modules/libvips.so -r 'echo Vips\Vips::version(), "\n";'
```

To make it permanent, add the `extension=` line with the full path to the `php.ini` Herd loads
(`php85 --ini` shows it).

## Testing

```sh
scripts/test.sh 8.5                          # build and run the suite on Homebrew PHP 8.5
scripts/test.sh 8.5 tests/001-loaded.phpt    # one test
scripts/test-all.sh                          # Homebrew PHP 8.1 to 8.6, stopping at the first failure
```

Tests are run-tests `.phpt` files in `tests/`, one behaviour per file. Where libvips versions behave
differently, a test checks `Vips::version()` and expects the right result for each. Leaks are checked
with `Vips::memoryStats()`, open descriptors and `VIPS_LEAK`.

`--SKIPIF--` sections don't see the test's `--INI--` settings. To skip on a format that's off by
default, use `vips_test_loadable_when_enabled()` from `tests/loadable.inc`.

The test images are committed. `scripts/make-fixtures.sh` regenerates them (it needs the `vips` and
`magick` command-line tools).

### Docker

`scripts/docker-test.sh <name>` builds `docker/<name>.Dockerfile` and runs the suite inside it. The
checkout is mounted read-only, so nothing is written to your tree.

| Image | PHP | libvips |
|---|---|---|
| `ubuntu-22.04` | 8.1 | 8.12 |
| `debian-12` | 8.2 | 8.14 |
| `ubuntu-24.04` | 8.3 | 8.15 |
| `debian-13` | 8.4 | 8.16 |
| `ubuntu-26.04` | 8.5 | 8.18 |
| `libvips-latest` | 8.4 | built from source |
| `libvips-8.18-libheif-1.21` | 8.5 | 8.18.8 with libheif 1.21 |
| `asan` | 8.5 debug, ASan + UBSan | 8.18 |
| `valgrind` | 8.5 | 8.18 |

Extra arguments are passed to run-tests (`scripts/docker-test.sh ubuntu-26.04 tests/001-loaded.phpt`). CI
splits the slow images into four jobs with `DOCKER_TEST_SHARD=1/4` to `4/4`, each running every fourth test.

`scripts/docker-pie.sh ubuntu-26.04` checks that PIE installs the extension from your checkout.

### PHP-FPM

- `scripts/fpm-check.sh [requests]` runs PHP-FPM behind nginx in Docker and sends it 10,000 requests
  across the workloads (it needs Docker with compose and buildx, and `python3`). It fails on a wrong
  output, a non-200 response, a replaced worker, or worker memory that keeps growing. Per-worker memory
  samples go to `$TMPDIR`, or to `FPM_RSS_OUT`.
- `scripts/fpm-check.sh --herd` runs Herd's (or Homebrew's) `php-fpm` on macOS with an empty
  environment.
- `scripts/fpm-policy-check.sh` checks that each pool gets its own format policy and that INI values
  are restored between requests. With `--same-worker`, it checks that a worker refuses formats added
  after it started libvips.

## Code style and checks

```sh
make format         # clang-format, php-src style with tabs
make format-check
make compile-db     # needs bear; clang-tidy reads compile_commands.json
make lint           # clang-tidy and cppcheck
```

CI builds with `-Werror`. The build uses C17 with `-Wall -Wextra -Wshadow -Wstrict-prototypes
-Wmissing-prototypes -Wformat=2`.

`vips.stub.php` is the source of truth for the API. After changing it, regenerate `vips_arginfo.h` with
php-src's `build/gen_stub.php` and commit both.

## How the extension uses libvips

- **Starting libvips.** `vips_init()` runs once per process, at the first request that needs it. It
  runs under the environment recorded before any script ran, so nothing set with `putenv()` reaches the
  libraries libvips loads. In the same window the extension reads everything libvips would otherwise
  read from the environment later (concurrency, the disc threshold, the largest coordinate), blocks
  every loader and saver outside the allowlist with `vips_operation_block_set()`, and keeps loaders that
  libvips flags as untrusted blocked unless `libvips.allow_untrusted_loaders` lists them. libvips can't
  restart after `vips_shutdown()`, so the format policy is fixed for the life of the process.
- **Loading.** Input is always in memory (`vips_source_new_from_memory()`). File descriptors would let
  libvips mmap the file, and custom sources would run callbacks on libvips' threads.
  `vips_foreign_find_load_source()` picks the loader, the extension checks it against the allowlist and
  the limits from the header, and only then are pixels decoded. AVIF goes through `src/heif_check.c`
  before libvips sees it.
- **Saving.** Savers are created with `vips_operation_new("<format>save_target")`, and options are set
  as GObject properties, never as option strings. Metadata is stripped by removing fields from a
  private copy of the image.
- **Time limit.** The extension sets the kill flag from the `eval` signal of a private copy of the
  image. libvips checks the flag between pieces of work, not inside a codec call.
- **Errors.** libvips' error buffer is process-wide. The extension copies and clears it around each
  call, and maps failures to `Vips\Exception` subclasses; bad arguments throw `ValueError` or
  `TypeError`.

Version differences are handled in `src/compat.h`:

| Macro | libvips | Why |
|---|---|---|
| `PHP_VIPS_HAVE_BLOCK_API` | 8.13+ | `vips_operation_block_set()`; on 8.12 the extension's own allowlist is the only control |
| `PHP_VIPS_HAVE_THUMBNAIL_FAIL_ON` | 8.13+ | the thumbnail `fail_on` option |
| `PHP_VIPS_JXL_EFFORT_MIN` | 1 from 8.15, else 3 | the lowest JPEG XL effort |
| `PHP_VIPS_ANIMATION_DISC_TEMP_UNSAFE` | 8.14.0 to 8.15.1 | decode animations into memory instead of a temporary file |

libvips 8.12 is the oldest supported version, because `fail_on` appeared there.

## Commits and pull requests

Commit messages follow [Conventional Commits](https://www.conventionalcommits.org/). The types are
`feat`, `fix`, `perf`, `refactor`, `test`, `docs`, `build`, `ci` and `chore`; mark a breaking change with
`!` (`feat!: ...`). The changelog is generated from them.

Each commit should build and pass the tests. Add a test with every fix and feature.

CI runs on every pull request. Valgrind runs nightly when `main` has changed; add the `valgrind` label
to a pull request to run it there too. A maintainer approves each CI run for pull requests from outside contributors.

## Making a release

1. Set `PHP_VIPS_VERSION` in `php_libvips.h` to the new version.
2. Update the changelog: `git cliff --tag vX.Y.Z -o CHANGELOG.md`.
3. Commit both as `chore(release): X.Y.Z` and push `main`.
4. Run Valgrind on that commit (`gh workflow run valgrind.yml`) and wait for it to pass.
5. Tag and push: `git tag -s vX.Y.Z -m vX.Y.Z && git push origin vX.Y.Z`.

The release workflow checks the version and changelog, checks that Valgrind passed on the tagged commit,
runs the tests, and creates the GitHub release. Versions below 1.0 are marked as pre-releases.
