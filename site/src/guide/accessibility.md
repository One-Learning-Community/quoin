# Accessible PDFs

A normal PDF is a picture of a page. A screen reader sees text in the order it was drawn, with no headings, lists or table cells. A tagged PDF also carries a structure tree that says what each piece of content is, so assistive technology can navigate it. The PDF exporter writes one when you ask for it, and identifies it as PDF/UA-1, the ISO standard for accessible PDFs.

## Turning it on

::: code-tabs#style
@tab PHP
```php
use Quoin\{Document, Page, Text};
use Quoin\Export\PdfOptions;

$document = Document::make(Page::a4()->body(
    Text::h1('Annual report'),
    Text::p('Revenue grew in every region.'),
))
    ->title('Annual report')
    ->lang('en-US');

$document->toPdf(new PdfOptions(tagged: true))->save('report.pdf');
```
@tab Laravel
```php
use Quoin\Laravel\Facades\Quoin;

// The view sets title and lang on its document tag.
return Quoin::view('pdf.report', $data)
    ->tagged()
    ->pdf()
    ->download('report.pdf');
```
:::

A tagged PDF needs a document title and a language. Without them, the export throws `InvalidStructure`. The title is what a reader announces when the file opens, and the language tells a screen reader which pronunciation rules to use. Set them with `Document::title()` and `->lang()`, or with `title` and `lang` on `<x-doc::document>`. Untagged exports don't need either one.

In Laravel, `->tagged()` turns it on for one document, and `->tagged(false)` turns it off. To tag every PDF, set `'tagged' => true` in `config/quoin.php`. A document can still opt out.

## Writing accessible content

The structure comes from how you build the document, so most of the work is choosing the right kind of content.

**Headings.** Use real headings, not bold paragraphs. Real headings are `Text::h1()` to `h4()`, `<x-doc::h1>` to `h4`, or a section or card with a `heading`. A tagged PDF's headings must start at level 1 and must not skip a level. An H3 straight after an H1 is an error in PDF/UA. Sometimes the look you want and the level you need are different. In that case, set the level separately and keep the look:

::: code-tabs#style
@tab Blade
```blade
<x-doc::h3 heading="2">Units</x-doc::h3>
```
@tab PHP
```php
Text::h3('Units')->asHeading(2);
```
:::

A skipped level is reported through `onWarning`, and the message names the heading and its page. In strict mode it throws `InvalidStructure`. The checks apply to tagged output only, and page headers and footers are ignored.

**Alternative text.** Give every image alt text, which is a short description of what it shows. You set it with `alt`. `Svg` and `QrCode` take `alt` too. An SVG without one uses its `<title>`, and a QR code is described as `QR code: <value>`. See [Images, SVG, links and QR codes](./images-and-links.md).

::: code-tabs#style
@tab Blade
```blade
<x-doc::image src="img/chart.png" alt="Revenue by region, 2024 to 2026" />
```
@tab PHP
```php
Image::file('chart.png')->alt('Revenue by region, 2024 to 2026');
```
:::

**Decorative images.** If an image is purely decorative (a rule, a flourish, a background), say so with a blank alt text. That's `->alt('')` in PHP, and `alt=""` in Blade and in markup. The image is then kept out of the structure tree and a screen reader skips it, without a warning.

An image with no `alt` at all is different. Nothing can tell a forgotten description from a deliberate one. So a tagged PDF warns through `onWarning`, with a message that names the fix, and throws `InvalidStructure` in strict mode. The image is still drawn, as an artifact, so a screen reader skips it until you add alt text. An untagged PDF never warns.

The same goes for an SVG with neither `alt` nor `<title>`. An SVG that has a `<title>` but is only decoration takes `alt('')`.

A QR code, an equation and an inline equation follow the same rule. Without alt text, they're described by their default, which is `QR code: <value>` or the formula's linear text. `alt('')` makes them decorative, so they become artifacts and a screen reader skips them.

A Word export writes the same description, and an empty one for an image without alt text. It doesn't warn, because Word output makes no accessibility claim.

Validators such as veraPDF check that alt text exists. They don't check that it's any good. "image" or "chart" passes, and tells the reader nothing. Write what a reader who can't see the image needs to know.

**Equations.** Each equation is a Formula element, and PDF/UA wants every formula to carry alternative text. By default it's the formula's linear text, so a reader hears `x = (−b ± √(b² − 4ac))/(2a)` read out as written. When words would serve the reader better, set them:

::: code-tabs#style
@tab Blade
```blade
<x-doc::equation tex="E = mc^2" alt="Energy equals mass times the speed of light squared" />
```
@tab PHP
```php
Equation::of(Math::tex('E = mc^2'))->alt('Energy equals mass times the speed of light squared');
Span::math(Math::tex('x^2'))->alt('x squared');
```
:::

In markup, MathML's `alttext` attribute is the alt text, and so is the `alt` of a Wiris formula image. Markup has no way to mark an equation as decorative. A missing or blank `alttext` leaves the linear text. In PHP, `alt('')` marks the equation decorative, and `alt(null)` goes back to the linear text.

**Links.** Link text should make sense on its own. A screen reader can list every link in a document, and "click here" tells the reader nothing. Each link is described by the text it covers. A link around an image is described by the image's alt text. A link with no text falls back to its address.

**Tables.** Put column titles in the table's header (`<x-doc::thead>`, or `headerRow()` in PHP) so they're marked as header cells. Row and column spans are written into the structure.

## What gets tagged

| Content | Structure role |
|---|---|
| Headings | H1 to H6. The built-in headings reach H4. |
| Paragraphs and other text | P |
| Lists | L, with LI, Lbl and LBody for each item |
| Tables | Table, with TR, TH and TD. Header cells carry a scope and spans. |
| Images, SVG and QR codes | Figure, with alternative text |
| Equations, block and inline | Formula, with alternative text. An inline one sits inside its paragraph, whose text becomes Span parts. |
| Links | Link, described by their text |
| Block quotes, sections, cards and callouts, code blocks, tables of contents | BlockQuote, Sect, Div, Code, TOC with TOCI |
| Overlay content (`Page::overlay()`) | Tagged like the body, after it, on the run's first page. The repeats on later pages are artifacts. |
| Page headers, footers, backgrounds and template pages, repeated table headers | Artifacts, which are kept out of the reading order |

A custom [decorator](./decorators.md) keeps the roles of what it contains. A [choice list](./decorators.md) is a list too. Each marker is a label whose alternative text says "selected" or "not selected". Those words are English by default. To match the document's language, set them with `ChoiceList::stateText()`, or with `selected-text` and `unselected-text` in Blade. In Laravel, the default comes from the `quoin::choices` translations, so a document in another language needs one translation file, not an attribute on every list.

Overlay text, such as a name placed on a certificate template, is real content, so a screen reader reads it. Overlay content is read once, from the first page of each run of pages. Its repeats on later pages are treated as page furniture.

It's possible for nothing in a document to end up in the structure, for example when it's all headers, backgrounds, a template page and images without alt text. Such a file would pass a validator and still read as empty. So the export warns, and strict mode throws `InvalidStructure`.

## PDF/A

A tagged PDF can also be an archival one. `PdfA::A2a` (or `A3a`) writes a tagged PDF/A file, and `tagged: true` with `PdfA::A2u` gives PDF/A and PDF/UA-1 together. See [Archival PDFs](./pdfa.md).

## Encryption

An [encrypted](./passwords-and-signatures.md) tagged PDF still lets screen readers extract its text, whatever permissions you set. PDF/UA requires that, so no permission setting turns it off.

## Checking your output

[veraPDF](https://verapdf.org/) validates a file against PDF/UA-1:

```bash
verapdf --flavour ua1 report.pdf
```

It reports each rule that failed. A file that passes is a good start, but you're not finished. A validator can see that a figure has alt text, but it can't see whether the text describes the figure. It also can't tell whether the reading order makes sense. Open the PDF with a screen reader (NVDA, VoiceOver) and with Acrobat's accessibility checker before you rely on it.

## Limits

- A paragraph or heading that runs over a page break becomes one structure element on each page, not one element across both.
- A [page template](./pages.md#filling-in-an-existing-pdf) or `PdfPage` is copied in as it is and marked as an artifact, so a screen reader skips it. If the source PDF was tagged, its own tags are carried along unused inside that artifact. Its fonts must be embedded, because PDF/UA requires that of every font in the file. The import doesn't check this.
- Nothing here judges alt text or reading order. Content is read in the order it appears in the document, so put it there in the order a reader should hear it.
- Only PDF export is tagged. HTML exports write `alt` on images, and an equation's own alt as MathML `alttext`. Word exports write an image's alt as the picture's description, which is empty for a decorative image. PowerPoint exports do the same, and the first heading on a slide becomes its title, which screen readers use.
