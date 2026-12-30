# Word export

::: tip Word lays out its own pages
Word, LibreOffice and Google Docs lay out the file themselves, so spacing and page breaks can differ slightly from the PDF. Check exported files in the readers your users have, and [report what looks wrong](https://github.com/One-Learning-Community/quoin/issues).
:::

You can export any document as a Word file (`.docx`). People can open and edit it in Word, LibreOffice or Google Docs. It uses the same theme, fonts and named styles as the PDF.

Word export lives in its own package, so apps that only make PDFs don't have to install it:

```
composer require quoin/docx
```

::: code-tabs#style
@tab Laravel
```php
$invoice = Quoin::view('pdf.invoice', compact('invoice'));

return $invoice->pdf()->download('invoice.pdf');    // PDF
return $invoice->docx()->download('invoice.docx');  // Word
```
@tab PHP
```php
use Quoin\{Document, Page, Text};
use Quoin\Docx\DocxExporter;

$document = Document::make(Page::letter()->body(Text::make('Hello')));

$document->export(new DocxExporter())->save('hello.docx');
```
:::

In Laravel, `->docx()` returns a `PendingOutput`. It has the same `toString()`, `save()`, `store()`, `download()` and `inline()` methods as a PDF.

If `quoin/docx` isn't installed, the export throws `MissingExporter` with the command to run. Preview routes show a Word file when you add `?format=docx`. When the package is missing, they show a 404 with the install command.

## What readers see

Word, LibreOffice and Google Docs each lay out the pages themselves. So a page break can land a line or two away from where it is in the PDF.

The layout is written in a form that all three understand:

- A column flows as paragraphs.
- A row of short inline items (text, links, badges) that the PDF sets on one line becomes one paragraph. Any other row becomes a table with no borders, at the widths the PDF uses.
- A box with padding, a border or a background becomes a table with one cell.
- Lists are real Word numbering.
- Tables, links, headings, page numbers and pagination rules such as keep-together carry over.
- Each run of pages with the same size, margins, header, footer and layers becomes a Word section of its own. That's how a landscape page, or a page without the header, comes out as it does in the PDF.

A few more things carry over:

- Headers and footers, including first-page and even-page ones (Word's "Different First Page" and "Different Odd & Even Pages") and mirrored margins.
- A kept-together table, or a kept-together box that Word draws as a table, stays on one page.
- A heading gets keep-with-next, so it isn't left alone at the bottom of a page.
- Code blocks come out as shaded paragraphs or tables in the mono font. The colors need `phiki/phiki`.
- A table that's too wide for its box gets the same shrunk column widths as the PDF. The export reports each such table at its own path.

Some things are approximated or left out. The ones in the table below are reported as a warning with the node's path, and [strict mode](./rich-text.md#strict-mode) fails on anything left out.

The way the layout itself is written applies to every document, so it isn't reported each time. That covers rows as paragraphs or tables, boxes as one-cell tables, header and footer distances, fonts by name, and colors with transparency blended onto white.

Word has no opacity. So each color of a faded node is blended onto what lies beneath it, which is the fill around it, or white if there isn't one. Text backgrounds keep their exact color.

In the table, ≈ means the feature is approximated and ✗ means it's left out:

| In the PDF | In Word |
|---|---|
| Font weights other than regular and bold | ≈ bold from 600, regular below |
| Fixed heights, flexible spacers in a column, wrapping rows | ≈ |
| [`fitContent()`](./pages.md#fitting-content-on-one-page) | ≈ on a page, a text, or a box: the content keeps its full size |
| `min-lines` above 2 | ≈ Word keeps 2 lines together |
| Table cell `justify` other than start, center or end | ≈ top |
| Table row or cell `height` or `min-height` | the row's minimum height, so Word grows the row if its text needs more room. A fixed `height` on a cell is reported as ≈ |
| `height` or `min-height` on a cell that spans rows | ≈ shared evenly among its rows |
| A block link around several paragraphs | ≈ a link on each paragraph's text |
| A border wider than 12pt, a font size above 1638pt, a page larger than 22 inches | ≈ clamped to what Word takes |
| A font size of 0 | the smallest size Word allows (half a point), not reported |
| A table with more than 63 columns, or a `colspan` past column 1000 | ≈ Word shows 63 columns at most, and the span is clamped |
| A row whose items cannot shrink and run past its box | ≈ the content runs past the edge, as in the PDF |
| Corner radius on a box | ✗ left out |
| Corner radius on a badge in a line of text | ≈ square corners |
| List numbers below 1, or roman numerals above 3999 | ≈ typed as text, which Word does not renumber |
| A list item whose number is not the previous one plus one (`withValue()`, `<li value>`) | ≈ starts a new Word list at that number |
| An image, QR code or SVG in a background (before anything else in it) or alone in an overlay place | ≈ a floating picture at the same place on every page. Word draws it with the header, so an overlay sits behind the body's text |
| Anything else in a background or overlay layer, a border or background on a layer picture, PDF page templates, embedded PDF pages | ✗ left out |
| Styled QR codes without Imagick | ≈ plain squares |
| SVG text | ≈ in the system's fonts |
| Alt text on an image or SVG | the picture's description in Word, which is empty for a decorative one. An image without alt text gets an empty description, not "image" |
| Equations | in Cambria Math, whatever the PDF's math font is. LibreOffice ignores their color and size ([below](#equations-in-word)) |
| Pictures without the PHP extension they need (below) | ✗ left out |

### Columns

A [column flow](./layout.md#column-flow) can become real Word columns. For that, it has to sit on the page with only plain wrappers around it. A plain wrapper is a box with no border, background, padding, width, height or alignment.

Such a flow becomes a section of its own that starts on the same page. The section has real Word columns, with the count, the widths, the gaps and the rule, and they stay editable in Word. Full-width content before and after it sits in one-column sections of its own. A `ColumnBreak` becomes a Word column break. Content in a flow is sized to the column, as it is in the PDF.

Word levels columns itself before a section break, so the columns end level in Word as they do in the PDF. The rule in Word is Word's plain line. The width and color the PDF uses don't carry over.

A flow inside a box, such as a bordered or padded view or a card, comes out as one column, because Word has no columns inside boxes. It's reported as approximated, with the flow's path.

### Table of contents

A [table of contents](./pages.md#tables-of-contents) becomes a real Word table of contents field. It's filled in with the entries and the page numbers from the PDF layout, so readers see them as soon as they open the file. Word paginates a little differently from the PDF, so a number can be a page off. For exact numbers, right-click the table in Word and choose Update Field.

An updated field rebuilds itself from Word's Heading 1 to Heading 4 styles. That means two things are lost after an update:

- `toc(false)` and markup's `toc` option. The headings come back.
- A level set with `bookmark($title, $level)`. The heading's own level is used.

To get those page numbers, Word export lays out the pages the way a PDF export does. It only does this for a document that has a table of contents, and it costs about as much as a PDF export.

If the page layout can't run, for instance because a font isn't registered, the export still succeeds. The field is written without page numbers, and Update Field in Word fills them in.

If speed matters more to you than having numbers when the file is first opened, turn the layout off. The entries are still listed and linked. They have no page numbers until the reader updates the field:

::: code-tabs#style
@tab Laravel
```php
// config/quoin.php
'docx' => [
    'toc_page_numbers' => false,
],
```
@tab PHP
```php
use Quoin\Docx\{DocxExporter, DocxOptions};

$document->export(new DocxExporter(), new DocxOptions(tocPageNumbers: false))->save('report.docx');
```
:::

`DocxOptions` takes the same `theme`, `fonts`, `onWarning` and `strict` as `ExportOptions`. Its `rsvgConvert` setting draws SVG with `rsvg-convert` ([below](#svg-in-word)). You can read the two Word-only settings back with `tocPageNumbers()` and `rsvgConvert()`.

### Fonts in Word

Word has no way to embed these fonts, so the file only names each font. If a reader doesn't have the font installed, Word picks a stand-in. To help it pick a close one, each font's PANOSE number, family class and pitch are written in the document's font table. Word then picks a sans-serif for Inter and a monospace for Cousine.

If you'd like Word to use a font that every machine has, set the name Word should see. The PDF keeps using the font file:

```php
$fonts = (new FontSet())->withWordName('Inter', 'Arial');

$document->export(new DocxExporter(), new ExportOptions(fonts: $fonts))->save('hello.docx');
```

In Laravel, set the names in `config/quoin.php`:

```php
'font_word_names' => ['Inter' => 'Arial'],
```

A Word name does one more thing. Some layout is measured from the font, such as choice markers centered on their labels. With a Word name, that layout stays exact in Word.

The bundled Cousine is written as Courier New without any setting. The pairs in this table are metric-compatible, so lines break in the same places whichever font a reader has:

| Bundled font | Word name |
|---|---|
| Arimo | Arial |
| Tinos | Times New Roman |
| Cousine | Courier New |
| Carlito | Calibri |
| Caladea | Cambria |

A family that the font set doesn't know is written as it is, with an unspecified family class.

### Equations in Word

[Equations](./equations.md) are written as live Word equations (OMML). They're always in Cambria Math, whatever math font the PDF uses. A block equation is a paragraph of its own with an explicit alignment. An inline equation sits among the runs of its line. Both stay editable in Word's equation editor.

Editors handle them differently:

- Word and Google Docs open and show them.
- LibreOffice shows them but ignores the color and size set on math runs.
- Apple Pages can't open a Word file that has equations. Send such documents to Pages users as PDF.

### Pictures

Word shows PNG, JPEG, GIF and BMP as they are. Everything else is drawn into a picture at the size the PDF gives it, so it looks the same in Word, LibreOffice and Google Docs. This table shows what each kind becomes and what you need installed for it:

| In the PDF | In Word | Needs |
|---|---|---|
| WebP and AVIF images | converted to PNG | `ext-gd` |
| Image `cover` | cropped to the box from the middle | `ext-gd` (else ≈ `contain`) |
| Opacity on an image, QR code or SVG | faded in the picture | `ext-gd` |
| QR codes | sharp squares at 300 dpi | `ext-gd` |
| Styled QR codes (shapes, eyes, colors, gradients) | drawn as in the PDF at 300 dpi | `ext-imagick` and `bacon/bacon-qr-code` |
| SVG | drawn at 300 dpi, and nothing outside the file is loaded | `rsvg-convert` (recommended) or `ext-imagick` that reads SVG ([below](#svg-in-word)) |

Word export uses Imagick for styled QR codes, and for SVG when there's no `rsvg-convert`. [PowerPoint export](./powerpoint-export.md#pictures) does the same. PDF and HTML don't use it.

#### SVG in Word

<a id="svg-with-rsvg-convert"></a>

Word can't take an SVG as it is, so each one is drawn into a picture. Two programs can do that. If you have neither, SVGs are left out of the Word file and reported:

- **librsvg's `rsvg-convert`** (recommended). It's a small command-line program, not a PHP extension, so you don't need Imagick. It draws gradients, patterns, clip paths, masks, filters and dashed strokes.
- **Imagick**, when its ImageMagick build reads SVG. How well it draws them depends on how ImageMagick was built. Many builds use ImageMagick's own basic renderer. That renderer paints gradients and patterns solid black, and leaves out clip paths and dashed strokes.

To use `rsvg-convert`, install it and give it the path:

```bash
apt install librsvg2-bin    # Debian, Ubuntu
apk add rsvg-convert        # Alpine
brew install librsvg        # macOS
which rsvg-convert          # the path to give Quoin
```

::: code-tabs#style
@tab Laravel
```ini
# .env
QUOIN_RSVG_CONVERT=/usr/bin/rsvg-convert
```
@tab PHP
```php
use Quoin\Docx\{DocxExporter, DocxOptions};

$document->export(new DocxExporter(), new DocxOptions(rsvgConvert: '/usr/bin/rsvg-convert'))->save('report.docx');
```
:::

In Laravel, the config key is `docx.rsvg_convert`, which reads `QUOIN_RSVG_CONVERT` by default. Leave it unset or empty to use Imagick.

A few things to know:

- `rsvg-convert` is run through `proc_open()`, so that function must be enabled.
- The path must be absolute. The export throws if it isn't an executable file, or if `rsvg-convert --version` doesn't answer as rsvg-convert. So a wrong setting shows up on the first export.
- Each SVG is cleaned first, as it is for Imagick. Images, links to files and outside `url()`s are taken out. The rest is passed on standard input, so nothing outside the file can be loaded.
- If `rsvg-convert` fails on an SVG, or takes longer than 30 seconds, Imagick draws that one instead, when it can.
- `rsvg-convert` draws some things the PDF doesn't draw yet ([what's drawn](./images-and-links.md#what-s-drawn)), such as clip paths, patterns and filters. So the Word picture can show more than the PDF.
- With either program, text in an SVG is set in the server's system fonts, not your document's fonts.
- On Windows, PHP can't read the program's output as it arrives. So a large picture can wait out the 30 seconds and fall back to Imagick.
