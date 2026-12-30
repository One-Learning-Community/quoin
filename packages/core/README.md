<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/One-Learning-Community/quoin/main/art/quoin-logo-dark.svg">
  <img alt="Quoin" src="https://raw.githubusercontent.com/One-Learning-Community/quoin/main/art/quoin-logo.svg" width="177">
</picture>

# quoin/core

This is a page layout engine for modern PHP that writes PDFs. You build a document from typed, immutable components, lay it out with flexbox-style rows and columns, and the engine works out the page breaks. It's all PHP. There's no browser and no CSS cascade.

**Documentation:** [one-learning-community.github.io/quoin](https://one-learning-community.github.io/quoin/guide/)

> **Status: 1.1.** The public API won't break before 2.0. Minor versions add features and patch versions fix bugs. Using Laravel? See
> [`quoin/laravel`](../laravel) for the Blade front end of this same engine.

## Requirements

You need PHP 8.4+ with `ext-mbstring`, `ext-zlib` and `ext-dom`.

Composer installs two dependencies. [`dskripchenko/php-pdf`](https://github.com/dskripchenko/php-pdf) (MIT) writes the PDF, and it's used behind a backend adapter. `phactorial/phactorial` handles equations. STIX Two Math is bundled as the math font.

## Quick start

Every example below is a complete snippet. Each one leaves a `Quoin\Document` in `$document` and, where it's needed, a `PdfOptions` in `$options`. The test suite runs every one of them (`tests/Feature/ReadmeTest.php`). Your own code would end with `$document->toPdf()->save('out.pdf')`.

```php
use Quoin\{Column, Document, Page, Text};
use function Quoin\{mm, pt};

$document = Document::make(
    Page::a4()->margin(mm(20))->body(
        Column::make(
            Text::h1('Hello, Quoin'),
            Text::p('A column of text. Inter is bundled, so this embeds a real font.'),
        )->gap(pt(8)),
    ),
)->title('Hello');
```

`$document->toPdf()` returns an `Output`. You can then call one of these on it:

- `->save($path)` writes the PDF to a file.
- `->bytes()` returns the PDF as a string of bytes.
- `->stream()` writes the PDF to output and returns the byte count.

## Elements

These are the pieces you build a document from.

| Element | Purpose |
|---|---|
| `Document::make(Page ...)` | The root. It holds the metadata: `title`, `author`, `subject`, `keywords`, `lang` and `createdAt`. |
| `Page::a4()` (also `a3 a5 a6 letter legal`, `size($w, $h)`, and `named()` for those plus `a0 a1 a2 b4 b5 tabloid executive`) | A page. Its methods are `landscape()`, `margin()`, `header()`, `footer()`, `background()`, `overlay()` and `body()`. `fitContent()` shrinks a body that is too long until it fits on one page. `notes()` and `slideLayout()` are for [PowerPoint](#word-and-powerpoint-export). `Page::template($pdfPage)` sizes a page from a [PDF template](#pdf-templates). |
| `Row::make(...)`, `Column::make(...)` | Flex containers. A row is horizontal and a column is vertical. `fitContent()` shrinks what's in one until it fits the container's height. |
| `Spacer::flex()`, `Spacer::fixed($length)` | A flexible or a fixed gap. |
| `Text::make()`, `h1`-`h4`, `p`, `markup()`, `spans()` | Text, with inline spans. `fitContent()` shrinks a text until it fits on one line, or on as many as you allow. |
| `Image::file()`, `bytes()` | PNG and JPEG images, plus WebP, GIF, BMP and AVIF with `ext-gd`. `fit()` picks how the image fills its box. An image shrinks to fit the page width. An image taller than an empty page shrinks to fit it, unless you set its height yourself. |
| `Svg::file()`, `fromString()` | An [SVG](#svg) drawn as vector paths, sized like an image. |
| `PdfPage::file()`, `bytes()` | A page of an existing [PDF](#pdf-templates), drawn as it is and sized like an image. |
| `Place::at($x, $y, ...)` | Content at a point on the page, for `Page::overlay()`. |
| `ListNode::ordered()`, `unordered()` | Numbered or bulleted [lists](#lists) of `ListItem`s. |
| `Markup::html()`, `text()`, `flatten()` | [HTML and plain text](#markup-input) converted to nodes. |
| `Link::to($uri, ...$children)` | A clickable region around its children. |
| `Table::make()` | A table that knows about pages. |
| `PageNumber::make('Page {page} of {total}')` | The page number and the page count. |
| `PageBreak::make()` | A forced page break. It also works in a column of a row and in a table cell. |
| `ColumnFlow::make(...)`, `ColumnBreak::make()` | Text set in columns, like Word's. A `ColumnBreak` sends what follows to the next column. |
| `Equation::of(...)` | A block [equation](https://one-learning-community.github.io/quoin/guide/equations), built with `Phactorial\Math` nodes. Use `Span::math()` for one inside a line. |
| `Card`, `Callout`, `Blockquote`, `Section`, `Field`, `ChoiceList`, `KeyValueList`, `Badge`, `Stat`, `Totals`, `Signature`, `CodeBlock` | [Decorators](https://one-learning-community.github.io/quoin/guide/decorators) (in `Quoin\Decorator`). These are ready-made pieces that take their look from the theme. |

Components are immutable. Every method returns a modified copy.

## Units

A length is a typed value, and you make one with a helper function: `pt()`, `px()`, `mm()`, `cm()` or `in()`. There's also `percent()` and `fr()`, for the places where a track or a size accepts them. A bare number is never a length, so you can't be unsure about the unit. Some methods also take strings, such as `'1fr 20mm'` or `'slate-500'`, and they say so where they do.

```php
use Quoin\{Column, Document, Page, Row, Text};
use Quoin\Style\Justify;
use Quoin\Value\Edges;
use function Quoin\{mm, pt, percent};

$document = Document::make(
    Page::a4()->margin(mm(15))->body(
        Column::make(
            Row::make(
                Text::make('Left')->grow(1),
                Text::make('Right')->right(),
            )->justify(Justify::SpaceBetween)->gap(pt(12)),
            Text::make('Half width')->width(percent(50))->padding(Edges::of(pt(4), pt(8))),
            Text::make('Fixed 5 cm')->width(mm(50))->border(pt(1), 'slate-300'),
        )->gap(mm(4)),
    ),
);
```

## Styles

Every component has the style methods. Some of them pass down to the component's descendants where that makes sense: font, size, color and alignment.

- **Layout:** `width height minWidth maxWidth minHeight maxHeight padding margin border borderWidth borderColor radius background opacity grow shrink basis alignSelf gap justify`.
- **Text:** `font size weight bold italic color lineHeight letterSpacing left center right justify underline strike`.
- **Pagination:** `keepTogether keepWithNext breakBefore breakAfter minLines`.

A color is a `Color` value or a string. The string can be a hex code (`'#336699'`) or a name from the bundled Tailwind palette (`'slate-900'`, `'indigo-500'`).

Named styles live in the `Theme`. You apply one by its name:

```php
use Quoin\{Column, Document, Page, Text};
use Quoin\Export\PdfOptions;
use Quoin\Style\{Style, Theme};
use Quoin\Value\Color;
use function Quoin\{mm, pt};

$theme = Theme::default()->withStyle('highlight', Style::make(color: Color::parse('indigo-600'), fontWeight: 700));

$document = Document::make(
    Page::a4()->margin(mm(20))->body(
        Column::make(
            Text::make('Plain'),
            Text::make('Named style')->apply('highlight'),
        )->gap(pt(6)),
    ),
);
$options = new PdfOptions(theme: $theme); // pass to toPdf()
```

Pass `PdfOptions` to `toPdf()`.

## Text and inline markup

`Text::make()` draws plain text.

`Text::markup()` reads a small set of inline tags. It never reads HTML. The tags are bold, italic, underline, strike, `<mark>` (a `yellow-200` background), `<code>` (monospace, in the `code` style), `<badge type variant>` (a small pill in the line), `<span>` with style attributes, `<a href>` and `<br>`. An unknown tag is an error.

For full control, build the spans yourself. That includes `Span::code($text)`, `Span::badge($text, $tone, $variant)` and `Span::math(...)` (an inline equation). None of these read markup.

```php
use Quoin\{Column, Document, Page, Span, Text};
use Quoin\Style\Style;
use function Quoin\{mm, pt};

$document = Document::make(
    Page::a4()->margin(mm(20))->body(
        Column::make(
            Text::markup('Plain, <b>bold</b>, <i>italic</i> and <span color="indigo-600">colored</span>.'),
            Text::spans(
                Span::text('Built from '),
                Span::text('spans', new Style(fontWeight: 700)),
                Span::break(),
                Span::text('after a line break.'),
            ),
        )->gap(pt(8)),
    ),
);
```

## Lists

`ListNode::ordered(...)` and `ListNode::unordered(...)` take `ListItem`s. Strings and nodes are wrapped for you. An item holds any block content, including another list.

- `start(int)` sets the first number.
- `marker(ListMarker)` picks the marker style.
- `ListItem::withValue(int)` sets one item's number.

If you don't set a marker, the style follows how deeply the list is nested, counting only lists of the same kind. Ordered lists use `1.`, `a.`, `i.` and then repeat. Unordered lists use `•`, `◦`, `▪` and then repeat.

Markers sit in a right-aligned gutter that's as wide as the list's widest marker, so `9.` and `10.` line up. Each marker lines up with the baseline of its item's first line. An item can split across pages, and its marker stays with its first line. HTML export writes real `<ol>`/`<ul>`/`<li>`.

| `ListMarker` | Shows |
|---|---|
| `Decimal`, `LowerAlpha`, `UpperAlpha`, `LowerRoman`, `UpperRoman` | `1.` `a.` `A.` `i.` `I.` |
| `Disc`, `Circle`, `Square` | `•` `◦` `▪` |
| `None` | No marker. The gutter stays. |

```php
use Quoin\{Document, ListItem, ListNode, Page};
use Quoin\Style\ListMarker;
use function Quoin\mm;

$document = Document::make(
    Page::a4()->margin(mm(20))->body(
        ListNode::ordered(
            ListItem::make('Plan', ListNode::unordered('Scope', 'Budget')),
            'Build',
            ListItem::make('Ship')->withValue(10),
        )->start(3)->marker(ListMarker::UpperAlpha),
    ),
);
```

## Markup input

`Markup` turns text that came from somewhere else (a database column, an editor, an LLM prompt) into nodes. It isn't a browser. It converts a small, useful subset of HTML and reports the rest.

```php
use Quoin\{Column, Document, Page, Text};
use Quoin\Markup\{Markup, MarkupOptions, StyleMode};
use function Quoin\{mm, pt};

$slide = '<h2>Agenda</h2><p>Welcome to <b>Quoin</b>.</p><ol start="3"><li>Intro</li><li>Demo</li></ol>';

$document = Document::make(
    Page::a4()->margin(mm(20))->body(
        Column::make(
            Markup::html($slide, new MarkupOptions(styles: StyleMode::Theme)),
            Markup::text("Line one\nLine two\n\nA new paragraph."),
            Text::make('× ')->bold()->append(Markup::flatten(Markup::html('<i>label</i>'))),
        )->gap(pt(8)),
    ),
);
```

- `Markup::html(?string, MarkupOptions)` converts an HTML fragment. It's parsed with `ext-dom`, with no network access and no external entities.
- `Markup::text(?string)` decodes entities, turns each newline into a line break and each blank line into a paragraph break. `<` is an ordinary character.
- `Markup::flatten($converted)` joins the result into one `Text` so it can sit inside a line. Block content is flattened with a report. Images and other non-text nodes are removed with a `dropped` report. Like `Text::append(Text)`, it keeps each part's spans (with their styles) and notes. It doesn't keep a part's own Text-level style, such as a paragraph's `style="…"` in `Original` mode.
- Both entry points return a `Text` (a single paragraph of inline content) or a `View`. They accept `null` and `''`, which produce nothing.

`MarkupOptions` has four settings:

| Setting | What it does |
|---|---|
| `styles` | `StyleMode::Theme` (the default) or `Original`. See [Style modes](#style-modes). |
| `images` | A `Closure(string $src): ?string` that returns image bytes. |
| `blankParagraphs` | `BlankParagraphs::Drop` (the default) or `Keep`. |
| `toc` | `true` by default. `false` leaves every converted heading out of tables of contents. The headings keep their look and their bookmarks. |

### What is converted

| HTML | Becomes |
|---|---|
| `p`, `div` | A paragraph. |
| `h1`-`h4`; `h5`, `h6` | The theme's heading presets; `h5` and `h6` use `h4`. |
| `b`/`strong`, `i`/`em`, `u`, `s`/`strike`/`del`, `span`, `br` | Inline spans. |
| `a href` | A link around its content. Other links are removed and their content is kept (see below). |
| `ol`, `ul`, `li` | A `ListNode`. `start` and `type` (`1 a A i I`) work on `ol` only, and `value` works on `li`. |
| `img` | An image, through the resolver. |
| `figure`, `figcaption` | A block. The caption becomes a paragraph below it. |
| `iframe`, `video`, `audio` | A paragraph that links to `src`. The text is its `title`, or the URL if it has none. |
| other block-level tags (`blockquote`, `pre`, `section`, `table`/`tr`/`td`, `dl`/`dt`/`dd`, `hr`, …) | The tag is removed and its content is kept as paragraphs of its own. `pre` keeps its line breaks. |
| anything else, including `code`, `mark`, `sup` | The tag is removed and its content is kept inline. |

Some things are removed or ignored:

- `script`, `style`, `template`, `head`, `noscript`, `object` and `embed` are removed with their content.
- Classes, `id`, `data-*`, `target`, `rel`, blank paragraphs and zero-width characters are ignored without a report.
- Whitespace in the source collapses as it does in a browser. `&nbsp;` is kept.
- Blank paragraphs (`<p></p>`, `<p><br></p>`, `<p><i>&nbsp;</i></p>`) are dropped. With `BlankParagraphs::Keep`, the ones that hold only `&nbsp;` or `<br>` are kept as one blank line each. A truly empty `<p></p>` is dropped in both modes.

### Images

Markup conversion never reads an `<img src>` itself. You give it an `images` closure. The closure gets the raw decoded `src` and returns the image bytes, or `null` for a missing image. A closure that throws counts as a missing image too.

Bytes that aren't a recognized image format are also treated as missing. The formats are PNG and JPEG, plus WebP, GIF, BMP and AVIF with `ext-gd`, and the bytes are checked at conversion time. A missing image shows its `alt` text in italics, or nothing if it has no `alt`.

`width` and `height` attributes apply in both style modes, as CSS pixels at 0.75pt. They only ever set a width. With both, the `width` wins. With only a `height`, the width follows from the image's own aspect ratio. The image keeps the aspect of its bytes, so a tall screenshot still shrinks to fit an empty page.

An `img` inside `a href` becomes a linked image.

```php
use Quoin\{Document, Page};
use Quoin\Markup\{Markup, MarkupOptions};
use function Quoin\mm;

$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
$markup = new MarkupOptions(images: fn (string $src): ?string => $src === 'logo.png' ? $png : null);

$document = Document::make(
    Page::a4()->margin(mm(20))->body(
        Markup::html('<p><img src="logo.png" width="40" height="40"></p><p><img src="gone.png" alt="Missing logo"></p>', $markup),
    ),
);
```

### Style modes

- `Theme` (the default): the HTML supplies structure only. `style="…"` attributes are ignored silently. `img width/height`, `ol start/type` and `li value` still apply.
- `Original`: each element's inline `style="…"` is applied on top of the theme.

In `Original` mode these properties are understood, and `px` converts at 0.75pt:

| CSS | Applies to |
|---|---|
| `color`, `font-size`, `font-weight`, `font-style`, `text-decoration` (`underline`, `line-through`, `none`) | All elements, including spans. |
| `background-color`, `text-align`, `margin`, `padding` | Blocks. |
| `width`, `height`, `min-*`, `max-*` | Blocks and images. |
| `list-style-type` | Lists. |

Every other declaration is dropped, and so is any value the parsers refuse. Each one is reported by declaration. A few details:

- A trailing `!important` is ignored.
- Units are case-insensitive (`12PX`).
- Known gap: CSS color keywords such as `red`, and `hsl()`, aren't recognized yet.
- `float: left|right` renders a normal block, and that's reported. Floats set through classes are invisible to the converter, so they aren't reported.

### What gets reported

Conversion notes travel with the converted nodes. They reach `onWarning` and the fidelity report of every export, once per export, with the node path. Strict mode throws only for the `dropped` ones, as it does everywhere else.

| Case | Level | Fails a strict export |
|---|---|---|
| `iframe`, `video`, `audio` shown as a link | approximated | no |
| `script`, `style`, `template`, `head`, `noscript`, `object`, `embed` removed with their content | approximated | no |
| Missing image shown as its alt text | approximated | no |
| Float rendered as a normal block | approximated | no |
| Unknown tag removed, content kept (once per tag name, at its first occurrence) | approximated | no |
| Block content flattened by `Markup::flatten()` | approximated | no |
| Nesting deeper than 256 levels flattened to text (one report) | approximated | no |
| Missing image with no alt | dropped | yes |
| `iframe`, `video`, `audio` with no usable `src`: removed | dropped | yes |
| Image or other non-text node removed by `Markup::flatten()` | dropped | yes |
| Unsupported link (another scheme, or a relative URL): link removed, content kept | dropped | yes |
| Unsupported inline CSS declaration | dropped | yes |

Only `http:`, `https:`, `mailto:` and `tel:` URLs and `#fragment` links survive. Any other `href`, including a relative one, is removed and its content is kept. The same rule decides whether an `iframe`/`video`/`audio` `src` is usable.

## Tables

A table takes a list of column tracks (`'3fr 25mm 20mm'`, `'1fr 1fr'`, ...), header rows and body rows. It breaks between rows, and never through one unless a single row is taller than a page. The header repeats on every page the table crosses. `repeatHeader(false)` turns that off.

```php
use Quoin\{Document, Page, Table, TableRow, Text};
use function Quoin\{mm, pt};

$rows = [];
for ($i = 1; $i <= 120; $i++) {
    $rows[] = ["Item $i", $i * 3, number_format($i * 12.5, 2)];
}

$table = Table::make()
    ->columns('1fr 25mm 30mm')
    ->headerRow(TableRow::make(
        Text::make('Name')->bold(),
        Text::make('Qty')->bold()->right(),
        Text::make('Price')->bold()->right(),
    )->background('slate-100'))
    ->rows($rows, fn (array $r) => [$r[0], Text::make((string) $r[1])->right(), Text::make($r[2])->right()]);

$document = Document::make(Page::a4()->margin(mm(20))->body($table));
```

## Headers, footers and page numbers

`Page::header()`, `footer()` and `background()` repeat on every page the body fills. `PageNumber::make('Page {page} of {total}')` fills in both numbers, even though `{total}` is only known once the layout is done.

```php
use Quoin\{Column, Document, Page, PageNumber, Row, Spacer, Text};
use function Quoin\{mm, pt};

$body = [];
for ($i = 1; $i <= 80; $i++) {
    $body[] = Text::make("Paragraph $i. " . str_repeat('Lorem ipsum dolor sit amet. ', 6));
}

$document = Document::make(
    Page::a4()->margin(mm(20))
        ->header(Text::make('Quarterly report')->color('slate-500')->size(pt(8)))
        ->footer(Row::make(Spacer::flex(), PageNumber::make('Page {page} of {total}')->size(pt(8))))
        ->body(Column::make(...$body)->gap(pt(6))),
);
```

## Pagination controls

- `keepTogether()`: don't split this block across pages. Move it whole to the next page.
- `keepWithNext()`: keep this block on the same page as its next sibling. Headings do this by default.
- `breakBefore()` / `breakAfter()` and `PageBreak::make()`: force a new page.
- `minLines(n)`: when a paragraph splits, leave at least this many lines at the bottom of one page and carry at least this many to the top of the next.

```php
use Quoin\{Column, Document, Page, PageBreak, Text};
use function Quoin\{mm, pt};

$document = Document::make(
    Page::a4()->margin(mm(20))->body(
        Column::make(
            Text::h2('Section one')->keepWithNext(),
            Text::make(str_repeat('Body text. ', 200))->minLines(3),
            PageBreak::make(),
            Text::h2('Section two')->breakBefore(false),
            Column::make(Text::make('A block'), Text::make('that stays whole'))->keepTogether(),
        )->gap(pt(8)),
    ),
);
```

## Bookmarks

Headings `h1` to `h4` become entries in the PDF's bookmarks panel, nested by level. Any component can add one with `bookmark($title, $level = null)`, and `bookmark(false)` takes a heading out. Headers, footers and backgrounds never add bookmarks. `new PdfOptions(bookmarks: false)` leaves the panel empty.

```php
use Quoin\{Column, Document, Page, Text};

$document = Document::make(Page::a4()->body(Column::make(
    Text::h1('Annual report'),
    Text::h2('A long heading that reads badly in a sidebar')->bookmark('Summary'),
    Column::make(Text::make('…'))->bookmark('Appendix', 1),
)));
```

## Encryption

`new PdfOptions(encryption: Encryption::password('secret'))` encrypts the PDF with AES-256, so it only opens with that password. Readers can print and copy, but not edit.

To set the permissions yourself, use `new Encryption($userPassword, $ownerPassword, print:, copy:, modify:, annotate:, assemble:)`. A few things to know:

- With an empty user password, anyone can open the document, and the permissions still apply.
- Without an owner password, a random one is generated, so the permissions can't be lifted.
- Screen-reader access is always allowed.

Signing and merging are left to php-pdf's `PdfSigner` and `PdfMerger`, which work on the generated PDF.

## QR codes

`QrCode::make($value, ErrorCorrection $level = Medium)` draws a QR code as vector squares in the text color. The code is square, so `width()` (or `height()`) sets the side. The side is 25mm by default, and that includes the quiet zone. `quietZone(n)` sets the quiet zone, which is 4 modules by default.

php-pdf's encoder holds up to 213 bytes at Medium. To use another encoder, implement `Quoin\Barcode\QrEncoder`, or pass a grid to `QrCode::fromModules()`. HTML exports draw the code as an inline SVG.

```php
use Quoin\{Document, Page, QrCode};
use function Quoin\mm;

$document = Document::make(Page::a4()->body(QrCode::make('https://acme.test/pay/INV-142')->width(mm(30))));
```

With the optional `bacon/bacon-qr-code` package installed, you can style a code with `shape(QrShape::Rounded|Dots)`, `eyes(QrEyes::Dot|Pointy)`, `eyeColor($color)` and `gradient($from, $to, QrGradientType $type = Diagonal)`. A few things to know:

- Encoding stays built in. Bacon only draws the modules as an SVG.
- Without the package, styling throws `MissingPackage` with the `composer require` command.
- Dots and rounded modules are harder to scan. So they raise the error correction to `Quartile` (up to 151 bytes) and re-encode the text, unless the level is already `High`. `errorCorrection()` won't take such a code lower.
- `new BaconQrEncoder()` (in `Quoin\Barcode\Bacon`) encodes up to 2,953 bytes when you pass it as the third argument to `make()`.
- HTML exports show a styled code as an SVG image.

```php
use Quoin\{Document, Page, QrCode};
use Quoin\Barcode\{QrEyes, QrShape};
use function Quoin\mm;

$qr = QrCode::make('https://acme.test/pay/INV-142')
    ->shape(QrShape::Dots)
    ->eyes(QrEyes::Dot)
    ->eyeColor('rose-600')
    ->gradient('indigo-600', 'cyan-700')
    ->width(mm(35));
$document = Document::make(Page::a4()->body($qr));
```

## SVG

`Svg::file($path)` and `Svg::fromString($markup)` draw an SVG as vector paths, so it stays sharp at any size.

An SVG is sized like an image. Its `width` and `height` (or its `viewBox`, at one unit to a pixel) give the natural size. Setting one side keeps the aspect ratio, and the SVG shrinks to fit the page width. With both sides set, the SVG's `preserveAspectRatio` places the drawing in the box, and anything outside the box is cut off. An SVG never splits across pages.

**What's drawn.** Paths (arcs included), basic shapes, groups with nested transforms and inherited fill and stroke, `<use>`, `<style>` rules, opacity, `fill-rule="evenodd"`, and linear and radial gradients on any shape.

**What isn't drawn yet.** `<clipPath>`, `<mask>`, `<filter>`, `<pattern>`, `<image>`, `<marker>`, `<symbol>`, `<textPath>` and `<tspan>`. A warning names any of these that the SVG uses.

**Text.** `<text>` is set in the document's embedded fonts. If the `font-family` is one you registered, that family is used. Otherwise the SVG element's own family is used.

**Untrusted SVG is safe to draw.**

- Drawing an SVG never loads the files, DTDs or URLs it names.
- An SVG that declares entities is refused.
- Scripts and event handlers are removed.
- An SVG over 10 MB is refused. So is one that needs more than a million units of drawing work, with each `<use>` counted. A path point is one unit, a circle or ellipse is 15, and any other element is 5. The error is `ImageUnreadable`.

HTML exports show an SVG as an `<img>` with a `data:` URI, never inline, with the SVG's `<title>` as the alt text.

```php
use Quoin\{Document, Page, Svg};
use function Quoin\mm;

$ring = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><title>A ring</title>'
    . '<path fill="#4f46e5" fill-rule="evenodd" d="M50 10 A40 40 0 1 1 49.99 10 Z M50 30 A20 20 0 1 1 49.99 30 Z"/></svg>';

$document = Document::make(Page::a4()->body(Svg::fromString($ring)->width(mm(30))));
```


## PDF templates

`Page::template(PdfPage::file($path))` makes a page the same size as a page of an existing PDF, and draws that page behind everything else on it. That's how you fill in a certificate or a letterhead.

- `PdfPage::file()` and `PdfPage::bytes()` take a `page` number, counted from 1, and a `password` for a protected PDF.
- The PDF is read when you call `Page::template()`. A missing file, a file that isn't a PDF, a wrong password or a missing page throws `PdfUnreadable`.
- The template is drawn as it is, so its text and vector artwork stay sharp. It's stored once, however many pages use it.
- An encrypted document encrypts the template too.

`Page::overlay(Place ...)` puts content at points on the page, over everything else.

- `Place::at($x, $y, ...$nodes)` takes lengths measured from the page's top-left corner, or percentages of its width and height.
- `anchor()` picks which point of the content sits there, from `Anchor::TopLeft` (the default) to `Anchor::BottomRight`.
- Without `width()`, a place is as wide as its content, up to the page width. With a `width()`, which is a length or a percentage of the page width, percentages inside the place are of the place's width.
- The overlay repeats on every page the page template makes.
- A `Place` anywhere else throws `InvalidStructure`.

`PdfPage` also works anywhere in your content, like an image. HTML exports leave PDF pages and templates out and report them as dropped. They position places with CSS.

```php
use Quoin\{Column, Document, Page, PdfPage, Place, QrCode, Text};
use Quoin\Style\Anchor;
use function Quoin\{mm, percent, pt};

// Any PDF works as a template; this one is made with this library.
$template = Document::make(Page::a4()->landscape()->margin(mm(15))->body(
    Column::make(Text::make('Certificate of Completion')->size(pt(32))->bold()->center())
        ->border(pt(4), '#1e3a8a')->padding(mm(12)),
))->toPdf()->bytes();

$document = Document::make(
    Page::template(PdfPage::bytes($template))->overlay(
        Place::at('50%', '45%', Text::make('Ada Lovelace')->size(pt(36))->bold())->anchor(Anchor::Top),
        Place::at('85%', '80%', QrCode::make('https://example.com/verify/123')->width(percent(100)))
            ->width('12%')->anchor(Anchor::Center),
    ),
);
```

## Images and links

```php
use Quoin\{Column, Document, Image, Link, Page, Text};
use Quoin\Style\ImageFit;
use function Quoin\{mm, pt};

// A 1x1 PNG, inline to keep the example self-contained. Use Image::file('logo.png') in practice.
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

$document = Document::make(
    Page::a4()->margin(mm(20))->body(
        Column::make(
            Image::bytes($png)->fit(ImageFit::Contain)->width(mm(30))->height(mm(30)),
            Link::to('https://example.com', Text::make('A link to example.com')->underline()),
        )->gap(pt(8)),
    ),
);
```

## Fonts

Inter and Cousine are bundled, each in Regular, Bold, Italic and BoldItalic. Cousine is the monospace family, and like Inter it's licensed under the SIL Open Font License 1.1. Fonts are subset and embedded, and the 14 standard PDF fonts are never used.

To add your own families, build a `FontSet` of `FontFace`s and pick a family with `font()`. You can also list fallback families for glyphs the primary font lacks.

```php
use Quoin\{Column, Document, Page, Text};
use Quoin\Export\PdfOptions;
use Quoin\Text\{FontFace, FontSet};
use function Quoin\{mm, pt};

// Add your own family (paths to TTFs), here reusing the bundled Inter files under another name:
$brand = array_map(
    static fn (FontFace $face) => new FontFace('Brand', $face->path, $face->weight, $face->style),
    array_filter(FontSet::bundled(), static fn (FontFace $face) => $face->family === 'Inter'),
);
$fonts = (new FontSet())
    ->withFaces(...$brand)
    ->withFallbacks('Inter');

$document = Document::make(
    Page::a4()->margin(mm(20))->body(
        Column::make(
            Text::make('Set in Brand')->font('Brand')->size(pt(18)),
            Text::make('Brand bold')->font('Brand')->bold(),
        )->gap(pt(8)),
    ),
);
$options = new PdfOptions(fonts: $fonts);
// $document->toPdf($options)->save('out.pdf');
```

The backend shapes and reorders text within a single drawn run, which covers kerning and ligatures. Right-to-left and bidirectional paragraph layout (direction, reordering across line breaks, direction-aware alignment) isn't supported yet, and neither is HarfBuzz shaping.

## Fonts in HTML

`HtmlOptions::fontMode` decides how a browser gets the fonts of an HTML export:

- `FontMode::None` (the default): only the `font-family` stack is written. The browser uses what it has.
- `FontMode::Embed`: the registered files are embedded as `data:` URIs in `@font-face` rules.
- `FontMode::Link`: the registered files are linked. The `fontUrl` callback returns each face's URL.
- `FontMode::Sources`: an ordered stack of font sources decides, family by family, where the browser gets the font. Pass the stack as `fontSources`. A source is a `FontSource` object or a closure `fn (FontRequest $r): ?FontAnswer`. Return `null` to pass a family to the next source.

```php
use Quoin\{Document, Page, Text};
use Quoin\Export\{FontMode, HtmlOptions};
use Quoin\Html\{GoogleFonts, LocalFonts};

$document = Document::make(Page::a4()->body(Text::make('Hello')));

// Google Fonts
$google = new HtmlOptions(fullPage: true, fontMode: FontMode::Sources, fontSources: [new GoogleFonts()]);

// Bunny Fonts: same API, another host
$bunny = new HtmlOptions(fullPage: true, fontMode: FontMode::Sources, fontSources: [new GoogleFonts(host: 'https://fonts.bunny.net')]);

// Mixed: your own Acme font is embedded, everything else comes from Google
$mixed = new HtmlOptions(
    fullPage: true,
    fontMode: FontMode::Sources,
    fontSources: [LocalFonts::embed(['Acme']), new GoogleFonts()],
);

$html = $document->toHtml($google)->bytes();
```

A full page gets one `<link rel="stylesheet">` per stylesheet in `<head>`. A fragment has no head, so the same stylesheets are written as `@import` rules at the very start of its `<style>` block. They have to come first, because a browser ignores an `@import` that follows another rule.

**Order matters.** Each family goes to the first source that answers for it, so put specific sources first and catch-all hosts last. `GoogleFonts` accepts every family unless you give it an allowlist. That means a catch-all `GoogleFonts` placed above `LocalFonts` would take your own families. For the same reason, Bunny above Google only makes sense when Bunny has an allowlist (`new GoogleFonts(host: 'https://fonts.bunny.net', families: ['Inter'])`).

**Unsafe and unanswered.** A source might answer with an unsafe URL: a scheme other than http or https, a protocol-relative `//host`, control characters, or an empty face list. That source is skipped, a warning is sent to `onWarning`, and the next source is asked. A family that no source answers for is reported as `font not linked` (an approximation), and the browser falls back to the `font-family` stack.

**Privacy.** With a third-party host, the visitor's browser sends its IP address to that host. LG München I (3 O 17493/20, January 2022) held that this can breach data protection law without consent. Bunny Fonts is a host that states it doesn't log IP addresses, but the request still reaches a third party. Moving to it changes the host, not the question, and it's no compliance guarantee. The fully private routes are `LocalFonts`, `FontMode::Embed` and `FontMode::Link`, which serve fonts you control.

**Content Security Policy.** Three directives are involved:

- `style-src` for the stylesheet host.
- `font-src` for the font domain. Google uses `fonts.googleapis.com` for styles and `fonts.gstatic.com` for fonts. Bunny uses `fonts.bunny.net` for both.
- `font-src data:` for embedded faces (`LocalFonts::embed`, and `FontMode::Embed`).

**Limits.** The font stylesheets are built from the families and weights the document uses. Google rejects the stylesheet of a family it doesn't have, or of a weight it doesn't offer, and the browser then falls back silently. The library can't see that, because it never fetches the stylesheet.

## Fitting content

A certificate or a slide has to stay on one page, however long its text is. `fitContent()` makes content smaller until it fits, down to the smallest scale you give it (0.7 if you don't). It works on a page, on a text, and on a box with a height:

```php
use Quoin\{Column, Document, Page, Text};
use function Quoin\{in, pt};

$document = Document::make(
    Page::letter()->landscape()->margin(in(1))->fitContent(0.6, minText: pt(9))->body(
        Text::make('Maximiliana Featherstonehaugh-Cholmondeley')->size(pt(48))->fitContent(0.5),
        Column::make(Text::p(str_repeat('A description of the course. ', 40)))->height(in(1.5))->fitContent(0.5),
    ),
);

foreach ($document->toPdf()->pages() as $page) {
    // $page->count is how many pages it became, and $page->scale is how small it got.
}
```

[Fitting content on one page](https://one-learning-community.github.io/quoin/guide/pages.html#fitting-content-on-one-page) has the details.

## Word and PowerPoint export

The optional [`quoin/docx`](../docx/README.md) package exports any document as a Word file: `$document->export(new \Quoin\Docx\DocxExporter())->save('invoice.docx')`. Word, LibreOffice and Google Docs work out the page breaks themselves. Anything Word can't show is reported, as with HTML export.

The optional [`quoin/pptx`](../pptx/README.md) package exports it as PowerPoint slides, one per page: `$document->export(new \Quoin\Pptx\PptxExporter())->save('lesson.pptx')`. `Page::notes()` adds speaker notes to a slide, and `Page::slideLayout()` picks a layout from your own template.

## Font cache

Under PHP-FPM every request is a new process, so each font face would be parsed again on every request. The default backend avoids that. It keeps each parsed face in a file, and later processes restore it in a fraction of the time. For Inter, parsing takes 1.7 ms and restoring takes 0.2 ms.

- Each face gets one file of a few hundred KB in `sys_get_temp_dir()/quoin-cache-<uid>`.
- The key covers the font's path, mtime and size, plus the php-pdf version. An updated font or library simply gets a new entry.
- Entries that haven't been used for 30 days are pruned.
- If anything goes wrong (an unwritable directory, a symlinked or foreign-owned one, a damaged file), the backend quietly falls back to parsing. The output is identical either way.

```php
use Quoin\{Document, Page, Text};
use Quoin\Export\PdfOptions;

$document = Document::make(Page::a4()->body(Text::make('Hello')));
$options = new PdfOptions(cacheDir: '/var/cache/myapp/quoin'); // your own directory
$options = new PdfOptions(cacheDir: false);                       // no disk cache
```

A service that renders PDFs all day can let opcache hold the parsed fonts in shared memory. The cost is opcache memory for every face that's ever cached:

```php
use Quoin\{Document, Page, Text};
use Quoin\Backend\PhpPdf\{FontCacheFormat, PhpPdfBackend};
use Quoin\Export\PdfOptions;

$document = Document::make(Page::a4()->body(Text::make('Hello')));
$options = new PdfOptions(backend: new PhpPdfBackend(fontCacheFormat: FontCacheFormat::Php));
```

## Errors

Every error implements `Quoin\Exception\QuoinException`, and says what's wrong and where.

| Exception | Cause |
|---|---|
| `UnknownAttribute` | A style attribute that doesn't exist. The message suggests the closest valid name. |
| `InvalidValue` | A value that can't be parsed (`'12 parsecs'`, a bad color, a bad track list). |
| `FontNotFound` | A family, weight or style that isn't registered. |
| `ImageUnreadable` | A file or bytes that aren't a supported image. |
| `LayoutOverflow` | Content that can't fit on an empty page, such as an image with an explicit `height` taller than the page body. |

By default, overflow throws. `new PdfOptions(overflow: OverflowMode::Clip)` clips instead and reports through `onWarning`.

```php
use Quoin\Exception\QuoinException;
use Quoin\{Column, Document, Page, Text};
use function Quoin\{mm, pt};

try {
    $text = Text::make('Oops')->attributes(['colour' => 'red']);
} catch (QuoinException $e) {
    $text = Text::make('Caught: ' . $e->getMessage());
}

$document = Document::make(Page::a4()->margin(mm(20))->body(Column::make($text)->gap(pt(4))));
```

## Examples

There are runnable scripts in [`examples/core`](../../examples/core): an invoice, a multi-page transcript and a report.

## Credits

Every PDF is written by [`dskripchenko/php-pdf`](https://github.com/dskripchenko/php-pdf), by Denis Skripchenko. The layout engine lays out the document and works out its page breaks. php-pdf does the rest: it parses, subsets and embeds the fonts, applies kerning, embeds images, draws SVG, encodes QR codes, encrypts, and reads the PDFs used as page templates. When more was needed, the maintainer added it upstream. Thank you.

## License

MIT. The bundled Inter and Cousine fonts are under the SIL Open Font License 1.1 (`resources/fonts/Inter/LICENSE.txt`, `resources/fonts/Cousine/OFL.txt`). The color palette is derived from Tailwind CSS (MIT). php-pdf is MIT. See [`NOTICE.md`](../../NOTICE.md).
