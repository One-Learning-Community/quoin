# Laravel

With `quoin/laravel` you write a document as a Blade view and return it from a route as a PDF. The layout is done in PHP, so you don't need Chrome, Node or any other binary on the server. The same view can also be exported as a Word file, as PowerPoint slides, or as HTML.

## Install

```bash
composer require quoin/laravel
```

You need PHP 8.4 or newer and Laravel 12 or 13. There's nothing to register or configure: Laravel finds the service provider and the `Quoin` facade on its own, and the package comes with its own fonts. See [Installation](/guide/installation.md) for the optional extras, such as syntax highlighting and QR codes.

## A view

A document is an ordinary Blade view. You build it from `<x-doc::*>` tags instead of HTML, and you can use loops, conditionals, slots and your own components just as you would in any other view. Here's a small invoice:

```blade
{{-- resources/views/pdf/invoice.blade.php --}}
<x-doc::document title="Invoice {{ $invoice->number }}">
  <x-doc::page size="letter" margin="0.75in">
    <x-doc::column gap="14pt">
      <x-doc::h1>Invoice {{ $invoice->number }}</x-doc::h1>
      <x-doc::text color="slate-500">Due {{ $invoice->due }}</x-doc::text>

      <x-doc::table columns="1fr 0.8in 1in">
        <x-doc::thead>
          <x-doc::tr background="slate-100">
            <x-doc::th>Item</x-doc::th>
            <x-doc::th align="right">Qty</x-doc::th>
            <x-doc::th align="right">Amount</x-doc::th>
          </x-doc::tr>
        </x-doc::thead>
        @foreach ($invoice->lines as $line)
          <x-doc::tr border-width="0 0 0.5pt 0" border-color="slate-200">
            <x-doc::td>{{ $line->description }}</x-doc::td>
            <x-doc::td align="right">{{ $line->quantity }}</x-doc::td>
            <x-doc::td align="right">{{ $line->amount }}</x-doc::td>
          </x-doc::tr>
        @endforeach
      </x-doc::table>

      <x-doc::totals width="2.5in">
        <x-doc::kv label="Total" total>{{ $invoice->total }}</x-doc::kv>
      </x-doc::totals>
    </x-doc::column>

    <x-slot:footer>
      <x-doc::page-number format="Page {page} of {total}"
                          size="8pt" align="right" />
    </x-slot:footer>
  </x-doc::page>
</x-doc::document>
```

<figure class="quickstart-result">
  <a :href="$withBase('/examples/quick-start-invoice.pdf')"><img :src="$withBase('/examples/quick-start-invoice.png')" alt="The invoice PDF this view makes: a heading, a due date, a four-row table, a total and a page number"></a>
  <figcaption>The <a :href="$withBase('/examples/quick-start-invoice.pdf')">PDF</a> that view produces</figcaption>
</figure>

This invoice has four lines. If it had four hundred, you wouldn't change the view. The table would carry on to the next page and repeat its header row there, no row would be cut in half at a page break, and the footer would show the right page numbers.

## A route

```php
use Quoin\Laravel\Facades\Quoin;

Route::get('/invoices/{invoice}/pdf', function (Invoice $invoice) {
    return Quoin::view('pdf.invoice', ['invoice' => $invoice])
        ->pdf()
        ->download("invoice-{$invoice->number}.pdf");
});
```

`Quoin::view()` takes a view name and its data, like `view()` does. `pdf()` then gives you the PDF, and the last call says what to do with it. `download()` is one option. These are the others:

| Call | What it does |
|---|---|
| `->download($name)` | Returns a response that downloads the file. |
| `->inline($name)` | Returns a response that opens the PDF in the browser tab. |
| `->streamDownload($name)` | Returns a streamed download. Use this one from [Livewire and Filament](./recipes.md#download-from-livewire-or-filament). |
| `->save($path)` | Writes the file to a path on the server. |
| `->store($path, 's3')` | Writes the file to one of your [filesystem disks](./recipes.md#keep-documents-on-s3-or-any-disk). |
| `->toString()` | Returns the PDF as a string. |

## Word, PowerPoint, and HTML

If people need to edit the document, you can give them a Word file made from the same view. Install the Word package:

```bash
composer require quoin/docx
```

Then call `docx()` where you called `pdf()`:

```php
return Quoin::view('pdf.invoice', ['invoice' => $invoice])
    ->docx()
    ->download('invoice.docx');
```

The headings, lists, tables and page numbers in the Word file are real Word features, so it behaves like a document someone typed. Word lays out the pages itself, so a page break can land a line or two away from where it is in the PDF. [Word export](/guide/word-export.md) has the details.

For PowerPoint, install `quoin/pptx` and call `pptx()`. Each page becomes a slide. See [PowerPoint export](/guide/powerpoint-export.md).

There's also `html()`, which gives you the document as a full web page or as a fragment to put inside one of your own pages. See [HTML export](/guide/html-export.md). To show the pages in a browser exactly as the PDF has them, use `svg()`. See [SVG previews](/guide/svg-previews.md).

## Mail

You can attach a document to a mailable or a notification without saving it to disk first. Return it from the mailable's `attachments()` method:

```php
public function attachments(): array
{
    return [
        Quoin::view('pdf.invoice', ['invoice' => $this->invoice])
            ->pdf()
            ->attachment('invoice.pdf'),
    ];
}
```

The PDF is generated once, when Laravel builds the mail. [Attaching to mail](./going-further.md#attaching-to-mail) shows the same thing for notifications and explains what to watch for with queued mailables.

## Preview while you write

While you're working on a view, it helps to see the PDF in the browser and refresh it after each change. Preview routes do that. Register the view with some sample data in a service provider:

```php
Quoin::preview('pdf.invoice', fn () => [
    'invoice' => Invoice::factory()->make(),
]);
```

Then set `QUOIN_PREVIEW=true` in your `.env` file and open `/_quoin` in the browser. The routes only work in the `local` environment. See [Preview routes](./preview.md).

## Where to go next

To learn the tags:

- [Layout](/guide/layout.md), [Tables](/guide/tables.md) and [Pages](/guide/pages.md) explain rows and columns, long tables, and headers and footers. Every example in the guide is shown in both Blade and PHP.
- [Blade tags](/reference/blade-tags.md) is the full list of tags and their attributes.
- [Examples](/examples.md) has complete documents with their source, including a report, a transcript and a certificate.
- [From Tailwind](/tools/tailwind.md) turns HTML styled with Tailwind classes into a first draft of a document view.

To fit it into your app:

- [Configuration](./configuration.md) sets the paper size, fonts and theme for every document.
- [Recipes](./recipes.md) shows how to store documents on S3, generate them in a queued job, download them from Livewire or Filament, and draw charts.
- [Going further](./going-further.md) covers your own components, changing the theme for one document, macros, and the errors you might see.
