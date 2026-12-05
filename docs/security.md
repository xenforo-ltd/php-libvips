# Security model

To report a vulnerability, see [SECURITY.md](../SECURITY.md).

## Who it defends against

- **Someone uploading an image.** They control the file's bytes and nothing else. They may try to crash
  or stall a worker, use up memory, disc or CPU, reach a decoder that shouldn't be exposed, or exploit a
  bug in one.
- **Someone running PHP code on shared hosting**, in a pool that may be shared with others, under
  `open_basedir` and `disable_functions`, without FFI. They may try to run native code, read or write
  outside `open_basedir`, loosen the administrator's limits, or affect other requests in the same worker.

Out of scope: the server's administrator, anyone who can already change `php.ini` or run native code, and
bugs inside libvips and its codecs beyond what the extension can contain. The extension limits which
codecs are reachable and how much work they get, but it can't make a codec memory-safe.

## Controls

- **A narrow API.** About thirty typed methods. No generic operation call, no libvips option strings, no
  file-name options such as `x.jpg[shrink=2]`, no pointers. Every argument is checked before libvips sees
  it. Images can't be constructed directly, cloned or serialised.
- **A format allowlist.** Only JPEG, PNG, GIF and WebP load by default; AVIF and JPEG XL are opt-in, and
  all six can be saved. Every other libvips loader and saver is blocked inside libvips as well, so
  TIFF, PDF, SVG, HEIC, RAW, ImageMagick and libvips' own format can't be reached. The format comes from
  the data, never from a file name. Where libvips marks a loader as untrusted, the extension refuses it
  unless the administrator opts in.
- **AVIF is checked before libvips sees it.** libheif, which decodes AVIF, also contains HEVC, JPEG, JPEG
  2000 and other decoders, and the file's label doesn't decide which one runs. The extension reads the
  file's structure itself and refuses it unless every image and track in it is AV1. It also refuses
  compressed metadata, which libheif would inflate before any limit applies, and files whose items
  reference much more data than the file holds.
- **Limits before decoding.** Width, height, pixels per frame, frames, total pixels and input size are
  checked from the header. For WebP and GIF the extension also checks the canvas size before libvips'
  loader allocates it. Results of transforms are checked against the same limits.
- **A time limit on every evaluation** (`libvips.max_eval_time`), which scripts can lower but not raise.
- **PHP opens files.** `fromFile()` reads through PHP, so `open_basedir` and stream wrappers apply, and
  libvips never holds a descriptor or path for a user's file. `writeToFile()` replaces plain files
  atomically and keeps their permissions.
- **Settings scripts can't loosen.** Limits and format lists are system settings. The two that scripts
  can change (`libvips.max_eval_time`, `libvips.fail_on`) only accept stricter values.
- **A pinned environment.** libvips and its codecs read settings from the environment, and some of them
  load native code from a path given there. The extension records the environment before any script
  runs and starts libvips with that copy, so `putenv()` can't redirect it. Variables libvips reads
  again later (`TMPDIR` and a few others) are checked before every call.
- **No PHP code on libvips' threads.** No callbacks and no stream I/O from libvips.
- **No JIT code files.** On libvips before 8.15, orc's runtime-compiled SIMD code is turned off, because
  it's written to a file another process of the same user could change.

## Known limitations

- **A single codec call can run past the time limit.** The limit is checked between pieces of work, so
  one long AVIF or JPEG XL decode or encode, or GIF quantisation, finishes first. One method call can
  also run several evaluations, each with its own limit.
- **libvips' memory isn't counted by `memory_limit`.** The pixel limits are what bound it.
- **Some AVIF grid images need a lot of memory to decode** on some libheif builds: a small file holding
  a grid of many tiles reached several GB on Ubuntu 26.04's libheif 1.21, although the image was well
  within the pixel limits. Leave AVIF input off unless you need it, and prefer libheif 1.23.2 or later.
- **libvips 8.15.0 to 8.15.3** (Ubuntu 24.04 ships 8.15.1) can abort a worker on some malformed files.
- **Before libvips 8.15.1**, the format detection of every installed loader sees the first bytes of the
  input before the allowlist refuses it.
- **Temporary files** are created with mode `0644` (less the umask) where `O_TMPFILE` isn't available
  (macOS, some filesystems). In a shared directory, other local users could read decoded pixels while
  the file exists.
- **ZTS builds** are tested but not hardened: libvips' error buffer and settings are process-wide, and
  another thread's `putenv()` during a call isn't caught.
- **Distribution packages** of libvips may lack security fixes from later point releases.

## Advice for operators

1. **Narrow the formats** to what your application accepts. Keep AVIF and JPEG XL input off unless you
   need them.
2. **Set the limits** for your server: `libvips.max_input_bytes` to the upload limit, and the pixel limits
   to just above your application's own.
3. **Set libvips' environment variables for the process** (`env[...]` in the FPM pool), never with
   `putenv()`.
4. **Give each pool a private `TMPDIR`** (mode `0700`, owned by the pool's user).
5. **Set `MALLOC_ARENA_MAX=1`** for FPM with glibc, and consider `libvips.concurrency = 1` where memory
   per worker matters.
6. **Keep `libvips.max_eval_time` below** FPM's `request_terminate_timeout` and any proxy timeout.
7. **Keep the operation cache off** (`libvips.cache_max_ops = 0`, the default) on shared hosting.
8. **Use a recent libvips**: 8.16 or later, avoiding 8.15.0 to 8.15.3.

[install.md](install.md) explains each setting.
