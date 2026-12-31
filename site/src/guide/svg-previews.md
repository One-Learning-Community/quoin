# SVG previews

You can export a document as SVG images, one for each page. They look like the PDF: same line breaks, same page breaks, same positions. That's useful for showing people a document in the browser before they download it, or for thumbnails.

[HTML export](./html-export.md) can't do this, because the browser lays the text out again.

::: code-tabs#style
@tab Laravel
```php
Route::get('/invoices/{invoice}/preview/{page}', function (Invoice $invoice, int $page) {
    return Quoin::view('pdf.invoice', compact('invoice'))->svg()->page($page);
});
```

```blade
{{-- every page, inside another view --}}
@foreach ($document->svg() as $page)
    <div class="sheet">{!! $page->toString() !!}</div>
@endforeach
```
@tab PHP
```php
use Quoin\{Document, Page, Text};

$document = Document::make(Page::a4()->body(Text::make('Hello')));

$pages = $document->toSvg();

count($pages);                          // how many pages there are
$pages->page(1)->save('page-1.svg');    // pages count from 1
foreach ($pages as $svg) {
    echo $svg->bytes();
}
```
:::

In Laravel, `->svg()->page(1)` returns a `PendingOutput`, with the same `toString()`, `save()`, `store()`, `download()` and `inline()` methods as a PDF. The document is rendered once, however many pages you use from the same `svg()` call. A route like the one above renders the whole document on each request, so cache the result if people page through long documents.

Asking for a page the document doesn't have throws `InvalidArgument`.

## Showing the pages

Put the SVG straight into your page, or point an `<img>` at a route or a saved file. Both look the same. Web and email links can only be clicked when the SVG is in the page itself.

If you show the same page twice, say once for phones and once for desktops, use `<img>`. Inline copies share their definitions, so hiding one with `display: none` can leave parts out of the other.

Each file has everything it needs, including pictures. There are no fonts to load. An SVG has the size of its page, so to fit it to a column, set its size in CSS:

```css
.sheet svg { width: 100%; height: auto; }
```

## What's different from the PDF

- Text is drawn as shapes. It can't be selected, searched or read by a screen reader, so offer the PDF as well. Each SVG is labeled with the document's title and the page number.
- [PDF page templates](./pages.md) and embedded PDF pages are left out, with a warning. [Strict mode](./rich-text.md#strict-mode) fails the export on them.
- Links to another place in the document are left out, because the target may be in another file.

The previews show what the PDF looks like. Word and PowerPoint lay out text themselves, so a [Word file](./word-export.md) or [slides](./powerpoint-export.md) can break lines and pages in other places.

## Fonts

Your fonts need to be TrueType files (`.ttf`). An `.otf` font with PostScript outlines works in a PDF, but the SVG export throws `InvalidArgument` and names the file. OpenType math fonts work in either form.

## If you need PNG

Make the PNG from the PDF, with a tool such as `pdftoppm`:

```sh
pdftoppm -png -r 150 invoice.pdf invoice
```

That also includes any PDF template pages.
