# Archival PDFs (PDF/A)

PDF/A is the ISO 19005 family of standards for PDFs that are meant to be kept for decades. A PDF/A file is self-contained. Every font is embedded, colors are declared in a color profile, and nothing depends on external content or on features a future viewer might drop. Archives, courts, tax authorities and public bodies often require it. The PDF exporter writes one when you ask for it.

## Turning it on

::: code-tabs#style
@tab PHP
```php
use Quoin\{Document, Page, Text};
use Quoin\Export\{PdfA, PdfOptions};

$document = Document::make(Page::a4()->body(
    Text::h1('Contract 2026-114'),
    Text::p('Signed by both parties.'),
))
    ->title('Contract 2026-114')
    ->lang('en-GB');

$document->toPdf(new PdfOptions(pdfA: PdfA::A2u))->save('contract.pdf');
```
@tab Laravel
```php
use Quoin\Export\PdfA;
use Quoin\Laravel\Facades\Quoin;

return Quoin::view('pdf.contract', $data)
    ->pdfA(PdfA::A2u)   // or ->pdfA('2u')
    ->pdf()
    ->download('contract.pdf');
```
:::

`PdfOptions::withPdfA()` gives you a copy of the options with a level set, or with `null` to go back to a regular PDF. `pdfA()` reads the level back.

In Laravel, `->pdfA()` turns it on for one document. To write every PDF as PDF/A, set `'pdfa' => '2u'` in `config/quoin.php`. A document can still opt out with `->pdfA(null)`, which overrides the config. The config accepts `null` or one of `'1b'`, `'2b'`, `'2u'`, `'2a'`, `'3b'`, `'3u'` and `'3a'`. Anything else throws. See [Configuration](/laravel/configuration.md).

The export embeds an sRGB color profile (sRGB2014) as the file's output intent, so you don't need to supply one. The document's title and author are written to the file's XMP metadata as well as to its info dictionary, because the standard requires both.

## Which level to pick

A level is made of a part (1, 2 or 3) and a conformance letter (b, u or a). This table says when to pick each one:

| Level | Pick it when |
|---|---|
| `PdfA::A2u` | This is the default choice. PDF/A-2 allows transparency and compression, so it takes nearly everything the layout engine draws. CMYK JPEGs are the exception at every level. The "u" means all text maps to Unicode, so it can be searched and copied. |
| `PdfA::A2a` | Pick it when the archive wants accessible files. It writes a [tagged PDF](./accessibility.md) too. |
| `PdfA::A2b` | Pick it when the archive asks for "basic" conformance. "b" only promises that the page looks the same. The "u" files meet it too, so 2u is rarely a worse choice. |
| `PdfA::A1b` | Pick it only when an archive demands PDF/A-1. It's the oldest part, and it refuses transparency (see below). |
| `PdfA::A3b`, `A3u`, `A3a` | Pick these only when an archive demands part 3. Part 3 differs from part 2 by allowing attached files. The export attaches none, so these are the same as part 2 apart from the label. |

Levels ending in "a" turn tagging on. They follow the rules of a tagged PDF, so the document needs a title and a language, or the export throws `InvalidStructure`. They also identify the file as PDF/UA-1.

You can get PDF/A-2u plus PDF/UA-1 without the "a" level by setting both options: `new PdfOptions(pdfA: PdfA::A2u, tagged: true)`. See [Accessible PDFs](./accessibility.md) for what gets tagged and what no check can judge.

Levels "b" and "u" don't need a language unless `tagged` is on. If the document has none, the export writes an empty language entry and doesn't claim one. Set `->lang()` anyway when you know the language.

## Rules

- **No encryption.** PDF/A forbids it. Combining `pdfA` with `encryption` throws `InvalidArgument` when the options are built. That happens in `new PdfOptions(...)`, `withPdfA()` and `withEncryption()`, before any document is exported.
- **No transparency in PDF/A-1.** With `PdfA::A1b`, the export throws `InvalidStructure` for an element that's partly transparent, and names it where it can. That covers an opacity below 1, a color with an alpha value, an image with an alpha channel, and SVG `opacity`, `fill-opacity` or `stroke-opacity`. Remove the transparency, or use `PdfA::A2b` or later. A PNG saved with an alpha channel counts even when every pixel is opaque, because the channel is kept. Save it again without alpha. Parts 2 and 3 have no such limit.
- **No CMYK JPEGs, at any level.** The output intent is sRGB, and a file can't mix that with a CMYK image. The export throws `InvalidStructure` for a CMYK JPEG, so convert it to RGB first.
- **No 16-bit images in PDF/A-1.** With `PdfA::A1b`, a PNG with 16 bits per channel throws `InvalidStructure`. Save it with 8 bits per channel, or use `PdfA::A2b`. Parts 2 and 3 allow it.
- **Imported PDF pages must comply themselves.** A [page template](./pages.md#filling-in-an-existing-pdf) or `PdfPage` is copied into the file as it is and never inspected. So a template with unembedded fonts, or with transparency in part 1, makes the result fail validation.
- **Signing keeps conformance, with two catches.** php-pdf's signer appends an incremental update to the rendered file, so a PDF/A file is still PDF/A after [signing](./passwords-and-signatures.md#digital-signatures). The first catch is that a visible signature stamp needs an embedded font under PDF/A, and php-pdf throws a `LogicException` unless you set `SignatureAppearance::$font`. The second is that anything that rewrites the file afterwards, such as filling form fields without `incremental: true`, breaks both conformance and the signature.
- **Merging breaks conformance.** Combining PDFs, as in [Merging and stamping](./passwords-and-signatures.md#merging-and-stamping), writes a new file, and the merger decides its metadata and structure. Validate the result. To include another PDF's pages in a PDF/A file, use a [page template](./pages.md#filling-in-an-existing-pdf) or `PdfPage`. Those pages must comply themselves.
- **PDF export only.** Word, PowerPoint, and HTML exports ignore the option.

## Checking your output

[veraPDF](https://verapdf.org/) validates a file against the level you asked for:

```bash
verapdf --flavour 2u contract.pdf
```

The flavour is the level (`1b`, `2b`, `2u`, `2a`, `3b`, `3u` or `3a`). For a file that's also PDF/UA, add `--flavour ua1` in a second run, as in [Accessible PDFs](./accessibility.md#checking-your-output).

The project's own examples are validated this way in CI, as PDF/A-2u and as PDF/A-2a with PDF/UA-1.

A validator checks the file's structure. It can't judge content. It can't tell you whether the fonts are the ones you meant, whether the text is legible, or whether the file is what your archive will accept. Check your archive's requirements for the level and for any extra rules it adds.

## Limits

- ZUGFeRD and Factur-X (invoices with an attached XML file) aren't supported. The export attaches no files, so part 3 gives you nothing beyond the label.
- Pages imported from other PDFs aren't checked, as described above.
- Tagged PDF/A-1 files are written without object streams, which part 1 doesn't allow. That makes them somewhat larger.
