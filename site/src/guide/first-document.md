# Your first document

Every document has the same shape. There's a document, it has one or more pages, and each page has content. Here's one PDF built both ways, as a Blade view and in plain PHP:

::: code-tabs#style
@tab Blade
```blade
{{-- resources/views/pdf/hello.blade.php --}}
<x-doc::document title="Hello">
  <x-doc::page size="letter" margin="0.75in">
    <x-doc::column gap="8pt">
      <x-doc::h1>Hello, {{ $name }}</x-doc::h1>
      <x-doc::p>A column of text. Inter is bundled, so this embeds a real font.</x-doc::p>
    </x-doc::column>
  </x-doc::page>
</x-doc::document>
```

```php
use Quoin\Laravel\Facades\Quoin;

Route::get('/hello', fn () => Quoin::view('pdf.hello', ['name' => 'Ada'])->pdf()->download('hello.pdf'));
```
@tab PHP
```php
use Quoin\{Column, Document, Page, Text};
use function Quoin\{in, pt};

$document = Document::make(
    Page::letter()->margin(in(0.75))->body(
        Column::make(
            Text::h1('Hello, Ada'),
            Text::p('A column of text. Inter is bundled, so this embeds a real font.'),
        )->gap(pt(8)),
    ),
)->title('Hello');

$document->toPdf()->save('hello.pdf');
```
:::

A Blade view needs exactly one `<x-doc::document>` at the root. If you put content directly inside the document, without a `<x-doc::page>`, it's wrapped in a page for you. That page uses the paper size and margin from your config.

## Getting the PDF out

In plain PHP, `toPdf()` returns an `Output`. These are its methods:

| Method | What it does |
|---|---|
| `save($path)` | Writes the PDF to a file. |
| `bytes()` | Returns the PDF as a string. |
| `stream()` | Writes the PDF to the output buffer and returns the number of bytes. |
| `mime()` | Returns the MIME type, such as `application/pdf`. |
| `extension()` | Returns the file extension, such as `pdf`. |
| `pages()` | Says how many pages each `Page` became, and [how much it was scaled](./pages.md#fitting-content-on-one-page). For PDF and PowerPoint. It's empty for Word and HTML. |

You can write the same document as Word, PowerPoint, or HTML. `export(new DocxExporter())`, `export(new PptxExporter())`, and `toHtml()` return the same kind of `Output`. See [Word export](./word-export.md), [PowerPoint export](./powerpoint-export.md), and [HTML export](./html-export.md).

In Laravel, `Quoin::view($view, $data)` returns a pending document, and `->pdf()` on it returns a `PendingOutput`. `->docx()` gives you one for a [Word](./word-export.md) file, `->pptx()` gives you one for a [PowerPoint](./powerpoint-export.md) file, and `->html()->page()` or `->html()->fragment()` gives you one for [HTML](./html-export.md). These are the methods on a `PendingOutput`:

| Method | What it does |
|---|---|
| `download($filename)` | Returns a response that downloads the file. |
| `streamDownload($filename)` | Returns the same download as a streamed response, which renders the document as it's sent. Use it in Livewire and Filament actions, because they ignore ordinary responses. |
| `inline($filename)` | Returns a response that opens the PDF in the browser. |
| `save($path)` | Writes the PDF to a local file. |
| `store($path, $disk)` | Writes the PDF to a [storage disk](https://laravel.com/docs/filesystem). Leave out `$disk` to use the default one. |
| `toString()` | Returns the PDF as a string. |
| `output()` | Returns the core `Output`, for example to call `pages()` on it. |

The filename defaults to `document.pdf`, or to `document.docx`, `document.pptx`, and `document.html` for those formats. If you return a `PendingOutput` straight from a route, the PDF opens inline.

You can mix the two styles. To send a document you built in PHP as a Laravel response, wrap it with `Quoin::make($document)->pdf()`. It works the other way too: `Quoin::view(...)->document()` returns the core `Document` that a Blade view built.

### Password protection

To make the PDF open only with a password, call `encrypt()` before `pdf()`: `Quoin::view(...)->encrypt('open-sesame')->pdf()`. [Passwords, signatures and merging](./passwords-and-signatures.md) covers permissions.

### Saving to storage

`store()` writes to any disk in `config/filesystems.php`. That's handy in a queued job that generates a document and sends a link to it later:

```php
use Illuminate\Support\Facades\Storage;
use Quoin\Laravel\Facades\Quoin;

Quoin::view('pdf.invoice', ['invoice' => $invoice])
    ->pdf()
    ->store("invoices/{$invoice->number}.pdf", 's3');

$url = Storage::disk('s3')->temporaryUrl("invoices/{$invoice->number}.pdf", now()->addDay());
```

If you give a third argument, it's passed on to the disk. So `store($path, 's3', 'public')` makes the file publicly visible. If the disk reports that the write failed, `store()` throws `WriteFailed`.

## Components are immutable

Every method returns a new copy and leaves the original untouched:

```php
$label = Text::make('Total')->bold();
$big   = $label->size(pt(14));   // $label is still the default size
```

So you can build a piece once and reuse it anywhere. One use never affects another.

## Next

[Layout](./layout.md) covers rows, columns and units.
