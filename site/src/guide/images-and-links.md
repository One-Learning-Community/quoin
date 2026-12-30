# Images, SVG, links and QR codes

## Images

PNG and JPEG always work. WebP, GIF, BMP and AVIF need the `gd` extension.

::: code-tabs#style
@tab Blade
```blade
<x-doc::image src="img/logo.png" width="1.25in" fit="contain" />
<x-doc::image :data="$chartPng" width="100%" />
```
@tab PHP
```php
use Quoin\{Column, Document, Image, Page};
use function Quoin\{in, pt};

// A 1x1 PNG keeps the example self-contained. Use Image::file('logo.png') in practice.
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

$document = Document::make(Page::letter()->body(
    Column::make(
        Image::bytes($png)->fit('contain')->width(in(1.25))->height(in(1.25)),
    )->gap(pt(8)),
));
```
:::

`Image::bytes()` throws `ImageUnreadable` if the data is cut off or isn't an image.

`fit` can be `contain`, `cover` or `fill`, and it works like CSS `object-fit`.

An image that's wider than the page is scaled down to fit the width. An image that's taller than a page is scaled down to fit on one. The exception is an image you've given an explicit `height`. That height is kept, and if it can't fit on an empty page you'll get a `LayoutOverflow` error (see [Content that doesn't fit](./pages.md#content-that-doesn-t-fit)).

A file that's missing, or isn't a supported image, throws `ImageUnreadable`.

You give an image alternative text with `alt`. That's `->alt('A chart')` in PHP and `alt="A chart"` in Blade. It becomes the `alt` attribute in HTML exports, the description in Word, and the `/Alt` of the figure in a tagged PDF.

`Svg`, `QrCode` and `Equation` take `alt` too, and one rule covers them all. What happens depends on what you set:

- **No alt text.** An image has no description, and a tagged PDF warns about that. An SVG uses its `<title>`. A QR code is described as `QR code: <value>`, and an equation as its linear text.
- **An empty string.** `->alt('')` in PHP, or `alt=""` in Blade, marks the node as decorative. A decorative node is kept out of a tagged PDF's structure. HTML writes an empty `alt` (or `aria-hidden`), and Word gets an empty description.
- **`->alt(null)`.** This goes back to never having set it.

Give every image alt text, and mark the purely decorative ones on purpose.

In markup, an `<img>`'s `alt` is used the same way. No `alt` attribute counts as missing, and `alt=""` is decorative. See [Accessible PDFs](./accessibility.md).

In Blade, a relative `src` is looked up inside `quoin.image_path`, which defaults to `public_path()`. You can't use `..` to get out of that directory. Absolute paths are used as written. Remote URLs are never fetched.

::: danger
Never pass user input to `src`.
:::

### Alt text

`alt` says what a picture shows. It's there for screen readers and for people who can't see the picture. A decorative picture doesn't need any.

::: code-tabs#style
@tab Blade
```blade
<x-doc::image src="img/chart.png" alt="Sales by quarter, rising from 4 to 9 million" />
<x-doc::image src="img/rule.png" alt="" />
```
@tab PHP
```php
use Quoin\Image;

$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

$chart = Image::bytes($png)->alt('Sales by quarter, rising from 4 to 9 million');
$rule  = Image::bytes($png)->alt('');   // decorative

$chart->altText();   // 'Sales by quarter, rising from 4 to 9 million'
```
:::

`altText()` returns what was set. That's `null` when `alt()` was never called, and an empty string for a decorative picture. `isDecorative()` is true for the empty string. Whitespace in alt text is collapsed and trimmed. A Word export never warns about missing alt text.

When you convert HTML with `Markup::html()`, an `<img alt="…">` sets the alt text of the image it becomes.

This is where the alt text ends up in each format:

| Format | What is written |
|---|---|
| HTML | It's the `alt` attribute of the `<img>`. It's empty when the picture is decorative. |
| Word | It's the picture's description, which Word reads out and shows as alt text. It's empty when the picture is decorative. |
| PowerPoint | It's the picture's description, as in Word. |
| PDF | In a tagged PDF, it's the figure's `/Alt`. A decorative picture is an artifact, with no figure. |

## SVG

An SVG is drawn as vector paths, so logos, icons and charts stay sharp at any size.

::: code-tabs#style
@tab Blade
```blade
<x-doc::svg src="img/logo.svg" width="1.5in" />
<x-doc::svg :data="$chartSvg" width="100%" />

<x-doc::svg height="0.3in">
  <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
    <circle cx="12" cy="12" r="10" fill="#4f46e5" />
  </svg>
</x-doc::svg>
```
@tab PHP
```php
use Quoin\{Document, Page, Svg};
use function Quoin\in;

// Svg::file('logo.svg') reads a file instead.
$ring = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100">'
    . '<path fill="#4f46e5" fill-rule="evenodd" d="M50 10 A40 40 0 1 1 49.99 10 Z M50 30 A20 20 0 1 1 49.99 30 Z"/>'
    . '</svg>';

$document = Document::make(Page::letter()->body(
    Svg::fromString($ring)->width(in(1.25)),
));
```
:::

In Blade, give the tag exactly one source. That can be a `src` file, a `data` string of SVG markup, or the markup itself between the tags. To put markup from a variable inside the tag, use `{!! $svg !!}`, because `{{ }}` would escape it.

### Size

An SVG is sized like an image. Its natural size comes from the file:

- Its `width` and `height` attributes give it a natural size.
- If it only has a `viewBox`, each unit counts as a pixel (0.75pt).
- If it has neither, it's 300 by 150 pixels, as in a browser.

If you set `width` or `height`, the other side follows the aspect ratio. An SVG is scaled down to fit the page width, and it never splits across pages.

If you set both `width` and `height`, the SVG's own `preserveAspectRatio` decides where the drawing sits in that box, as it does in a browser. By default the drawing is centered and whole. With `slice` it's cropped to fill the box, and with `none` it's stretched. Anything drawn outside the box is cut off.

### What's drawn

These parts of SVG are drawn:

- Paths (including arcs and curves), rectangles with rounded corners, circles, ellipses, lines, polylines and polygons.
- Groups with transforms, nested ones too.
- `<use>` and `<defs>`.
- `<style>` rules for tags, classes and ids.
- Fill, stroke and opacity, including a fill or stroke set on a group.
- Linear and radial gradients, which can fill any shape.

`fill-rule="evenodd"` works on the shape itself, in its `style`, in a style sheet or on a group. It's what keeps the hole in a ring, a letter O or a five-point star when the inner outline is drawn the same way round as the outer one.

A few things aren't drawn yet: `<clipPath>`, `<mask>`, `<filter>`, `<pattern>`, `<image>`, `<marker>`, `<symbol>`, `<textPath>`, `<tspan>`, links and nested `<svg>` elements. If an SVG uses any of them, you get a warning that names them, and the rest of the drawing still appears.

Before an SVG is read, `<?xml-stylesheet?>` processing instructions and `xml:base` are removed.

### In Word and PowerPoint

Word export draws each SVG into a picture with `rsvg-convert` or Imagick. See [SVG in Word](./word-export.md#svg-in-word). PowerPoint export keeps the SVG and puts a picture drawn the same way beside it, for programs that can't show SVG. See [Pictures](./powerpoint-export.md#pictures).

### Text

Text in an SVG is set in your document's fonts and embedded like the rest of the PDF, so it prints the same everywhere. If the SVG's `font-family` names a family you've [registered](./fonts.md), that family is used. Otherwise the text uses the font family of the `<x-doc::svg>` element itself. Bold and italic pick the matching faces, and your fallback families cover any characters the font is missing.

HTML exports are different. By default the browser sets SVG text in its own fonts, because an SVG shown as an image can't use the page's fonts. The [`inlineSvgs` option](./html-export.md#inline-svgs) writes SVGs into the page, where their text uses the page's fonts. If you don't use it and the text needs to look the same in both formats, convert the text to outlines in your design tool.

### SVGs from other people

You can draw SVGs you didn't make yourself, such as an uploaded logo. These protections are built in:

- Files, DTDs and URLs that an SVG refers to are never loaded.
- An SVG that declares entities is refused.
- Scripts and event handlers are removed.
- SVGs over 10 MB are refused. So are ones that would take more than a few seconds to draw. That way a crafted file can't keep your server busy for minutes.

The drawing time is estimated from what the SVG draws, with every `<use>` counted. A path or polygon point costs one unit, a circle or ellipse costs 15, and any other element costs 5. The limit is a million units. That's room for a line chart with several hundred thousand points, or a scatter plot with about 65,000 circles.

A refused or broken SVG throws `ImageUnreadable` with the reason.

A relative `src` in Blade follows the same rules as for images, so keep user input out of `src`.

In HTML exports, an SVG becomes an `<img>` with the SVG in a `data:` URI by default. It isn't added to the page as markup, so a browser won't run anything in it or fetch anything it links to. The [`inlineSvgs` option](./html-export.md#inline-svgs) changes that, and it comes with a warning.

### Alt text for an SVG

`<x-doc::svg>` and `Svg` take `alt`, like an image does. If you don't set one, the SVG's root `<title>` is used. `alt('')` overrides the title and marks the SVG as decorative.

```blade
<x-doc::svg src="img/chart.svg" alt="Sales by quarter" />
```

```php
$svg = Svg::file('chart.svg')->alt('Sales by quarter');
$svg->altText();   // 'Sales by quarter'; null without alt(), the title is not read
```

In HTML, the alt text is the `<img>`'s `alt`. An inline SVG gets `role="img"` and `aria-label`, or `aria-hidden="true"` when it's decorative. In Word, it's the picture's description. HTML you convert with markup never produces an SVG, so there `alt` only reaches images.

## Links

A link makes everything inside it clickable. `Link::to()` accepts `http`, `https`, `mailto`, `tel` and `#fragment` links. Any other scheme, or an address that contains a line break or NUL, throws `InvalidValue` when you build the link.

Links inside [rich text](./rich-text.md) are untrusted, so they're handled differently. An unsupported one is dropped and reported instead.

::: code-tabs#style
@tab Blade
```blade
<x-doc::link href="https://example.com">
  <x-doc::text underline color="indigo-600">example.com</x-doc::text>
</x-doc::link>
```
@tab PHP
```php
use Quoin\{Document, Link, Page, Text};

$document = Document::make(Page::letter()->body(
    Link::to('https://example.com', Text::make('example.com')->underline()->color('indigo-600')),
));
```
:::

To link a few words in the middle of a sentence, use `<a href="…">` inside a text tag.

## QR codes

A QR code is drawn as vector squares, so it stays sharp at any print size and doesn't need an image library.

::: code-tabs#style
@tab Blade
```blade
<x-doc::qr-code :value="route('invoices.pay', $invoice)" width="1.25in" />
```
@tab PHP
```php
use Quoin\{Document, Page, QrCode};
use function Quoin\in;

$document = Document::make(Page::letter()->body(
    QrCode::make('https://acme.test/pay/INV-142')->width(in(1.25)),
));
```
:::

A QR code is always square. Set `width` (or `height`) to size it. Without one it's about 1in across, which scans comfortably from a phone. Scanners need a blank margin around the code, four modules wide, and that margin is included in the size.

The squares use the text color, so `color="indigo-700"` works. Keep the contrast high, and set `background` if the code sits on something dark. Padding, borders and rounded corners work as they do on any box.

These are the settings for the code itself:

| Attribute | PHP | What it does |
|---|---|---|
| `value` | `QrCode::make($value)` | The text or URL to encode. |
| `level` | `QrCode::make($value, ErrorCorrection::High)` | How much damage the code survives: `L`, `M` (the default), `Q` or `H`. Higher levels hold less text. |
| `quiet-zone` | `->quietZone(2)` | The blank margin in modules. Lower it only if the code already sits on a plain background. |

A QR code holds up to 213 characters at the default level, which is plenty for URLs and payment references. Longer text throws an error that says how much fits. If you need more, see [Longer text](#longer-text).

In HTML exports, a QR code becomes an inline SVG.

### Styled QR codes

A QR code can have round dots, different eyes (the three squares in the corners), an eye color or a gradient. Styled codes are drawn by [BaconQrCode](https://github.com/Bacon/BaconQrCode). It's an optional package, so install it first:

```bash
composer require bacon/bacon-qr-code
```

If it isn't installed, styling a code throws an error that gives you that command. Plain codes never need it.

::: code-tabs#style
@tab Blade
```blade
<x-doc::qr-code
    :value="route('invoices.pay', $invoice)"
    shape="dots"
    eyes="dot"
    eye-color="rose-600"
    gradient="indigo-600 cyan-700"
    width="1.5in"
/>
```
@tab PHP
```php
use Quoin\{Document, Page, QrCode};
use Quoin\Barcode\{QrEyes, QrShape};
use function Quoin\in;

$document = Document::make(Page::letter()->body(
    QrCode::make('https://acme.test/pay/INV-142')
        ->shape(QrShape::Dots)
        ->eyes(QrEyes::Dot)
        ->eyeColor('rose-600')
        ->gradient('indigo-600', 'cyan-700')
        ->width(in(1.5)),
));
```
:::

These are the styling options:

| Attribute | PHP | What it does |
|---|---|---|
| `shape` | `->shape(QrShape::Dots)` | How the modules are drawn: `square` (the default), `rounded` or `dots`. Rounded and dots raise `level` to `Q`. |
| `eyes` | `->eyes(QrEyes::Dot)` | How the corner eyes are drawn: `square` (the default), `dot` (a square ring around a round dot) or `pointy` (a rounded ring with one square corner facing the middle). |
| `eye-color` | `->eyeColor('rose-600')` | A color for the eyes. Without it they match the modules. |
| `gradient` | `->gradient('indigo-600', 'cyan-700')` | Two colors, separated by a space, that the modules fade between instead of using the text color. |
| `gradient-type` | `->gradient($from, $to, QrGradientType::Radial)` | Which way the gradient runs: `diagonal` (the default, from the top left), `inverse-diagonal`, `horizontal`, `vertical` or `radial` (from the center outwards). |

A styled code still encodes the same modules as a plain one. Only the drawing changes.

Dots and rounded modules leave less ink for a scanner to find, so they raise the error correction level to `Q`, unless you've chosen `H`. A code at that level holds less text, up to 151 characters instead of 213. A longer value throws an error that explains why. Eye shapes, eye colors and gradients leave the level alone.

Keep every color dark against the background, and test a printed code with a few phones before you send it out.

In HTML exports, a styled code becomes an SVG image with the value as its alt text.

### Longer text

If you have BaconQrCode installed, you can use its encoder, which holds up to 2,953 bytes at level `L`. Pass it as the third argument:

```php
use Quoin\Barcode\Bacon\BaconQrEncoder;
use Quoin\Barcode\ErrorCorrection;
use Quoin\QrCode;

$qr = QrCode::make($longText, ErrorCorrection::Medium, new BaconQrEncoder());
```

To use another encoder, implement `Quoin\Barcode\QrEncoder`, or pass a grid you've encoded yourself to `QrCode::fromModules()`.
