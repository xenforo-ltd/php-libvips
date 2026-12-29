# API reference

Everything is in the `Vips` namespace. [`vips.stub.php`](../vips.stub.php) is the exact signature list.

`Image` objects are immutable: every transform returns a new `Image` and leaves the original unchanged.
They can't be constructed with `new`, cloned or serialised; use the static constructors.

## Loading

```php
Image::fromFile(string $path, array $options = []): Image
Image::fromString(string $data, array $options = []): Image
```

`fromFile()` reads the file with PHP's own file functions, so `open_basedir` and stream wrappers apply.
Only the formats in `libvips.loaders` load; anything else throws `UnsupportedFormatException`. The format
comes from the data, never from the file name.

Options (all optional):

| Option | Type | Meaning |
|---|---|---|
| `maxWidth`, `maxHeight`, `maxPixels`, `maxFrames`, `maxTotalPixels` | int > 0 | Lower the matching `libvips.max_*` limit for this load. A value above the INI limit is a `ValueError`. |
| `failOn` | `'none'`, `'truncated'`, `'error'`, `'warning'` | Make decoding stricter than `libvips.fail_on`. |
| `allFrames` | bool | Load every frame of an animation (default `true`); `false` loads the first frame only. |

Limits are checked from the header, before any pixels are decoded, and throw `LimitExceededException`.
Decoding happens later, when an operation needs the pixels, so a damaged file can throw `DecodeException`
from a save or a thumbnail rather than from the load.

```php
Image::blank(int $width, int $height, array|string $background = 'white'): Image
```

A new image filled with one colour. Colours are `'white'`, `'black'`, `'transparent'`, `'#rgb'`,
`'#rrggbb'`, `'#rrggbbaa'`, or a list of 3 or 4 integers from 0 to 255.

## Reading properties

| Method | Returns |
|---|---|
| `width(): int`, `height(): int` | The size of one frame. |
| `frames(): int` | Number of frames (1 for a still image). |
| `format(): ?Format` | The format it was loaded from; `null` for `blank()` images. |
| `hasAlpha(): bool`, `bands(): int` | Whether there's an alpha band; the number of bands. |
| `orientation(): int` | The EXIF orientation, 1 to 8 (1 when there's none). |
| `frameDelays(): array` | Each frame's delay in milliseconds. |
| `loopCount(): int` | Animation loop count; 0 loops forever. |
| `hasIccProfile(): bool` | Whether there's an embedded colour profile. |
| `colourspace(): string` | libvips' interpretation, such as `'srgb'`, `'b-w'` or `'cmyk'`. |
| `pixelAt(int $x, int $y): array` | `['red' => …, 'green' => …, 'blue' => …, 'alpha' => …]`, 0 to 255, from the first frame. |

## Transforming

Every transform applies to each frame of an animation.

```php
thumbnail(int $width, ?int $height = null, Crop $crop = Crop::None, Size $size = Size::Down, bool $autoOrient = false): Image
```

The fastest way to make a smaller image: it shrinks while decoding where the format allows. With no
`$height`, the height follows the aspect ratio. `$crop` fills the box exactly (`Centre`, `Attention`
for the most interesting area, or `Entropy`); with `Crop::None` the image fits inside it. `$size`:
`Down` only shrinks, `Both` shrinks or enlarges, `Force` distorts to the exact size (and needs a
height). `$autoOrient` applies the EXIF orientation first.

| Method | What it does |
|---|---|
| `resize(int $width, int $height)` | Scales to exactly this size. |
| `crop(int $x, int $y, int $width, int $height)` | Cuts out an area. |
| `embed(int $x, int $y, int $width, int $height, array\|string $background = 'transparent')` | Places the image at (`$x`, `$y`) of a canvas of this size: adds padding, cuts, or both. `$background` fills what the image doesn't cover. The result is 8-bit sRGB. |
| `rotate(float $degrees, array\|string $background = 'transparent')` | Turns clockwise. Right angles move pixels; other angles resample to 8-bit sRGB and fill the corners with `$background`. |
| `flip(Direction $direction)` | Mirrors `Horizontal`ly, `Vertical`ly, or `Both`. |
| `autoOrient()` | Applies the EXIF orientation and resets it to 1. |
| `composite(Image $overlay, int $x, int $y, BlendMode $mode = BlendMode::Over)` | Draws the overlay's first frame at (`$x`, `$y`) of every frame. `BlendMode`: `Over`, `Multiply`, `Screen`, `Overlay`. The result is 8-bit sRGB. |
| `multiplyAlpha(float $factor)` | Multiplies the alpha band by `$factor` (0 to 1), adding an alpha band if needed. |
| `flatten(array\|string $background = 'white')` | Composites onto an opaque background and drops the alpha band. |
| `addAlpha()` | Adds an opaque alpha band, unless there is one. |
| `toColourspace(string $space)` | `'srgb'`, `'b-w'`, `'cmyk'`, `'lab'`, `'scrgb'`, `'rgb16'` or `'grey16'`. |
| `sharpen(float $sigma = 0.5, float $x1 = 2.0, float $m1 = 0.0, float $m2 = 3.0)` | Unsharp mask on the lightness, as libvips' `sharpen`. |
| `blur(float $sigma)` | Gaussian blur. `$sigma` is the standard deviation in pixels, 0 to 100; the larger it is, the longer it takes. |
| `stripMetadata(bool $keepIcc = true)` | Drops EXIF, XMP, IPTC, comments and orientation; keeps the frame layout, delays and loop count, and the colour profile when `$keepIcc`. |

The result of a transform is checked against the INI limits too, so you can't, for example, enlarge an
image past `libvips.max_pixels`.

## Saving

```php
writeToFile(string $path, ?Format $format = null, array $options = []): void
writeToString(Format $format, array $options = []): string
```

Only the formats in `libvips.savers` can be saved. `writeToFile()` uses the format it was loaded from
when `$format` is `null`; the file name's extension is ignored. Plain files are replaced atomically
(written to a temporary file in the same directory, then renamed), keeping the existing file's
permissions.

Metadata is stripped by default, except the colour profile. Options:

| Option | Formats | Values |
|---|---|---|
| `quality` | JPEG, WebP, AVIF, JPEG XL | 1 to 100 |
| `lossless` | WebP, AVIF, JPEG XL | bool |
| `effort` | GIF (1–10), WebP (0–6), AVIF (0–9), JPEG XL (1–9) | int; higher is slower and smaller |
| `progressive`, `optimizeCoding` | JPEG | bool |
| `compression` | PNG | 0 to 9 (default 9) |
| `palette` | PNG | bool: save as an 8-bit palette PNG |
| `dither`, `bitdepth` | GIF | 0 to 1; 1 to 8 |
| `distance` | JPEG XL | 0 to 15; can't be combined with `quality` |
| `stripMetadata` | all | bool (default `true`) |
| `keepIcc` | all | bool (default `true`): keep the colour profile when stripping |

An option the format doesn't take is a `ValueError`.

## Enums

| Enum | Cases |
|---|---|
| `Format` (backed by `string`) | `Jpeg` (`'jpeg'`), `Png`, `Gif`, `Webp`, `Avif`, `Jxl` |
| `Crop` | `None`, `Centre`, `Attention`, `Entropy` |
| `Size` | `Down`, `Both`, `Force` |
| `Direction` | `Horizontal`, `Vertical`, `Both` |
| `BlendMode` | `Over`, `Multiply`, `Screen`, `Overlay` |

## The `Vips` class

| Method | Returns |
|---|---|
| `Vips::version(): string` | The libvips version, such as `'8.18.0'`. |
| `Vips::loadableFormats(): array` | The `Format`s this process can load: allowed by `libvips.loaders` and supported by libvips. |
| `Vips::savableFormats(): array` | The `Format`s this process can save. |
| `Vips::memoryStats(): array` | libvips' own memory counters: `memory`, `memoryHighwater`, `allocations`, `files`. |

## Exceptions

All extend `Vips\Exception`, which extends `RuntimeException`. Invalid arguments throw PHP's own
`ValueError` or `TypeError`.

| Exception | When |
|---|---|
| `UnsupportedFormatException` | The data isn't in an allowed format, or the format can't be saved. |
| `LimitExceededException` | The image is larger than a limit allows. |
| `DecodeException` | The data is damaged, or stricter than `failOn` allows. |
| `EncodeException` | The encoder failed to produce the output. |
| `TimeoutException` | An evaluation took longer than `libvips.max_eval_time`. |
| `Exception` | Anything else, such as a file that can't be opened or written, or the environment having changed since startup. |
