# Installation

## Requirements

You need:

- PHP 8.4 or newer.
- The `ext-mbstring`, `ext-zlib` and `ext-dom` extensions.
- Laravel 12 or 13, if you're using the Blade package.

Two more extensions are only needed for certain features:

- `ext-gd`, if you use WebP, GIF, BMP or AVIF images. PNG and JPEG work without it.
- `ext-zip`, if you export to Word with `quoin/docx` or to PowerPoint with `quoin/pptx`.

The core package has two Composer dependencies, and Composer installs both for you:

- [`dskripchenko/php-pdf`](https://github.com/dskripchenko/php-pdf) writes the PDF files.
- [`phactorial/phactorial`](https://one-learning-community.github.io/phactorial/) builds [equations](./equations.md).

## Installing

Install the package you need with Composer. Most Laravel apps only need the first line:

```bash
composer require quoin/laravel   # Blade tags; pulls in quoin/core
composer require quoin/core      # the engine alone
composer require quoin/docx      # Word export; see Word export
composer require quoin/pptx      # PowerPoint export; see PowerPoint export
```

Laravel finds the service provider and the `Quoin` facade on its own, so there's nothing to register.

`quoin/docx` pulls in `quoin/core`. In Laravel, `->docx()` works as soon as it's installed. See [Word export](./word-export.md). `quoin/pptx` and `->pptx()` work the same way. See [PowerPoint export](./powerpoint-export.md).

## Optional packages

None of these is required. Each one turns on a feature, so install the ones you need.

| Install | What you get |
|---|---|
| `phiki/phiki` | Syntax coloring in code blocks. |
| `bacon/bacon-qr-code` | Styled QR codes: dotted or rounded modules, eye shapes, colors and gradients. |
| `rsvg-convert` | SVG in Word and PowerPoint export. It's a command-line program that comes with librsvg. It doesn't need Imagick, and it draws SVG more faithfully than most Imagick builds. Install it and [give it the path](/guide/word-export.md#svg-in-word). In Laravel you do that with `QUOIN_RSVG_CONVERT` in `.env`. |
| `ext-imagick` | Styled QR codes in Word and PowerPoint export (together with `bacon/bacon-qr-code`). It also draws SVG there when `rsvg-convert` isn't set up, but only if your Imagick build reads SVG. PDF and HTML don't use it. |
| `ext-gd` | In Word and PowerPoint export: WebP and AVIF images and plain QR codes. In Word export also image `cover` and opacity. |

## Checking your fonts

Three fonts come with the package, so your first document renders without any setup:

- Inter, for text.
- Cousine, a monospace font.
- STIX Two Math, for [equations](./equations.md).

All three are under the SIL Open Font License. In Laravel, this command lists every font you can use:

```bash
php artisan quoin:fonts
```

It reports each font file as `ok`, `missing` or `invalid`. To add your own fonts, see [Fonts](./fonts.md).
