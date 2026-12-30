# Versions and compatibility

The packages follow [Semantic Versioning](https://semver.org/).

## The promise

The current version is 1.1. A breaking change to the public API waits for the next major version (2.0). Minor versions add features, and patch versions fix bugs. If you require `^1.0`, Composer takes every 1.x release and nothing past it. The [changelog](https://github.com/One-Learning-Community/quoin/blob/main/CHANGELOG.md) lists every change.

Before 1.0, a 0.x minor version could change the API. You don't need to change any code to upgrade from 0.23 to 1.0.

## Which versions get fixes

Bug and security fixes go into the latest minor version only. The promise above makes it safe to upgrade to the latest minor within a major version, so fixes aren't backported to older minors.

Please report security problems privately, as the [security policy](https://github.com/One-Learning-Community/quoin/blob/main/SECURITY.md) describes. [Untrusted input](./untrusted-input.md) says which inputs are safe to fill from user content.

## The packages move together

`quoin/core`, `quoin/laravel`, `quoin/docx`, and `quoin/pptx` share one version number and are released together. Word export, PowerPoint export, and the Blade package use parts of the core that aren't public, so you need the same minor version of each.

Composer enforces this for you. `quoin/docx`, `quoin/pptx`, and `quoin/laravel` pin `quoin/core` with a tilde, such as `~1.1.0`, so the minors stay aligned. A patch release can move forward on its own. A minor release needs all of them. If a patch ever has to change something one package uses from another, every package raises its minimum patch version (`~1.1.3`).

Equations come from `phactorial/phactorial`, which has its own version line and its own releases. The packages require `^1.0`, and Phactorial makes no breaking changes within 1.x, so any later 1.x release fits.

## What the promise covers

- The PHP API in this guide and the [reference](/reference/blade-tags.md). That means the elements (`Text`, `View`, `Table`, `ColumnFlow` and the rest), their setters, styles and themes, and fonts. It also means the exporters (`Document::toPdf()`, `toHtml()`, `export(new DocxExporter())`, and `export(new PptxExporter())`), their options, and the exceptions they throw.
- Exceptions. Every one implements `Quoin\Exception\QuoinException`, so one `catch` covers them. A bad argument throws `Quoin\Exception\InvalidArgument`, which is also an `\InvalidArgumentException`. Failures at run time, such as `WriteFailed`, `FontNotFound` and `InvalidStructure`, are `\RuntimeException`s.
- Type hints. `Node`, `Styled`, `Component` and `Quoin\Export\Exporter` are for declaring parameter and return types. Implementing `Node`, `Styled` or `Exporter` yourself isn't supported. `Decorator` and `Component` are the exceptions, because you implement those for your own decorators.
- Options. You build `PdfOptions`, `HtmlOptions`, `DocxOptions`, `PptxOptions`, and the like with named arguments, and a minor release may move parameter positions. `ExportOptions` is not for extending.
- Blade tags, their attributes and the style attributes.
- Theme style names, including the decorators' named styles.
- The Laravel config keys, the `Quoin` facade, the preview routes and the Artisan commands.
- Your own decorators. This covers the `Quoin\Decorator\Decorator` interface and the `HasStyle` and `HasVariants` traits, as shown in [Your own decorator](/guide/decorators.md#your-own-decorator). The traits may gain methods in a minor release. They keep their private state and helpers out of your way, so your decorator's own properties and methods don't collide with them: state lives under `quoin`-prefixed names, helpers live outside the traits, and any new private trait member will carry the prefix. A custom decorator gets no structure role in a tagged PDF.
- Making a `PhpPdfBackend` with its constructor options (`cacheDir` and a `FontCacheFormat`) and passing it to `PdfOptions(backend:)`, as in [Fonts](/guide/fonts.md). `FontStateCache` is internal.

## What it doesn't cover

- **Anything marked `@internal`.** These can change in any release, including a patch. Editors such as PhpStorm warn when you use them.
- **The engine.** The layout engine (`Quoin\Layout`), the tree walk (`Quoin\Tree`), the HTML writer and the text layout classes are internal. The HTML export's font sources (`FontSource`, `GoogleFonts`, `LocalFonts` and the types they use) are public.
- **Custom exporters.** You export through `toPdf()`, `toHtml()`, `export(new DocxExporter())`, and `export(new PptxExporter())`, which are covered. `Exporter` is a public type for hints, but writing your own isn't supported.
- **The packages' own classes behind the public API.** The Blade tags, Artisan commands and preview routes are covered, but the PHP classes that implement them aren't. Nor are the internals of the Word and PowerPoint exports.
- **Custom backends.** The `Quoin\Backend` interfaces and the `Quoin\Paint` display list are internal. The built-in PDF writer is the only backend. That leaves room to add things like tagged PDF without a breaking change.
- **Exact output.** The PDF, HTML, Word, and PowerPoint files a document produces can differ between versions. A bug fix can move a line or a page break, and the bytes of the files change too. Two things do hold: content isn't dropped without a warning, and a fix that changes layout is listed in the changelog.
- **Word layout.** Word, LibreOffice and Google Docs lay out a Word file themselves, so page breaks in a Word file can differ from the PDF.
- **Line breaks in PowerPoint.** The boxes on a slide are where the PDF has them, but PowerPoint breaks the lines of a paragraph itself.

## Requirements

The packages need PHP 8.4 or newer, and the Blade package needs Laravel 12 or 13. Support for a PHP or Laravel version is only dropped in a minor or major version, never in a patch. When that happens, the changelog says so.
