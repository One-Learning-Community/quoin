# Styles and themes

## Style methods

You style a component with methods in PHP or with attributes in Blade. Every component has the same ones, and they fall into three groups:

- **Box:** `width`, `height`, `minWidth`, `maxWidth`, `minHeight`, `maxHeight`, `padding`, `margin`, `border`, `borderWidth`, `borderColor`, `radius`, `background`, `opacity`, `grow`, `shrink`, `basis`, `alignSelf`.
- **Text:** `font`, `size`, `weight`, `bold`, `italic`, `color`, `lineHeight`, `letterSpacing`, `left`, `center`, `right`, `justifyText`, `underline`, `strike`.
- **Pagination:** `keepTogether`, `keepWithNext`, `breakBefore`, `breakAfter`, `minLines`.

Text properties are inherited, as in CSS. If you set one on a box, everything inside the box gets it. Box properties apply only to the box you set them on.

Some PHP setters take an option, such as an alignment. You can pass the enum case, or you can pass the same string a Blade attribute would use. The match ignores case and surrounding spaces. These two lines do the same thing:

```php
$row->align(Align::Center);
$row->align('center');
```

Strings work in all of these places:

- `direction`, `justify` and `align` on views, rows and columns.
- `alignSelf`, `textAlign` and the style argument of `border`.
- `textAlign` on a table cell.
- `fit` on an image.
- `marker` on a list.
- `anchor` on a `Place`.
- On a QR code: the `level` argument of `QrCode::make()`, `errorCorrection`, `shape`, `eyes` and the type of `gradient`.

Where the value is a letter, as it is for a QR level, the case name works too. `'H'` and `'high'` are the same.

If you pass a string that isn't one of the options, you get an `InvalidValue` error that suggests the closest match, such as `Did you mean "center"?`. The enum still works, and it gives your editor the list of values.

Setters and attributes accept string shorthands, such as `'center'` for an alignment or `'slate-50'` for a color. Constructors are different. `Style::make()`, `Theme` and `ThemeOverride` take typed values only.

The same rules apply whichever way a value arrives. Each of these throws `InvalidValue`:

- A negative width.
- An `opacity` above 1.
- A negative `grow`.
- A `minLines` below 1.
- A font weight outside 1 to 1000.

`direction` is the flex direction of a row or column. It isn't the direction of the text. When text direction is supported, it will use `dir`.

The [style attributes reference](/reference/style-attributes.md) lists every Blade attribute and the values it accepts.

## The theme

The theme sets the document's default font, size, color and line height. It also holds your named styles. If you don't change anything, text is Inter at 10pt, weight 400, in `slate-900`, with a line height of 1.4.

In PHP, you change the defaults by passing a theme to the export:

```php
use Quoin\{Document, Page, Text};
use Quoin\Export\PdfOptions;
use Quoin\Style\Theme;
use Quoin\Value\Color;

use function Quoin\pt;

$theme = Theme::default()->with(fontSize: pt(11), lineHeight: 1.5, color: Color::parse('slate-800'));

$document = Document::make(Page::letter()->body(Text::p('Set in 11pt.')));
$options = new PdfOptions(theme: $theme);
// $document->toPdf($options)->save('out.pdf');
```

In Laravel, set the same defaults in `config/quoin.php`:

```php
'theme' => ['font_family' => 'Inter', 'font_size' => 11, 'line_height' => 1.5, 'color' => 'slate-800'],
```

## Named styles

A named style is a set of properties you define once and reuse by name, like a CSS class.

::: code-tabs#style
@tab Blade
```php
// config/quoin.php
'styles' => [
    'panel' => ['padding' => '12pt', 'background' => 'slate-50', 'radius' => '8pt'],
],
```

```blade
<x-doc::column style="panel">…</x-doc::column>
```
@tab PHP
```php
use Quoin\{Column, Document, Page, Text};
use Quoin\Export\PdfOptions;
use Quoin\Style\{Style, Theme};
use Quoin\Value\{Color, Edges};
use function Quoin\pt;

$theme = Theme::default()->withStyle('panel', Style::make(
    padding: Edges::all(pt(12)),
    background: Color::parse('slate-50'),
    radius: pt(8),
));

$document = Document::make(Page::letter()->body(
    Column::make(Text::make('Inside a panel'))->apply('panel'),
));
$options = new PdfOptions(theme: $theme);
```
:::

If you also set a property directly on the component, as an attribute or a method, that value wins over the named style's.

You can apply several names at once, like CSS classes. `style="panel panel.wide"` applies `panel` and then `panel.wide`, and later names win.

A name that doesn't exist throws an error that suggests the closest match.

::: tip Reserved names
The decorators use these style names: `card`, `callout`, `blockquote`, `section`, `field`, `choice`, `key-value`, `badge`, `stat`, `totals`, `signature`, `equation`, `pre`, `code`, `code-block`, `toc`, `markup.table`, `markup.th`, `markup.td`, `markup.hr`, and anything starting with them. If you define a style with one of those names, it replaces the built-in one. That's how you [restyle a decorator](./decorators.md#restyling), and how you can restyle one by accident.
:::

## Changing the theme for one document or page

Every document shares the theme above. To change it for one document or one page, give that document or page an override. An override only names the values it changes. Everything else comes from the level above it.

There are three levels:

1. The base theme, which is `PdfOptions(theme:)` or the config.
2. The document.
3. The page.

For each value, a later level wins. Named styles are merged, not replaced. If you override `callout.warning` with only a background, it keeps its border and padding.

An override can set the font family, font size, color, line height, mono family, the [code theme](./text.md#themes-and-colors) and named styles. In PHP it can also set font weight, cell padding and minimum lines, as `Theme::with()` does.

The example below is a report. It sets the body at 11pt, puts the cover page in another font, and shrinks the appendix. One thing to know before you try it: `Merriweather` is not bundled, and a font family in an override must be bundled or registered (see [Fonts](./fonts.md)). Swap in `Inter` or a family you have registered.

::: code-tabs#style
@tab Blade
```blade
<x-doc::document :theme="['font_size' => 11, 'color' => 'slate-800']">
    <x-doc::page :theme="['font_family' => 'Merriweather', 'styles' => ['h1' => ['font-size' => '36pt']]]">
        <x-doc::h1>Annual report</x-doc::h1>
    </x-doc::page>

    <x-doc::page>…</x-doc::page>

    <x-doc::page :theme="['font_size' => 8]">
        <x-doc::h1>Appendix</x-doc::h1>
        …
    </x-doc::page>
</x-doc::document>
```
@tab PHP
```php
use Quoin\{Document, Page, Text};
use Quoin\Style\{Style, ThemeOverride};
use Quoin\Value\Color;
use function Quoin\pt;

$cover = Page::a4()
    ->theme(new ThemeOverride(
        fontFamily: 'Merriweather',
        styles: ['h1' => Style::make(fontSize: pt(36))],
    ))
    ->body(Text::h1('Annual report'));

$appendix = Page::a4()
    ->theme(new ThemeOverride(fontSize: pt(8)))
    ->body(Text::h1('Appendix'));

$document = Document::make($cover, Page::a4()->body(Text::p('…')), $appendix)
    ->theme(new ThemeOverride(fontSize: pt(11), color: Color::parse('slate-800')));
```
:::

If you call `theme()` again on the same document or page, it merges with the earlier override, and the later call wins.

A page's override applies to its body, headers, footers, background and overlay. Each format handles it in its own way:

- In the PDF, each page is laid out with its own theme.
- In HTML, the page's section carries the differences.
- In Word, the document's values become Word's defaults, and a page's values are written on that page's paragraphs.

In Laravel, you can also change the theme from a controller. Call `->theme()` on the pending document. A brand color per customer is a typical use:

```php
Quoin::view('pdf.invoice', $data)
    ->theme(['color' => $customer->brand_color])
    ->pdf();
```

The keys are `font_family`, `mono_family`, `font_size` (a number, in points), `color`, `line_height`, `code_theme` and `styles`. `styles` has the same shape as `quoin.styles`, and `quoin.theme` takes the same keys.

In Laravel the order is:

1. The config.
2. The view's `<x-doc::document :theme>`.
3. The controller's `->theme()`.
4. The page's `:theme`.

Named styles behave differently here than in the config. A style in `quoin.styles` replaces a built-in style of the same name. A named style in an override merges onto the existing one.

A bad value, such as an unknown color, throws an error. A font family that isn't bundled or registered is handled differently in Laravel and in PHP:

- In Laravel it throws an error, and the error names the tag or call it came from.
- In PHP the PDF export fails with `FontNotFound`, without naming the override. HTML and Word accept the name.

::: warning New style names
Blade checks style names while it renders the view, and that happens before the controller's `->theme()` runs. So a controller's `->theme()` can change values and restyle names that already exist. If the view uses a new style name, you have to define it in `quoin.styles` or in a `:theme` in the view.
:::

## Heading styles

Headings take their look from the theme's `h1` to `h4` styles. If you haven't defined those, headings use the built-in look, which is bold at 24, 18, 14 and 12pt.

A heading's style is built up in layers, and each layer can override the one before:

1. The built-in heading look.
2. The theme's style for its level, `h1` to `h4`, if you defined one.
3. The heading's own style name, such as `style="chapter"`.
4. The heading's own properties.

`h1` applies only to level 1 headings, and the same goes for the other levels. In markup, `<h5>` and `<h6>` become level 4 headings and use `h4`. You can still write `style="h1"` on other nodes, and it works like any named style. A table of contents still finds headings by level.

Here's how you'd make every level 1 heading indigo and 28pt:

::: code-tabs#style
@tab Laravel
```php
// config/quoin.php
'styles' => [
    'h1' => ['color' => 'indigo-700', 'font-size' => '28pt'],
],
```
@tab PHP
```php
use Quoin\Style\{Style, Theme};
use Quoin\Value\Color;
use function Quoin\pt;

$theme = Theme::default()->withStyle('h1', Style::make(
    color: Color::parse('indigo-700'),
    fontSize: pt(28),
));
```
:::

This also means that if you already have a style named `h1` to `h4`, it styles the headings of that level.
