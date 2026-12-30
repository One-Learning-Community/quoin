# Recipes

Worked examples for the things people usually need once the first document is rendering.

## Keep documents on S3 or any disk

`store()` writes to any disk in `config/filesystems.php`. A third argument goes to the disk: `'public'` makes the file publicly visible.

```php
use Illuminate\Support\Facades\Storage;
use Quoin\Laravel\Facades\Quoin;

$path = "invoices/{$invoice->number}.pdf";

Quoin::view('pdf.invoice', ['invoice' => $invoice])->pdf()->store($path, 's3');
```

If the disk reports a failed write, `store()` throws `WriteFailed`.

To hand the file out later without making it public, send a link that expires or stream it from the disk:

```php
$url = Storage::disk('s3')->temporaryUrl($path, now()->addHour());

return Storage::disk('s3')->download($path, "invoice-{$invoice->number}.pdf");
```

Word, PowerPoint, and HTML work the same way: `->docx()->store(...)`, `->pptx()->store(...)`, and `->html()->page()->store(...)`.

## Make documents in a queued job

Render a long report in a job, store it, and tell the user when it's ready:

```php
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Quoin\Laravel\Facades\Quoin;

class GenerateReport implements ShouldQueue
{
    use Queueable;

    public function __construct(public Report $report)
    {
    }

    public function handle(): void
    {
        $path = "reports/{$this->report->id}.pdf";

        Quoin::view('pdf.report', ['report' => $this->report])->pdf()->store($path, 's3');

        $this->report->update(['pdf_path' => $path]);
        $this->report->user->notify(new ReportReady($this->report));
    }
}
```

- Give the job the model or its id, and build the document in `handle()`. A `PendingDocument` or `PendingOutput` holds a closure, so it can't go on the queue.
- Workers on one server share the parsed-font cache (`cache_dir` in the [configuration](./configuration.md)), so each font is parsed once.
- A very long document can outlast the worker's default timeout. Set `public $timeout` on the job if it does.

## Email a document

Attach a `PendingOutput` in a mailable's `attachments()` or a notification's `toMail()`. The document renders when it is attached, so a queued mailable renders it on the worker:

```php
public function attachments(): array
{
    return [Quoin::view('pdf.invoice', ['invoice' => $this->invoice])->pdf()->attachment('invoice.pdf')];
}
```

[Attaching to mail](./going-further.md#attaching-to-mail) covers names, MIME types and notifications.

## Download from Livewire or Filament

In a Livewire action, use `streamDownload()` instead of `download()`. Livewire only sends a file to the browser when the action returns a streamed response or a file response. `download()` returns an ordinary response, and Livewire ignores it without showing an error, so nothing seems to happen.

```php
use Quoin\Laravel\Facades\Quoin;

public function downloadInvoice()
{
    return Quoin::view('pdf.invoice', ['invoice' => $this->invoice])
        ->pdf()
        ->streamDownload("invoice-{$this->invoice->number}.pdf");
}
```

```blade
<button wire:click="downloadInvoice">Download PDF</button>
```

Filament actions run through Livewire, so the same call works there:

```php
Action::make('pdf')
    ->label('Download PDF')
    ->action(fn (Invoice $record) => Quoin::view('pdf.invoice', ['invoice' => $record])
        ->pdf()
        ->streamDownload("invoice-{$record->number}.pdf")),
```

`streamDownload()` names the file the way `download()` does and works from routes and controllers too. The document renders when the response is sent.

## Make a certificate that always fits

A name or a course title can be longer than you planned for. With `fit-content`, a long name gets smaller until it's on one line, and the page's content gets smaller until it's on one page:

```blade
<x-doc::page size="letter" orientation="landscape" margin="1in" fit-content="0.7">
  <x-doc::text size="16pt" align="center">This certifies that</x-doc::text>
  <x-doc::text size="48pt" bold align="center" fit-content="0.5">{{ $name }}</x-doc::text>
  <x-doc::text size="16pt" align="center">has completed {{ $course }}</x-doc::text>
</x-doc::page>
```

The numbers are the smallest scales you allow. If the content is still too long at that size, it goes on over a second page. You can check for that before you send the file:

```php
$pdf = Quoin::view('pdf.certificate', ['name' => $name, 'course' => $course])->pdf();

foreach ($pdf->output()->pages() as $page) {
    if ($page->spilled()) {
        Log::warning("The certificate for {$name} takes {$page->count} pages.");
    }
}

return $pdf->download('certificate.pdf');
```

The document is only rendered once, however many of these calls you make on `$pdf`. [Fitting content on one page](/guide/pages.md#fitting-content-on-one-page) has the rest of the options.

## Slides for the teacher, a handout for the class

One view can give you both. Write the speaker notes in the `notes` slot. Only the PowerPoint file has them, so the PDF is safe to hand out:

```php
$lesson = Quoin::view('slides.lesson', ['title' => $title, 'subtitle' => $subtitle, 'slides' => $slides]);

$lesson->pptx()->store("lessons/{$id}/slides.pptx");   // with speaker notes
$lesson->pdf()->store("lessons/{$id}/handout.pdf");    // without them
```

[PowerPoint export](/guide/powerpoint-export.md#a-small-deck) has a view like this one.

## Draw charts as SVG

JavaScript chart libraries need a browser, so they can't draw into a PDF that's made on the server. Use SVG instead. An SVG is drawn into the PDF as shapes, not as a picture, so the chart stays sharp when it's printed or zoomed. Any PHP library that produces SVG markup will work. Pass its output to `<x-doc::svg :data="$svg" />`.

A Blade component can write a simple chart itself. This one draws a bar chart from an array of labels and values:

```blade
{{-- resources/views/components/bar-chart.blade.php --}}
@props(['data', 'color' => '#4f46e5'])
@php
    $width = 400;
    $height = 150;
    $max = max($data) ?: 1;
    $slot = $width / count($data);
@endphp
<x-doc::svg width="100%">
  <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {{ $width }} {{ $height + 18 }}">
    @foreach ($data as $label => $value)
      @php $bar = $value / $max * $height; @endphp
      <rect x="{{ $loop->index * $slot + 6 }}" y="{{ $height - $bar }}" width="{{ $slot - 12 }}" height="{{ $bar }}" rx="3" fill="{{ $color }}" />
      <text x="{{ ($loop->index + 0.5) * $slot }}" y="{{ $height + 14 }}" font-size="11" text-anchor="middle">{{ $label }}</text>
    @endforeach
  </svg>
</x-doc::svg>
```

```blade
<x-bar-chart :data="['Jan' => 42, 'Feb' => 51, 'Mar' => 38, 'Apr' => 64]" />
```

`{{ }}` escapes the labels, so a label with `&` or `<` in it can't break the markup. Text in the SVG is set in the document's fonts. [SVG](/guide/images-and-links.md#svg) lists what's drawn. Word and PowerPoint exports draw an SVG into a picture, which needs `rsvg-convert` or `ext-imagick`; see [SVG in Word](/guide/word-export.md#svg-in-word).
