# Security policy

## Reporting a vulnerability

Please report vulnerabilities privately through GitHub:
[report a vulnerability](https://github.com/xenforo-ltd/php-libvips/security/advisories/new). Don't open
a public issue.

Include what you found, how to reproduce it (a sample file helps), and the versions of PHP, libvips and
libheif involved. We'll acknowledge your report, keep you updated while we work on a fix, and credit you
in the advisory unless you'd rather we didn't.

## Scope

In scope: the extension's own code and its defaults. For example, a way to bypass a limit or the format
allowlist, to reach a codec the extension should keep out of reach, to escape `open_basedir`, or to
crash or corrupt memory through the extension.

Bugs inside libvips or its codecs belong with those projects, though we'd like to hear about any the
extension could contain. [docs/security.md](docs/security.md) describes the threat model and the known
limitations.

## Supported versions

During the 0.x alpha, only the latest release gets security fixes.
