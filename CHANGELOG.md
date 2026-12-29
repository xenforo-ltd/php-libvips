# Changelog

All notable changes to this project are listed here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/). Before 1.0, minor versions may break compatibility.

## [0.2.0] - 2026-12-29

### Features

- Add embed() to pad or cut images on a canvas, and blur()

## [0.1.3] - 2026-12-29

### Fixes

- Resize correctly after compositing an animation onto a still of the same height

### Documentation

- Cover Docker and EL10 in the install guide, and correct the AVIF packages

## [0.1.2] - 2026-12-22

### Fixes

- Stop PHP crashing on Alpine 3.15 and 3.16 on ARM64

## [0.1.1] - 2026-12-21

### Fixes

- Write files below execute-only directories on PHP 8.1 with glibc

## [0.1.0] - 2026-12-05

### Features

- Add the extension with its settings, format policy and startup environment
- Load images from strings and files and read their properties
- Save images to strings, stripping metadata by default
- Write files atomically, keeping their permissions and ACLs
- Create blank images and read pixels
- Convert colour spaces, sharpen and strip metadata
- Add alpha operations
- Composite images
- Resize, crop, rotate, flip, orient and make thumbnails

### Documentation

- Add user and contributor documentation

### Other

- Add Docker images for the supported distributions, sanitizers and PIE
- Add the git-cliff configuration
