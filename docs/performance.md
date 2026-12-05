# Performance

Measured in December 2026 with a forum application's image workloads: avatars, attachment thumbnails,
full-size photo re-encodes, a large PNG resize, transparent PNGs, and thumbnails, crops and rotations of
animated GIF and WebP. Each driver ran the same application code on the same images.

## Setup

- Two cloud VMs: 1 vCPU / 2 GB RAM, and 2 vCPU / 4 GB.
- AlmaLinux 9, PHP 8.3 (PHP-FPM with OPcache), libvips 8.19.0 with libheif 1.23.7.
- Compared with Imagick 3.8.1 (ImageMagick 7.1.2 Q16-HDRI, one thread), GD (libgd 2.3.3), and
  [jcupitt/vips](https://github.com/libvips/php-vips) 2.6.1 over FFI on the same libvips.
- Wall time is the median of repeated runs; memory is the peak resident size of the whole PHP process.

## Results

On the 1 vCPU server, against Imagick:

- **Peak memory**: 19% of Imagick's on average (geometric mean), at most 45%.
- **Wall time**: 0.35 of Imagick's on average, and faster in 25 of 26 cases. The exception is a CMYK
  JPEG thumbnail (1.25× Imagick's time), because libvips converts it to sRGB through its colour
  profile, which Imagick doesn't.

Against GD, in the 14 cases GD can do (it keeps only the first frame of an animation and can't read
animated WebP): 0.46 of GD's time on average, faster in 12.

Median wall time per workload in milliseconds (geometric mean over its images, 1 vCPU):

| Workload | GD | Imagick | this extension | FFI |
|---|---:|---:|---:|---:|
| Avatar | 805 | 2,942 | 251 | 240 |
| Attachment thumbnail | 320 | 1,034 | 231 | 224 |
| Photo re-encode | 5,530 | 15,337 | 5,356 | 5,139 |
| Large PNG resize | 9,594 | 3,331 | 786 | 851 |
| Transparent PNG | 372 | 481 | 230 | 222 |
| Animated GIF thumbnail | first frame only | 9,478 | 6,148 | 6,162 |
| Animated WebP thumbnail | can't read | 4,113 | 2,584 | 2,578 |
| Animated crop | first frame only | 3,811 | 2,492 | 2,538 |
| Animated rotate | first frame only | 10,527 | 5,189 | 5,169 |

Against FFI on the same libvips, the extension took 1.01× the time and 1.07× the peak memory.

## Under PHP-FPM

A four-worker pool served 10,000 to 30,000 requests per run without errors or replaced workers.

- With `MALLOC_ARENA_MAX=1`, each worker's memory settled at about 70 MB and stayed flat.
- With glibc's default arenas, workers settled at roughly twice that, and some kept creeping up slowly.
  Set `MALLOC_ARENA_MAX=1` (see [install.md](install.md#memory)).
- On the 1 vCPU server, the Imagick pool swapped continuously and served 1.2 requests a second; the
  extension's pool served 6.0.

## Other notes

- **Concurrency.** libvips uses several threads per image. `libvips.concurrency = 1` lowers memory per
  worker on multi-CPU servers (a CMYK thumbnail peaked at 107 MB instead of 181) at some cost in latency.
- **libvips before 8.15.** The extension turns SIMD off there (see [install.md](install.md#simd-on-libvips-before-815));
  thumbnails were 3 to 6% slower on Debian 12.
