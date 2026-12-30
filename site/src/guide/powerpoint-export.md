# PowerPoint export

You can export any document as a PowerPoint file (`.pptx`). Each page becomes a slide. People can edit the text, tables, lists, and equations on it.

PowerPoint export lives in its own package:

```
composer require quoin/pptx
```

::: code-tabs#style
@tab Laravel
```php
return Quoin::view('slides.lesson', compact('lesson'))
    ->pptx()
    ->download('lesson.pptx');
```
@tab PHP
```php
use Quoin\{Document, Page, Text};
use Quoin\Pptx\PptxExporter;

use function Quoin\in;

$document = Document::make(
    Page::size(in(13.333), in(7.5))->margin(in(0.6))->body(Text::h1('Photosynthesis')),
);

$document->export(new PptxExporter())->save('lesson.pptx');
```
:::

In Laravel, `->pptx()` returns a `PendingOutput`. It has the same `toString()`, `save()`, `store()`, `download()`, and `inline()` methods as a PDF. Preview routes show the slides when you add `?format=pptx`.

If `quoin/pptx` isn't installed, `->pptx()` throws `MissingExporter` with the command to run.

## Set up a slide

A slide is a page, so set the page size to the size of a slide. PowerPoint's widescreen slide is 13.333 by 7.5 inches:

::: code-tabs#style
@tab Laravel
```blade
<x-doc::page size="13.333in 7.5in" margin="0.6in">
  <x-doc::h1>Photosynthesis</x-doc::h1>
</x-doc::page>
```
@tab PHP
```php
Page::size(in(13.333), in(7.5))->margin(in(0.6))->body(Text::h1('Photosynthesis'));
```
:::

A PowerPoint file has one slide size for all its slides. It comes from the first page. If a later page has another size, that's reported, and its content stays where the page had it.

Text sizes made for paper are small on a slide. Set larger ones in your [theme](./styles.md).

If a page's content doesn't fit on its slide, it continues on another slide, as it continues on another page in a PDF. The export reports how many slides that made.

## What's on the slides

Quoin lays out the pages as it does for a PDF, and puts everything at the same place on the slide:

- A paragraph is one text box, with its bold, colors, and links.
- The first heading on a slide is the slide's title. PowerPoint shows it in the outline, and screen readers use it.
- Lists have PowerPoint's own bullets and numbers.
- Tables are PowerPoint tables.
- Page numbers are slide numbers, and PowerPoint updates them. The total from `{total}` is plain text.
- Equations are PowerPoint equations, so you can click into them and edit them. Programs that can't show them get a picture of the equation, or text for an equation in a line.
- Alt text carries over to pictures.

A box with a background or a border is grouped with what's inside it, so you can move a card in one piece. PowerPoint can't put a title or a table in a group, so a box that holds one stays ungrouped.

### Links and tables of contents

A link opens its web page. A link around a picture or a paragraph works on the whole box.

In a [table of contents](./pages.md#tables-of-contents), each entry shows the number of its slide and jumps to it. PowerPoint doesn't update these numbers if you move slides later.

### Fonts

The file names each font but doesn't contain it. If a computer doesn't have the font, PowerPoint uses another one, and lines can break in other places. To name a font that people already have, set its Word name. PowerPoint export uses the same names as [Word export](./word-export.md#fonts-in-word):

```php
$fonts = (new FontSet())->withWordName('Inter', 'Arial');

$document->export(new PptxExporter(), new PptxOptions(fonts: $fonts))->save('lesson.pptx');
```

### Pictures

PNG, JPEG, GIF, and BMP images go in as they are. An SVG goes in as SVG with a PNG beside it, because older programs show only the PNG. This table shows what needs something installed:

| In the document | On the slide | Needs |
|---|---|---|
| WebP and AVIF images | converted to PNG | `ext-gd` |
| QR codes | a PNG | `ext-gd` |
| Styled QR codes | a PNG drawn as in the PDF | `ext-imagick` and `bacon/bacon-qr-code` |
| SVG | the SVG and a PNG | `rsvg-convert` (recommended), or an `ext-imagick` that reads SVG |

Without what it needs, a picture is left out and reported. A styled QR code is drawn with plain squares instead.

[SVG in Word](./word-export.md#svg-in-word) explains how to install `rsvg-convert`. Then give the export its path:

::: code-tabs#style
@tab Laravel
```ini
# .env
QUOIN_RSVG_CONVERT=/usr/bin/rsvg-convert
```
@tab PHP
```php
use Quoin\Pptx\{PptxExporter, PptxOptions};

$document->export(new PptxExporter(), new PptxOptions(rsvgConvert: '/usr/bin/rsvg-convert'))->save('lesson.pptx');
```
:::

`PptxOptions` takes the same `theme`, `fonts`, `onWarning`, and `strict` as `ExportOptions`.

## What's different from the PDF

These are reported as a warning with the node's path. [Strict mode](./rich-text.md#strict-mode) fails on anything left out. In the table, ≈ means the feature is approximated and ✗ means it's left out:

| In the PDF | In PowerPoint |
|---|---|
| Content that runs over its page | ≈ continues on another slide |
| Pages of different sizes | ≈ every slide has the first page's size |
| A page smaller than 1 inch or larger than 56 inches | ≈ clamped to what PowerPoint takes |
| Font weights other than regular and bold | ≈ bold from 600, regular below |
| A badge in a line of text | ≈ highlighted text |
| A list with boxes, tables, or pictures in its items | ≈ separate text boxes |
| Boxes, rows, or badges in a table cell | ≈ lines of text with the box's color behind them |
| Pictures in a table cell | ✗ left out |
| Styled QR codes without Imagick | ≈ plain squares |
| SVG text | ≈ in the system's fonts |
| PDF page templates and embedded PDF pages | ✗ left out |

Two more things to know:

- PowerPoint breaks the lines of a paragraph itself, so a line can end at another word than in the PDF.
- There's no way yet to add speaker notes, animations, or transitions, or to start from your own PowerPoint template.
