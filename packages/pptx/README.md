<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/One-Learning-Community/quoin/main/art/quoin-logo-dark.svg">
  <img alt="Quoin" src="https://raw.githubusercontent.com/One-Learning-Community/quoin/main/art/quoin-logo.svg" width="177">
</picture>

# quoin/pptx

This package exports a [Quoin](../../README.md) document as a PowerPoint (.pptx) file. Each page of the document becomes a slide, and everything on it can be edited in PowerPoint.

**Documentation:** [PowerPoint export](https://one-learning-community.github.io/quoin/guide/powerpoint-export.html)

## Install

```
composer require quoin/pptx
```

You need PHP 8.4+ with `ext-zip`, and `quoin/core`.

## Use

```php
use Quoin\{Document, Page, Text};
use Quoin\Pptx\PptxExporter;

use function Quoin\in;

$document = Document::make(
    Page::size(in(13.333), in(7.5))->margin(in(0.6))->body(Text::h1('Photosynthesis')),
);

$document->export(new PptxExporter())->save('lesson.pptx');
```

With `quoin/laravel` you can write `Quoin::view('lesson', $data)->pptx()->download('lesson.pptx')`, and add `?format=pptx` to a preview route.

## What's on the slides

Quoin lays the pages out as it does for a PDF, and places everything where the PDF has it:

- A paragraph is one text box. The first heading on a slide is its title.
- Lists have real bullets and numbers, and tables are PowerPoint tables.
- Equations are PowerPoint equations.
- SVG stays SVG, with a picture beside it for programs that can't show it.
- A box with a background or border is grouped with what's inside it, so a card moves as one.
- Links work, and the entries of a table of contents jump to their slides.

Content that doesn't fit on its slide continues on another one. To keep it on one slide, use `Page::fitContent()`, which makes the content smaller until it fits.

Pages can have speaker notes (`Page::notes()`), which no other format shows. To use your own PowerPoint template's look, pass `new PptxOptions(template: 'school.potx')`.

Text without a color of its own takes the template's, and `accent-1` to `accent-6` are its accent colors.

Fonts are named, not embedded, so the reader's computer supplies them.

Anything approximated or left out is reported through `ExportOptions::onWarning` with the node's path, and strict mode throws on what's left out. The documentation lists these.
