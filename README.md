<h1>
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="art/quoin-logo-dark.svg">
    <img alt="Quoin" src="art/quoin-logo.svg" width="236">
  </picture>
</h1>

[![core](https://github.com/One-Learning-Community/quoin/actions/workflows/core.yml/badge.svg)](https://github.com/One-Learning-Community/quoin/actions/workflows/core.yml)
[![laravel](https://github.com/One-Learning-Community/quoin/actions/workflows/laravel.yml/badge.svg)](https://github.com/One-Learning-Community/quoin/actions/workflows/laravel.yml)
[![docx](https://github.com/One-Learning-Community/quoin/actions/workflows/docx.yml/badge.svg)](https://github.com/One-Learning-Community/quoin/actions/workflows/docx.yml)
[![pptx](https://github.com/One-Learning-Community/quoin/actions/workflows/pptx.yml/badge.svg)](https://github.com/One-Learning-Community/quoin/actions/workflows/pptx.yml)

[![quoin/core on Packagist](https://img.shields.io/packagist/v/quoin/core?label=quoin%2Fcore)](https://packagist.org/packages/quoin/core)
[![quoin/laravel on Packagist](https://img.shields.io/packagist/v/quoin/laravel?label=quoin%2Flaravel)](https://packagist.org/packages/quoin/laravel)
[![quoin/docx on Packagist](https://img.shields.io/packagist/v/quoin/docx?label=quoin%2Fdocx)](https://packagist.org/packages/quoin/docx)
[![quoin/pptx on Packagist](https://img.shields.io/packagist/v/quoin/pptx?label=quoin%2Fpptx)](https://packagist.org/packages/quoin/pptx)

**Page-aware PDF, Word, PowerPoint, and HTML for modern PHP.**

*Quoin* (pronounced "coin") is the wedge a printer drove in to lock type into the page.

You write a document as a Blade view, or build it with a fluent PHP API, and get a PDF back. The layout happens page by page, so the things that are usually hard are already taken care of:

- A long table carries on to the next page and repeats its header there.
- A row is never cut in half at a page break.
- A heading stays with the text that follows it.
- `Page {page} of {total}` is one tag.

It's all PHP. The PDFs are written by Denis Skripchenko's [php-pdf](https://github.com/dskripchenko/php-pdf) (see [Built on](#built-on)), so you don't need headless Chrome, wkhtmltopdf or Node on your server. The same template also exports to HTML, Word, and PowerPoint.

You write templates with a small set of `<x-doc::*>` tags instead of HTML and CSS. That's what keeps the page breaks predictable. It also means mistakes are easy to find: if you mistype an attribute, you get an error that names the tag, not a page that's quietly wrong. If you already have HTML, such as rich text from an editor, you can bring it in with `<x-doc::markup>`.

**[Documentation](https://one-learning-community.github.io/quoin/)** · [Guide](https://one-learning-community.github.io/quoin/guide/) · [Laravel](https://one-learning-community.github.io/quoin/laravel/) · [Recipes](https://one-learning-community.github.io/quoin/laravel/recipes.html) · [Reference](https://one-learning-community.github.io/quoin/reference/blade-tags.html) · [Examples](https://one-learning-community.github.io/quoin/examples.html)

> **Status: 1.2.** The public API won't break before 2.0. Minor versions add features and patch versions fix bugs. See [Status](#status) below.

## Install

In a Laravel app:

```
composer require quoin/laravel
```

Without Laravel, install `quoin/core` instead. See [Not using Laravel?](#not-using-laravel)

| Package on Packagist | What it's for |
|---|---|
| [`quoin/laravel`](https://packagist.org/packages/quoin/laravel) | Blade tags and Laravel responses. It installs `quoin/core` for you. |
| [`quoin/core`](https://packagist.org/packages/quoin/core) | The layout engine and the PHP API, with PDF, HTML and SVG output. |
| [`quoin/docx`](https://packagist.org/packages/quoin/docx) | Adds Word export. |
| [`quoin/pptx`](https://packagist.org/packages/quoin/pptx) | Adds PowerPoint export. |

## A Blade document

A document is an ordinary Blade view. This one is a transcript with a table of courses and a page number in the footer:

```blade
<x-doc::document title="Transcript">
  <x-doc::page size="a4" margin="20mm">
    <x-doc::column gap="8pt">
      <x-doc::h1>{{ $student }}</x-doc::h1>

      <x-doc::table columns="3fr 25mm 20mm">
        <x-doc::thead>
          <x-doc::th>Course</x-doc::th>
          <x-doc::th>Credits</x-doc::th>
          <x-doc::th>Grade</x-doc::th>
        </x-doc::thead>
        @foreach ($courses as $c)
          <x-doc::tr>
            <x-doc::td>{{ $c->title }}</x-doc::td>
            <x-doc::td>{{ $c->credits }}</x-doc::td>
            <x-doc::td align="right">{{ $c->grade }}</x-doc::td>
          </x-doc::tr>
        @endforeach
      </x-doc::table>
    </x-doc::column>

    <x-slot:footer>
      <x-doc::page-number format="Page {page} of {total}" align="center" />
    </x-slot:footer>
  </x-doc::page>
</x-doc::document>
```

A route returns it as a PDF:

```php
return Quoin::view('pdf.transcript', compact('student', 'courses'))
    ->pdf()
    ->download('transcript.pdf');
```

## One template, four formats

The same view gives you a PDF, an HTML page, a Word file, or PowerPoint slides. You pick the format when you return it:

```php
$invoice = Quoin::view('pdf.invoice', compact('invoice'));

return $invoice->pdf()->download('invoice.pdf');   // PDF
return $invoice->html();                           // full HTML page
// {!! $invoice->html() !!}                        // fragment inside another Blade view
return $invoice->docx()->download('invoice.docx'); // Word, with quoin/docx installed
return $invoice->pptx()->download('invoice.pptx'); // PowerPoint, with quoin/pptx installed
```

## In a Laravel app

A document doesn't have to go straight to the browser. You can attach it to mail, store it on a disk, or return it from a Livewire or Filament action:

```php
// Attach to a mailable or notification. It renders when it's attached.
public function attachments(): array
{
    return [
        Quoin::view('pdf.invoice', ['invoice' => $this->invoice])
            ->pdf()
            ->attachment('invoice.pdf'),
    ];
}

// Store on any disk, for example from a queued job.
Quoin::view('pdf.report', ['report' => $report])
    ->pdf()
    ->store("reports/{$report->id}.pdf", 's3');

// Download from a Livewire or Filament action.
return Quoin::view('pdf.invoice', ['invoice' => $invoice])
    ->pdf()
    ->streamDownload('invoice.pdf');
```

While you're writing a document, preview routes show it with sample data at a fixed URL, so you can refresh the browser to see each change. The [recipes](https://one-learning-community.github.io/quoin/laravel/recipes.html) cover queues, S3, mail, Livewire, Filament and SVG charts.

## Features

**Layout**

- Flexbox-style layout with rows, columns, `gap`, `grow`, `justify`, `align` and spacers.
- Tables that know about pages. They split between rows, and only split inside a row when the row is taller than a page. The header repeats on every page the table crosses. Cells can span rows and columns.
- Text in columns, like Word's. Content fills each column and then the next page, and the last page ends level. Word export keeps them as real, editable section columns.
- Keep-together and keep-with-next, so a heading isn't left alone at the bottom of a page.
- Content that fits. `fitContent()` makes a page, a box or a line of text smaller until it fits, down to a limit you set. That suits slides, certificates and one-page handouts.
- Page numbers with a page count (`Page {page} of {total}`), bookmarks built from your headings, and a table of contents with page numbers, dot leaders and links.

**Content**

- Real fonts. Every document embeds its fonts, with subsetting and fallback families. Inter is bundled, you can register your own families, and in Laravel one command installs a Google Fonts family. The 14 standard PDF fonts aren't used.
- Lists, links and images (PNG and JPEG, plus WebP, GIF, BMP and AVIF with `ext-gd`).
- SVG drawn as vectors, and QR codes, plain or styled.
- Equations, in a block or inside a line of text. They work in the PDF, in HTML (as MathML), and in Word and PowerPoint (as live equations). They're built with [Phactorial](https://one-learning-community.github.io/phactorial/).
- Code blocks, with syntax highlighting if you install the optional `phiki/phiki` package.
- Rich text from your data. `<x-doc::markup>` turns an HTML fragment or plain text, say from a rich text editor, into document content, and tells you about anything it couldn't convert.
- Ready-made components: card, callout, blockquote, section, field, choice list, key-value list, badge (also inside a line of text), stat, totals and signature. They take their look from the theme, so `<x-doc::callout tone="warning">` matches the rest of your document.
- Your own Blade components can contain `<x-doc::*>` tags. See `examples/laravel/views/components`.

**Output**

- PDF templates. You can draw a page of an existing PDF behind yours and place text at exact points on it, which is how certificates and letterheads work.
- Accessible PDFs: a tagged structure tree identified as PDF/UA-1, with alt text for images, drawings, QR codes and equations.
- Archival PDFs: PDF/A-1b through 3a. CI validates the examples with veraPDF.
- AES-256 encryption with permissions.
- HTML export from the same template.
- Word export with `quoin/docx`. It writes real Word headings, lists and tables, and a table of contents field.
- SVG previews. `toSvg()` gives you one image per page that looks like the PDF, to show in a browser.
- PowerPoint export with `quoin/pptx`. Each page becomes a slide with text, lists, tables and equations people can edit. Pages can have speaker notes, and the slides can take their look from your own PowerPoint template.

**Errors**

- Unknown attributes, bad values and invalid structure all stop the render with an error you can read.

## How it works

1. Each `<x-doc::*>` component builds a node of the core engine (`Quoin\Row`, `Quoin\Table` and so on). It doesn't output HTML. It outputs a short placeholder string, and the package remembers which node that placeholder stands for.
2. Blade puts the placeholders together into the view's output as it would any other string. That's why loops, conditionals and your own components work unchanged. The package then swaps the placeholders back for their nodes and ends up with one tree.
3. The core engine measures that tree and places it page by page. This is where rows and columns get their sizes, and where tables and text are split across pages. The result is a list of drawing instructions that doesn't depend on any PDF library.
4. A thin adapter turns those instructions into a PDF with [`dskripchenko/php-pdf`](https://github.com/dskripchenko/php-pdf).

HTML and Word exports work from the same tree, not from the page layout. That lets them keep the document's structure (headings, lists, tables) and leave the flow to the browser or to Word. PowerPoint export uses both: the layout says where things go on the slide, and the tree says what they are.

## Built on

This project stands on two libraries by [Denis Skripchenko](https://github.com/dskripchenko), and wouldn't exist without them.

- **[`dskripchenko/php-pdf`](https://github.com/dskripchenko/php-pdf)** writes every PDF. The layout engine decides where things go on the page, and php-pdf turns that into a file. It parses, subsets and embeds the fonts and applies their kerning. It embeds the images, draws SVG, encodes QR codes, encrypts, and reads existing PDFs for page templates. It can also sign and merge the result. When more was needed, such as even-odd fills in SVG and faster font loading, the maintainer added it upstream.
- **[`dskripchenko/php-docx`](https://github.com/dskripchenko/php-docx)** writes the Word files.

Both are pure PHP and MIT licensed. If this is useful to you, they deserve a star too.

## Not using Laravel?

`quoin/core` doesn't depend on any framework. You build the same documents with a fluent, immutable PHP API. See [`packages/core`](packages/core/README.md) and the runnable scripts in [`examples/core`](examples/core).

## Examples

Each example exists as a Blade view and as plain PHP.

| | Blade | Plain PHP |
|---|---|---|
| Invoice | [`examples/laravel/views/invoice.blade.php`](examples/laravel/views/invoice.blade.php) | [`examples/core/invoice.php`](examples/core/invoice.php) |
| Transcript | [`examples/laravel/views/transcript.blade.php`](examples/laravel/views/transcript.blade.php) | [`examples/core/transcript.php`](examples/core/transcript.php) |
| Report | [`examples/laravel/views/report.blade.php`](examples/laravel/views/report.blade.php) | [`examples/core/report.php`](examples/core/report.php) |
| Integration guide (mixed orientation, code blocks) | [`examples/laravel/views/guide.blade.php`](examples/laravel/views/guide.blade.php) | [`examples/core/documents/guide.php`](examples/core/documents/guide.php) |
| Certificate (fills in a PDF template; PDF only) | [`examples/laravel/views/certificate.blade.php`](examples/laravel/views/certificate.blade.php) | [`examples/core/documents/certificate.php`](examples/core/documents/certificate.php) |
| Knowledge base article (HTML from a rich text editor) | [`examples/laravel/views/article.blade.php`](examples/laravel/views/article.blade.php) | [`examples/core/documents/article.php`](examples/core/documents/article.php) |
| Academic paper (two-column body, full-width title and abstract) | [`examples/laravel/views/paper.blade.php`](examples/laravel/views/paper.blade.php) | [`examples/core/documents/paper.php`](examples/core/documents/paper.php) |
| Form responses (ready-made components) | [`examples/laravel/views/responses.blade.php`](examples/laravel/views/responses.blade.php) | [`examples/core/documents/responses.php`](examples/core/documents/responses.php) |

To render the Blade examples, run `cd packages/laravel && composer install` once, then `php examples/laravel/render.php`.

## Documentation

The docs are at [one-learning-community.github.io/quoin](https://one-learning-community.github.io/quoin/), and their source is in [`site/`](site). Each package also has a README: [`packages/core`](packages/core/README.md), [`packages/laravel`](packages/laravel/README.md), [`packages/docx`](packages/docx/README.md) and [`packages/pptx`](packages/pptx/README.md).

## Status

This is 1.2. The public API won't break before 2.0. Minor versions add features and patch versions fix bugs.

- **What the promise covers.** [Versions and compatibility](https://one-learning-community.github.io/quoin/guide/compatibility.html) spells it out.
- **Requirements.** PHP 8.4 or newer. `quoin/laravel` needs Laravel 12 or 13, and CI tests against both.
- **Security.** [Untrusted input](https://one-learning-community.github.io/quoin/guide/untrusted-input.html) says which inputs are safe to fill from user content. Please report vulnerabilities privately, as [SECURITY.md](SECURITY.md) describes.
- **Word files.** Word, LibreOffice and Google Docs lay out a Word file themselves, so its page breaks can differ from the PDF's.
- **Benchmarks.** None have been published, for speed or for compatibility. Don't assume any.

Not supported yet:

- HarfBuzz shaping. The backend has no API for drawing individual glyphs. Its built-in shaping covers kerning and ligatures within a run of text.
- Right-to-left and bidirectional paragraphs.
- Hyphenation and Knuth-Plass line breaking.
- Fillable form fields (AcroForms). Filling in an existing PDF does work, through page templates.
- Signing and merging aren't built in, but php-pdf can do both to a PDF you've generated. See [Passwords, signatures and merging](https://one-learning-community.github.io/quoin/guide/passwords-and-signatures.html).

## Licenses

- Quoin: MIT (`LICENSE`). Third-party notices: [`NOTICE.md`](NOTICE.md).
- Bundled Inter font: SIL Open Font License 1.1 (`packages/core/resources/fonts/Inter/LICENSE.txt`).
- Bundled Cousine font: SIL Open Font License 1.1 (`packages/core/resources/fonts/Cousine/OFL.txt`).
- Color palette derived from Tailwind CSS: MIT.
- PDF backend [`dskripchenko/php-pdf`](https://github.com/dskripchenko/php-pdf): MIT.
- Word backend [`dskripchenko/php-docx`](https://github.com/dskripchenko/php-docx): MIT.
