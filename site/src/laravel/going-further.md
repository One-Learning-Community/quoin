# Going further

The [quick start](./README.md) covers a view, a route and the ways to send a document. This page covers what comes after that: sharing pieces between documents, changing the look of one document, and the errors you're likely to run into.

## Your own components

You can use `<x-doc::*>` tags inside your own Blade components. That's the place for anything several documents share, like a branded header or a stat card. Here's a stat card component:

```blade
{{-- resources/views/components/stat-card.blade.php --}}
@props(['label', 'value', 'color' => 'slate-900'])
<x-doc::column gap="3pt" padding="14pt" background="slate-50" radius="8pt" grow="1">
  <x-doc::text size="8pt" bold color="slate-500">{{ $label }}</x-doc::text>
  <x-doc::text size="22pt" bold :color="$color">{{ $value }}</x-doc::text>
</x-doc::column>
```

And here it is in a document:

```blade
<x-doc::row gap="8pt">
  <x-stat-card label="SECTIONS" value="4" color="indigo-600" />
  <x-stat-card label="TABLE ROWS" :value="count($rows)" color="emerald-600" />
</x-doc::row>
```

Before you build a component from scratch, check the [decorators](/guide/decorators.md). They're ready-made pieces such as cards, callouts, sections and form fields, and they take their look from the theme. If you build a `question` component out of `section`, `field` and `choices`, it will match the rest of your documents without any styling of its own.

## Passing values

Attributes work the way they do on any Blade component. You can pass a plain string (`gap="8pt"`) or a PHP value with a colon (`:gap="$gap"`). For a yes-or-no attribute, write just its name (`bold`), or bind it to a value (`:bold="$isTotal"`).

## Nodes built in PHP

Some things are easier to build in PHP than in Blade, such as a table put together in a service class. You can build that part with the core PHP classes and drop it into a view with the `node` tag:

```blade
<x-doc::node :node="$table" />
```

You can also put a `Text` node inside a text tag, and it becomes part of the line. A `View` inside a text tag is flattened into the line instead. Its block content is approximated, its images and other nodes are dropped, and each of those is reported as a warning. One more thing to know: an inline tag like `<b>` can't wrap an embedded node. Close the tag before the node and open it again after:

```blade
<x-doc::text><b>x </b><x-doc::node :node="$t" /><b> y</b></x-doc::text>
```

If the whole document is built in PHP, pass it to `Quoin::make($document)`. You get the same `pdf()`, `docx()`, `pptx()`, and `html()` calls you'd get from a view.

## Every call

A call chain has three parts. You start with `Quoin::view()` or `Quoin::make()`, which gives you a `PendingDocument`. You can then set options on it. Last, you pick an output format, and what you get back has the methods that send or save the file.

Starting a document:

| Call | What it does |
|---|---|
| `Quoin::view($view, $data)` | Starts from a Blade view. |
| `Quoin::make($document)` | Starts from a document built in PHP. |

Options. Each one returns a copy, so you can chain them:

| Call | What it does |
|---|---|
| `->theme($values)` | Changes the theme for this document. See [Theme per document or page](#theme-per-document-or-page). |
| `->tagged()` | Makes the PDF [accessible](/guide/accessibility.md) (tagged, PDF/UA-1). This overrides the `tagged` setting. |
| `->pdfA($level)` | Makes the PDF an [archival PDF/A](/guide/pdfa.md) file at that level. Pass `null` for a regular PDF. This overrides the `pdfa` setting. |
| `->encrypt($password)` | Makes the PDF ask for a [password](/guide/passwords-and-signatures.md). |

Output formats:

| Call | What it does |
|---|---|
| `->pdf()` | Gives you the PDF. |
| `->docx()` | Gives you a Word file. You need `quoin/docx` installed, or it throws `MissingExporter`. See [Word export](/guide/word-export.md). |
| `->pptx(template: $path)` | Gives you a PowerPoint file, in the look of a template if you pass one. You need `quoin/pptx` installed, or it throws `MissingExporter`. See [PowerPoint export](/guide/powerpoint-export.md). |
| `->html()` | Gives you the HTML. See [HTML export](/guide/html-export.md). |
| `->svg()` | Gives you one SVG image per page, for previews: `->svg()->page(1)`. See [SVG previews](/guide/svg-previews.md). |
| `->document()` | Gives you the core `Document` object the view built, if you want to work with it in PHP. |

On a PDF, Word, or PowerPoint file you can then call `download()`, `streamDownload()`, `inline()`, `save()`, `store()`, `toString()` or `attachment()`. The [quick start](./README.md#a-route) says what each one does. There's also `output()`, which gives you the core `Output` object if you need it in PHP. Its `pages()` method says [how many pages each page became](/guide/pages.md#fitting-content-on-one-page).

If you don't pass a filename, you get `document.pdf`, `document.docx`, `document.pptx`, or `document.html`, depending on the format.

## Attaching to mail

You can attach a document to a mailable or a notification without saving it first. In a mailable, return it from `attachments()`:

```php
public function attachments(): array
{
    return [Quoin::view('pdf.invoice', ['invoice' => $this->invoice])->pdf()];
}
```

In a notification, attach it in `toMail()`:

```php
return (new MailMessage)
    ->subject('Your invoice')
    ->attach(Quoin::view('pdf.invoice', ['invoice' => $invoice])->pdf());
```

The document is generated once, when Laravel builds the mail. The attachment is called `document.pdf`, `document.docx`, `document.pptx`, or `document.html` unless you name it, and it gets the right MIME type.

To name the file, call `attachment()`. It returns a regular `Illuminate\Mail\Attachment`, so you can keep chaining Laravel's own methods on it:

```php
return [Quoin::view('pdf.invoice', ['invoice' => $this->invoice])->pdf()->attachment('invoice-142.pdf')];
```

If you attach `->html()`, the attachment is the full web page.

**Queued mailables.** Build the document inside `attachments()` or `toMail()`, as the examples above do. Don't build it earlier and store it in a property of the mailable. Laravel has to serialize a queued mailable, and a document that hasn't been generated yet holds a closure, which can't be serialized. Store the model on the mailable and build the document from it.

## Theme per document or page

The theme is the set of defaults every document starts from: the font, the text size, the text color and so on. You set it for the whole app in the [configuration](./configuration.md#theme). You can also change it in three narrower places.

In the view, for one document or for one page:

```blade
<x-doc::document :theme="['font_size' => 11]">
    <x-doc::page :theme="['font_family' => 'Merriweather']">…</x-doc::page>
</x-doc::document>
```

Or from the controller, which is handy when the value comes from your data:

```php
Quoin::view('pdf.invoice', $data)->theme(['color' => $customer->brand_color])->pdf();
```

The keys are the same ones the configuration uses: `font_family`, `mono_family`, `font_size`, `color`, `line_height`, `code_theme` and `styles`. A font has to be one of the bundled fonts or one you've registered under `fonts`. `Merriweather` in the example stands for a font you've added yourself.

When the same key is set in more than one place, the most specific one wins. The order, from weakest to strongest, is:

1. the config file
2. `:theme` on the document tag
3. `->theme()` in the controller
4. `:theme` on a page tag

There's one catch with named styles. `->theme()` can change a style that already exists, but it can't introduce a new one. That's because Blade checks style names while it renders the view, and the controller's `->theme()` is applied after that. If your view uses a new style name, define it in the `styles` setting or in a `:theme` in the view. [Changing the theme for one document or page](/guide/styles.md#changing-the-theme-for-one-document-or-page) goes into more detail.

## Macros

If you find yourself repeating the same calls, you can add a method of your own with a macro. `QuoinManager`, `PendingDocument`, `PendingOutput` and `PendingHtml` all support Laravel's macros. This one adds a `toArchive()` method that stores the file on an `archive` disk:

```php
use Quoin\Laravel\PendingOutput;

PendingOutput::macro('toArchive', fn (string $path) => $this->store($path, 'archive'));

Quoin::view('pdf.invoice', $data)->pdf()->toArchive('invoices/142.pdf');
```

## The tag prefix

The tags start with `x-doc::` by default. If your app already uses `doc` for something else, change the `prefix` setting in the [configuration](./configuration.md).

## Translations

Almost all the text in a document is yours, so there's very little to translate. The exception is checkbox and radio lists in an [accessible PDF](/guide/accessibility.md). A screen reader announces each option as "selected" or "not selected", and those words come from the package.

They're regular Laravel translations, `quoin::choices.selected` and `quoin::choices.unselected`, and they follow your app's locale. English is included. For another language, add a `lang/vendor/quoin/{locale}/choices.php` file, or publish the English files and edit them:

```bash
php artisan vendor:publish --tag=quoin-lang
```

To change the words for a single list, set `selected-text` or `unselected-text` on its `<x-doc::choices>` tag.

## Cache data, not rendered tags

It's tempting to render part of a document once and cache the result, the way you might cache a slow partial on a web page. That doesn't work with `<x-doc::*>` tags. What a tag renders isn't finished output. It's a placeholder that only makes sense while that same document is being built, so you can't save it and reuse it in another one. This applies to Laravel's cache, to static properties and to `once()`.

Cache the data instead, and let the tags render every time.

If you do reuse a rendered piece, you'll usually get an `InvalidStructure` error saying it found a node marker from another render. If the piece was cached by a different worker, or a long time ago, you might see placeholder text like `[[pc:…]]` in the document, or a "can only contain" error that mentions the marker.

## When something goes wrong

Mistakes in a view are reported as errors, so a typo doesn't quietly produce a document that looks slightly wrong.

If you give a tag an attribute it doesn't know, you get an `UnknownAttribute` error that names the tag and suggests what you probably meant:

```
Unknown attribute "colour" on <x-doc::text>. Did you mean "color"?
```

If a tag is in the wrong place, you get an `InvalidStructure` error. A table row outside a table is one example. A view that doesn't start with `<x-doc::document>` is another, and so is a slot name that `<x-doc::page>` doesn't have.

These are the errors you're most likely to see. They're all in the `Quoin\Exception` namespace:

| Error | When you get it |
|---|---|
| `UnknownAttribute` | A tag has an attribute it doesn't know. The message names the tag and the attribute, and suggests a fix when it can. |
| `InvalidValue` | An attribute has a value it can't take. |
| `InvalidStructure` | Something is in the wrong place, the `<x-doc::document>` root is missing, or a page slot name is unknown. |
| `ImageUnreadable` | An image's `src` file is missing or can't be read as an image. |
| `LayoutOverflow` | A block doesn't fit on a page even after every split that's allowed. The [`overflow` setting](./configuration.md) decides whether this throws or clips. |

When you catch these in your own code, remember that Laravel wraps any exception thrown inside a view in an `Illuminate\View\ViewException`. Call `getPrevious()` on it to get the original error.

### Warnings

Some things aren't errors. A font might not have a character, or an export might have to approximate something or leave it out. The render carries on, and a warning goes to your Laravel log. Every message starts with `[quoin]`, so you can search for it.

Approximations are logged at the `debug` level, and everything else at `warning`. If you'd like a render to fail instead of leaving content out, turn on [strict mode](/guide/rich-text.md#strict-mode).
