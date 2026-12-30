# PowerPoint export

You can export any document as a PowerPoint file (`.pptx`). Each page becomes a slide. People can edit the text, tables, lists, and equations on it.

PowerPoint export lives in its own package:

```
composer require quoin/pptx
```

::: code-tabs#style
@tab Laravel
```php
return Quoin::view('slides.lesson', compact('lesson'))
    ->pptx()
    ->download('lesson.pptx');
```
@tab PHP
```php
use Quoin\{Document, Page, Text};
use Quoin\Pptx\PptxExporter;

use function Quoin\in;

$document = Document::make(
    Page::size(in(13.333), in(7.5))->margin(in(0.6))->body(Text::h1('Photosynthesis')),
);

$document->export(new PptxExporter())->save('lesson.pptx');
```
:::

In Laravel, `->pptx()` returns a `PendingOutput`. It has the same `toString()`, `save()`, `store()`, `download()`, and `inline()` methods as a PDF. Preview routes show the slides when you add `?format=pptx`.

If `quoin/pptx` isn't installed, `->pptx()` throws `MissingExporter` with the command to run.

## Set up a slide

A slide is a page, so set the page size to the size of a slide. PowerPoint's widescreen slide is 13.333 by 7.5 inches:

::: code-tabs#style
@tab Laravel
```blade
<x-doc::page size="13.333in 7.5in" margin="0.6in">
  <x-doc::h1>Photosynthesis</x-doc::h1>
</x-doc::page>
```
@tab PHP
```php
Page::size(in(13.333), in(7.5))->margin(in(0.6))->body(Text::h1('Photosynthesis'));
```
:::

A PowerPoint file has one slide size for all its slides. It comes from the first page. If a later page has another size, that's reported, and its content stays where the page had it.

Text sizes made for paper are small on a slide. Set larger ones in your [theme](./styles.md).

### When there's too much for one slide

If a page's content doesn't fit on its slide, it continues on another slide, as it continues on another page in a PDF. The export reports which page it was and how many slides it took because room ran out. Slides that only follow a page break aren't counted.

To keep a page on one slide, add [`fitContent()`](./pages.md#fitting-content-on-one-page), or `fit-content` in Blade. It makes the content smaller until it fits. A single text or box [can have it too](./pages.md#fitting-one-text-or-one-box). The sizes in the file are the final ones, so PowerPoint doesn't resize the text when someone edits it.

A box with a set height can't continue on another slide. If its content is too tall, the export throws `LayoutOverflow`, as a PDF does. To cut the content off with a warning instead, pass `new PptxOptions(overflow: OverflowMode::Clip)`. In Laravel, the `overflow` setting covers PDF and PowerPoint. See [Content that doesn't fit](./pages.md#content-that-doesn-t-fit).

## A small deck

This view makes a title slide, then one slide for each entry in `$slides`. It uses most of what this page and [Fitting content on one page](./pages.md#fitting-content-on-one-page) describe:

- The theme sets text sizes that suit a slide.
- Each slide has a number in its footer, and speaker notes.
- `fit-content` makes a slide's text smaller when the slide has too many points, down to 60%, and never below 14pt.

::: code-tabs#style
@tab Laravel
```blade
{{-- resources/views/slides/lesson.blade.php --}}
<x-doc::document title="{{ $title }}" :theme="['font_size' => 24, 'styles' => [
    'h1' => ['font-size' => '40pt', 'bold' => true, 'color' => 'emerald-800', 'margin' => '0 0 20pt 0'],
]]">
  <x-doc::page size="13.333in 7.5in" margin="0.8in">
    <x-doc::column height="5.9in" justify="center">
      <x-doc::h1 size="60pt" fit-content>{{ $title }}</x-doc::h1>
      <x-doc::text color="slate-500">{{ $subtitle }}</x-doc::text>
    </x-doc::column>
  </x-doc::page>

  @foreach ($slides as $slide)
    <x-doc::page size="13.333in 7.5in" margin="0.8in" fit-content="0.6" min-text="14pt">
      <x-doc::h1>{{ $slide['title'] }}</x-doc::h1>
      <x-doc::ul>
        @foreach ($slide['points'] as $point)
          <x-doc::li>{{ $point }}</x-doc::li>
        @endforeach
      </x-doc::ul>

      <x-slot:footer>
        <x-doc::page-number align="right" size="12pt" color="slate-500" />
      </x-slot:footer>

      <x-slot:notes>
        <x-doc::text>{{ $slide['notes'] }}</x-doc::text>
      </x-slot:notes>
    </x-doc::page>
  @endforeach
</x-doc::document>
```

```php
$slides = [
    [
        'title' => 'What a plant needs',
        'points' => ['Light, usually from the sun', 'Water, taken up by the roots', /* … */],
        'notes' => 'Ask what plants eat before you show this slide.',
    ],
    // …
];

return Quoin::view('slides.lesson', ['title' => 'How plants make food', 'subtitle' => 'Lesson 3 · Photosynthesis', 'slides' => $slides])
    ->pptx()
    ->download('lesson.pptx');
```
@tab PHP
```php
use Quoin\Pptx\PptxExporter;
use Quoin\{Column, Document, ListNode, Page, PageNumber, Text};
use Quoin\Style\{Style, ThemeOverride};
use Quoin\Value\{Color, Edges};
use function Quoin\{in, pt};

// $title, $subtitle, and $slides hold the same data as in the Laravel tab.
$slide = Page::size(in(13.333), in(7.5))->margin(in(0.8));

$pages = array_map(
    fn (array $s) => $slide
        ->fitContent(0.6, minText: pt(14))
        ->body(Text::h1($s['title']), ListNode::unordered(...$s['points']))
        ->footer(PageNumber::make()->right()->size(pt(12))->color('slate-500'))
        ->notes($s['notes']),
    $slides,
);

$document = Document::make(
    $slide->body(
        Column::make(
            Text::h1($title)->size(pt(60))->fitContent(),
            Text::make($subtitle)->color('slate-500'),
        )->height(in(5.9))->justify('center'),
    ),
    ...$pages,
)->title($title)->theme(new ThemeOverride(fontSize: pt(24), styles: [
    'h1' => Style::make(fontSize: pt(40), fontWeight: 700, color: Color::parse('emerald-800'), margin: Edges::of(pt(0), pt(0), pt(20), pt(0))),
]));

$document->export(new PptxExporter())->save('lesson.pptx');
```
:::

<div class="example-gallery">
  <figure class="example-card three-pages">
    <div class="example-pages"><a :href="$withBase('/examples/lesson-1.png')"><img :src="$withBase('/examples/lesson-1.png')" alt="Slide 1: the title, How plants make food, and a subtitle" loading="lazy"></a><a :href="$withBase('/examples/lesson-2.png')"><img :src="$withBase('/examples/lesson-2.png')" alt="Slide 2: a title and three points at full size" loading="lazy"></a><a :href="$withBase('/examples/lesson-3.png')"><img :src="$withBase('/examples/lesson-3.png')" alt="Slide 3: a title and twelve points in smaller text, so they all fit" loading="lazy"></a></div>
    <figcaption>The slides, pictured from the PDF of the same view. The last one has twelve points, so its text is at 82%. <a :href="$withBase('/examples/lesson.pptx')" download>PowerPoint</a></figcaption>
  </figure>
</div>

## What's on the slides

Quoin lays out the pages as it does for a PDF, and puts everything at the same place on the slide:

- A paragraph is one text box, with its bold, colors, and links.
- The first heading on a slide is the slide's title. PowerPoint shows it in the outline, and screen readers use it.
- Lists have PowerPoint's own bullets and numbers.
- Tables are PowerPoint tables.
- Page numbers are slide numbers, and PowerPoint updates them. The total from `{total}` is plain text.
- Equations are PowerPoint equations, so you can click into them and edit them. Programs that can't show them get a picture of the equation, or text for an equation in a line.
- Alt text carries over to pictures.

A box with a background or a border is grouped with what's inside it, so you can move a card in one piece. PowerPoint can't put a title or a table in a group, so a box that holds one stays ungrouped.

### Links and tables of contents

A link opens its web page. A link around a picture or a paragraph works on the whole box.

In a [table of contents](./pages.md#tables-of-contents), each entry shows the number of its slide and jumps to it. PowerPoint doesn't update these numbers if you move slides later.

## Speaker notes

Notes belong to a page. They show under the slide in PowerPoint and in presenter view:

::: code-tabs#style
@tab Laravel
```blade
<x-doc::page size="13.333in 7.5in" margin="0.6in">
  <x-doc::h1>Photosynthesis</x-doc::h1>

  <x-slot:notes>
    <x-doc::text>Ask what plants eat before you show the next slide.</x-doc::text>
  </x-slot:notes>
</x-doc::page>
```
@tab PHP
```php
Page::size(in(13.333), in(7.5))
    ->body(Text::h1('Photosynthesis'))
    ->notes('Ask what plants eat before you show the next slide.');
```
:::

Only PowerPoint files have the notes. PDF, Word, and HTML exports of the same document leave them out without a warning, so you can make a handout for students from a teacher's slides.

Notes take paragraphs and lists, with bold, italics, and links. They use PowerPoint's own font, size, and color for notes. An equation in them becomes text. If a page continues on more slides, its notes are on the first one.

## Your own template

Give the export a PowerPoint file, and the slides use its look: the backgrounds, the logo, and the theme colors and fonts people see in PowerPoint's menus. It can be a template (`.potx`), a presentation (`.pptx`), or a theme (`.thmx`). Slides and macros in the file are left out.

::: code-tabs#style
@tab Laravel
```php
return Quoin::view('slides.lesson', compact('lesson'))
    ->pptx(template: resource_path('slides/school.potx'))
    ->download('lesson.pptx');
```
@tab PHP
```php
use Quoin\Pptx\{PptxExporter, PptxOptions};

$document->export(new PptxExporter(), new PptxOptions(template: '/path/to/school.potx'))->save('lesson.pptx');
```
:::

In Laravel, `pptx.template` in `config/quoin.php` sets one for every export.

### Colors

Text and grays you haven't set a color for use the template's colors, so a dark template gets light text. The slide's title gets the color the template gives titles. They are linked to the template's theme, so they change if someone picks other colors in PowerPoint's Design tab.

- **Colors you set stay as they are**, in a style, a class, or your [theme](./styles.md).
- **On a background you set**, text without a color uses the template's dark or light color, whichever is easier to read there.
- **Callouts, badges, and code blocks keep their own colors.**
- **`accent-1` to `accent-6` are the template's accent colors.** Use them wherever a color goes, as in `color="accent-1"`. In PDF, Word, and HTML, and without a template, they are Quoin's own indigo, sky blue, green, amber, red, and violet.
- **A QR code stays dark on light**, because many scanners can't read the reverse. On a dark template, it gets a light background.

### What Quoin still decides

- **Fonts come from your Quoin theme.** Quoin needs the font file to lay out text, and a template only names its fonts.
- **Leave room for the template's logo and decorations** with the page's margins. Text that runs over a decoration in another color can be hard to read.
- **The pages must be the size of the template's slides.** If they aren't, the export stops and tells you the size to use.
- **The template's footer, date, and slide number don't show.** Use a page footer, as in any document.
- A page `background` covers the template's.

### Layouts

A slide with a title uses the template's "Title Only" layout, and one without uses its blank layout. To use another, name it as PowerPoint does:

::: code-tabs#style
@tab Laravel
```blade
<x-doc::page size="13.333in 7.5in" slide-layout="Title Slide">
```
@tab PHP
```php
Page::size(in(13.333), in(7.5))->slideLayout('Title Slide');
```
:::

You get the layout's background and decorations. Its empty text boxes aren't filled. If the template has no layout with that name, the export stops and lists the ones it has.

Use only templates you trust. Don't take them from user uploads.

## Fonts

The file names each font but doesn't contain it. If a computer doesn't have the font, PowerPoint uses another one, and lines can break in other places. To name a font that people already have, set its Word name. PowerPoint export uses the same names as [Word export](./word-export.md#fonts-in-word):

```php
$fonts = (new FontSet())->withWordName('Inter', 'Arial');

$document->export(new PptxExporter(), new PptxOptions(fonts: $fonts))->save('lesson.pptx');
```

## Pictures

PNG, JPEG, GIF, and BMP images go in as they are. An SVG goes in as SVG with a PNG beside it, because older programs show only the PNG. This table shows what needs something installed:

| In the document | On the slide | Needs |
|---|---|---|
| WebP and AVIF images | converted to PNG | `ext-gd` |
| QR codes | a PNG | `ext-gd` |
| Styled QR codes | a PNG drawn as in the PDF | `ext-imagick` and `bacon/bacon-qr-code` |
| SVG | the SVG and a PNG | `rsvg-convert` (recommended), or an `ext-imagick` that reads SVG |

Without what it needs, a picture is left out and reported. A styled QR code is drawn with plain squares instead.

[SVG in Word](./word-export.md#svg-in-word) explains how to install `rsvg-convert`. Then give the export its path:

::: code-tabs#style
@tab Laravel
```ini
# .env
QUOIN_RSVG_CONVERT=/usr/bin/rsvg-convert
```
@tab PHP
```php
use Quoin\Pptx\{PptxExporter, PptxOptions};

$document->export(new PptxExporter(), new PptxOptions(rsvgConvert: '/usr/bin/rsvg-convert'))->save('lesson.pptx');
```
:::

## Options

`PptxOptions` takes the same `theme`, `fonts`, `onWarning`, and `strict` as `ExportOptions`, and three settings of its own:

| Option | In Laravel | What it does |
|---|---|---|
| `template` | `pptx.template`, or `->pptx(template: $path)` | The PowerPoint file whose [look the slides use](#your-own-template). |
| `rsvgConvert` | `pptx.rsvg_convert`, which reads `QUOIN_RSVG_CONVERT` | The path of the program that draws the [picture beside an SVG](#pictures). |
| `overflow` | `overflow` | What happens to [content too tall for its box](#when-there-s-too-much-for-one-slide): `OverflowMode::Throw` (the default) or `OverflowMode::Clip`. |

You can read them back with `template()`, `rsvgConvert()`, and `overflow()`.

## What's different from the PDF

These are reported as a warning with the node's path. [Strict mode](./rich-text.md#strict-mode) fails on anything left out. In the table, ≈ means the feature is approximated and ✗ means it's left out:

| In the PDF | In PowerPoint |
|---|---|
| Content that runs over its page | ≈ continues on another slide |
| Pages of different sizes | ≈ every slide has the first page's size |
| A page smaller than 1 inch or larger than 56 inches | ≈ clamped to what PowerPoint takes |
| Font weights other than regular and bold | ≈ bold from 600, regular below |
| A badge in a line of text | ≈ highlighted text |
| A list with boxes, tables, or pictures in its items | ≈ separate text boxes |
| Boxes, rows, or badges in a table cell | ≈ lines of text with the box's color behind them |
| Boxes, rows, or tables in speaker notes | ≈ lines of text |
| Pictures in a table cell or in speaker notes | ✗ left out |
| `slideLayout()` without a template | ≈ a plain layout |
| Styled QR codes without Imagick | ≈ plain squares |
| SVG text | ≈ in the system's fonts |
| PDF page templates and embedded PDF pages | ✗ left out |

Two more things to know:

- PowerPoint breaks the lines of a paragraph itself, so a line can end at another word than in the PDF.
- There's no way yet to add animations or transitions, or to fill the text boxes of a template's layout.
