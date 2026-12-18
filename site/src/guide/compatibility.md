# Versions and compatibility

The packages follow [Semantic Versioning](https://semver.org/).

## Before 1.0

The current version is 0.23. Until 1.0, a minor version (0.23 to 0.24) may change the API, and the [changelog](https://github.com/One-Learning-Community/quoin/blob/main/CHANGELOG.md) lists every change. A patch version (0.23.0 to 0.23.1) only fixes bugs. Require a minor version with a caret, such as `^0.23`, and Composer won't move you past it.

## From 1.0

A breaking change to the public API waits for the next major version (2.0). Minor versions add features, and patch versions fix bugs.

## Which versions get fixes

Bug and security fixes go into the latest minor version only. From 1.0, upgrading to the latest minor within a major version is safe by the promise above, so fixes aren't backported to older minors. Before 1.0, fixes go into the latest 0.x minor, which may itself change the API. Security problems are reported privately, as the [security policy](https://github.com/One-Learning-Community/quoin/blob/main/SECURITY.md) describes; [Untrusted input](./untrusted-input.md) says which inputs are safe to fill from user content.

## The three packages move together

`quoin/core`, `quoin/laravel` and `quoin/docx` share one version number and are released together. Word export and the Blade package use parts of the core that aren't public, so install the same minor version of each. Composer enforces this, in 0.x and in 1.x: `quoin/docx` and `quoin/laravel` both pin `quoin/core` with a tilde, such as `~0.23.0` now and `~1.0.0` at 1.0, so the minors stay aligned. A patch release can move forward on its own; a minor release needs all three. If a patch ever has to change something one package uses from another, every package raises its minimum patch version (`~1.0.3`). Equations come from `phactorial/phactorial`, which is a separate version line with its own releases. The packages require `^1.0`, and Phactorial makes no breaking changes within 1.x, so any later 1.x release fits.

## What the promise covers

- The PHP API in this guide and the [reference](/reference/blade-tags.md): the elements (`Text`, `View`, `Table`, `ColumnFlow` and the rest), their setters, styles and themes, fonts, the exporters (`Document::toPdf()`, `toHtml()` and `export(new DocxExporter())`) and their options, and the exceptions they throw.
- Exceptions: every one implements `Quoin\Exception\QuoinException`, so one `catch` covers them. A bad argument throws `Quoin\Exception\InvalidArgument`, which is also an `\InvalidArgumentException`. Failures at run time, such as `WriteFailed`, `FontNotFound` and `InvalidStructure`, are `\RuntimeException`s.
- Type hints: `Node`, `Styled`, `Component` and `Quoin\Export\Exporter` are for declaring parameter and return types. Implementing `Node`, `Styled` or `Exporter` yourself isn't supported. `Decorator` and `Component` are the exceptions, since you implement those for your own decorators.
- Options: `PdfOptions`, `HtmlOptions`, `DocxOptions` and the like are built with named arguments, and a minor release may move parameter positions. `ExportOptions` is not for extending.
- Blade tags, their attributes and the style attributes.
- Theme style names, including the decorators' named styles.
- The Laravel config keys, the `Quoin` facade, the preview routes and the Artisan commands.
- Your own decorators: the `Quoin\Decorator\Decorator` interface and the `HasStyle` and `HasVariants` traits, as shown in [Your own decorator](/guide/decorators.md#your-own-decorator). The traits may gain methods in a minor release, and keep their private state and helpers out of your way: state lives under `quoin`-prefixed names, helpers live outside the traits, and any new private trait member will carry the prefix, so your decorator's own properties and methods don't collide. A custom decorator gets no structure role in a tagged PDF.
- Making a `PhpPdfBackend` with its constructor options (`cacheDir` and a `FontCacheFormat`) and passing it to `PdfOptions(backend:)`, as in [Fonts](/guide/fonts.md). `FontStateCache` is internal.

## What it doesn't cover

- **Anything marked `@internal`.** These can change in any release, including a patch. Editors such as PhpStorm warn when you use them.
- **The engine.** The layout engine (`Quoin\Layout`), the tree walk (`Quoin\Tree`), the HTML writer and the text layout classes are internal. The HTML export's font sources (`FontSource`, `GoogleFonts`, `LocalFonts` and the types they use) are public.
- **Custom exporters.** You export through `toPdf()`, `toHtml()` and `export(new DocxExporter())`, which are covered. `Exporter` is a public type for hints, but writing your own isn't supported.
- **The packages' own classes behind the public API.** The Blade tags, Artisan commands and preview routes are covered, but the PHP classes that implement them aren't. Nor are the Word export's internals.
- **Custom backends.** The `Quoin\Backend` interfaces and the `Quoin\Paint` display list are internal. The built-in PDF writer is the only backend, which leaves room to add things like tagged PDF without a breaking change.
- **Exact output.** The PDF, HTML and Word files a document produces can differ between versions. A bug fix can move a line or a page break, and the bytes of the files change too. Content isn't dropped without a warning, and a fix that changes layout is listed in the changelog.
- **Word layout.** Word, LibreOffice and Google Docs lay out a Word file themselves, so page breaks in a Word file can differ from the PDF.

## Requirements

The packages need PHP 8.4 or newer, and Laravel 12 or 13 for the Blade package. Support for a PHP or Laravel version is dropped only in a minor or major version, never in a patch, and the changelog says so.
