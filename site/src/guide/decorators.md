# Decorators

Decorators are ready-made components for the things most documents need: a bordered card, a highlighted note, a numbered section, an answer box. They take their look from the theme. That means they match across your documents, and you restyle them in one place.

There are twelve of them:

| Decorator | PHP | Blade |
|---|---|---|
| [Card](#card) | `Card` | `<x-doc::card>` |
| [Callout](#callout) | `Callout` | `<x-doc::callout>` |
| [Blockquote](#blockquote) | `Blockquote` | `<x-doc::blockquote>` |
| [Section](#section) | `Section` | `<x-doc::section>` |
| [Field](#field) | `Field` | `<x-doc::field>` |
| [Choice list](#choice-list) | `ChoiceList` | `<x-doc::choices>` |
| [Key-value list](#key-value-list) | `KeyValueList` | `<x-doc::key-value>` |
| [Badge](#badge) | `Badge` | `<x-doc::badge>` |
| [Stat](#stat) | `Stat` | `<x-doc::stat>` |
| [Totals](#totals) | `Totals` | `<x-doc::totals>` |
| [Signature](#signature) | `Signature` | `<x-doc::signature>` |
| [Code block](/guide/text.md#code-blocks) | `CodeBlock` | `<x-doc::pre language="…">` |

The PHP classes are in the `Quoin\Decorator` namespace. Each one is built from ordinary boxes, text and tables, so it breaks across pages like anything else and looks the same in PDF and HTML. Style methods and attributes apply to the outer box. For example, `Card::make(...)->padding(pt(12))` changes the padding for that one card only.

## Card

A bordered box, with an optional title bar.

::: code-tabs#style
@tab Blade
```blade
<x-doc::card title="Respondent">
  <x-doc::text>Jane Smith</x-doc::text>
</x-doc::card>

<x-doc::card>
  <x-slot:title><x-doc::text>Rich <b>title</b></x-doc::text></x-slot:title>
  …
</x-doc::card>
```
@tab PHP
```php
use Quoin\{Document, Page, Text};
use Quoin\Decorator\Card;

$document = Document::make(Page::a4()->body(
    Card::make(Text::make('Jane Smith'))->title('Respondent'),
));
```
:::

The title can be a string or any component. It always stays on the same page as the start of the body. To make it a heading, see [Titles as headings](#titles-as-headings).

## Callout

A tinted box with a colored bar down the left side, for notes and warnings.

::: code-tabs#style
@tab Blade
```blade
<x-doc::callout tone="warning" title="Before you start">
  Answers cannot be changed once submitted.
</x-doc::callout>
```
@tab PHP
```php
use Quoin\{Document, Page};
use Quoin\Decorator\Callout;

$document = Document::make(Page::a4()->body(
    Callout::make('Answers cannot be changed once submitted.')->tone('warning')->title('Before you start'),
));
```
:::

The tones are `note` (the default), `tip`, `warning` and `danger`. No label such as "Warning" is added for you, so the wording and any translation are yours. In HTML, a callout becomes an `<aside>`.

## Blockquote

A quotation with a bar down the side and an optional attribution.

::: code-tabs#style
@tab Blade
```blade
<x-doc::blockquote cite="Jane Smith, closing round">
  I came for the PDFs and stayed for the pagination.
</x-doc::blockquote>
```
@tab PHP
```php
use Quoin\{Document, Page};
use Quoin\Decorator\Blockquote;

$document = Document::make(Page::a4()->body(
    Blockquote::make('I came for the PDFs and stayed for the pagination.')->cite('Jane Smith, closing round'),
));
```
:::

The citation appears below the quote, after an em dash. A long quote can split across pages. For a short one, add `keep-together` so the quote and its citation stay on the same page.

## Section

A heading with its content, an optional number, and an optional line under the heading.

::: code-tabs#style
@tab Blade
```blade
<x-doc::section number="3" title="Search terms" rule keep-together>
  …
</x-doc::section>

<x-doc::section number="3">
  <x-slot:title><x-doc::markup :text="$prompt" /></x-slot:title>
  …
</x-doc::section>
```
@tab PHP
```php
use Quoin\{Document, Page, Text};
use Quoin\Decorator\Section;

$document = Document::make(Page::a4()->body(
    Section::make(Text::p('Library catalog, then the open web.'))
        ->number('3')
        ->title('Search terms')
        ->rule()
        ->keepTogether(),
));
```
:::

The number is a string, so `3`, `3.2` and `C` all work. Sections aren't counted for you, and no punctuation is added. The theme controls how the number looks.

With `keep-together`, a section that fits on one page is never split. A longer one still breaks, but its heading always stays with the start of its content.

### Titles as headings

A section or card title is plain text unless you give it a heading level. `heading="1"` to `heading="4"` (`->heading(1)` in PHP) makes the title a real heading. A real heading gets:

- a PDF bookmark
- an entry in the [table of contents](/guide/pages.md#tables-of-contents)
- an `h1` to `h4` tag in HTML
- a Heading 1 to 4 style in Word

It still looks like the section's or card's own title.

::: code-tabs#style
@tab Blade
```blade
<x-doc::toc />
<x-doc::section number="1" title="Units" heading="1">
  …
</x-doc::section>
<x-doc::card heading="2">
  <x-slot:title>{{ $unit->name }}</x-slot:title>
  …
</x-doc::card>
```
@tab PHP
```php
use Quoin\{Document, Page, Text, Toc};
use Quoin\Decorator\{Card, Section};

$document = Document::make(Page::a4()->body(
    Toc::make(),
    Section::make(Text::p('Every unit in the course.'))->number('1')->title('Units')->heading(1),
    Card::make(Text::p('Reading and discussion.'))->title('Unit 1: Foundations')->heading(2),
));
```
:::

A numbered section's entry and bookmark include the number, such as "1 Units". To set different text, put `bookmark("…")` on the title `Text`. In Blade, build the title in PHP to do that.

The title has to be text. A title slot is joined into one line of text, so a heading tag inside the slot doesn't make a heading. Use `heading` instead. In PHP, a title that's a box or another component can't be a heading, and it throws `InvalidStructure`.

To make any text a heading without the h1 to h4 look, use `Text::make('…')->asHeading(2)`.

## Field

A bordered box that shows an answer or a value, with a placeholder when it's empty. For a paper-form look, `variant="line"` keeps only a rule along the bottom.

::: code-tabs#style
@tab Blade
```blade
<x-doc::field label="Comments" placeholder="No response" lines="3">{{ $comments }}</x-doc::field>
```
@tab PHP
```php
use Quoin\{Document, Page};
use Quoin\Decorator\Field;

$comments = '';

$document = Document::make(Page::a4()->body(
    Field::make($comments)->label('Comments')->placeholder('No response')->lines(3),
));
```
:::

A field counts as empty if it has no content or only whitespace. `lines` sets a minimum height in lines of text, so the box scales with the theme's font size and line height. If those lines won't fit in the space left on the page, the field moves to the next page.

Where style attributes apply depends on the label. Without a label, they apply to the box. With a label, they apply to the label and box together. To style only the box, use the theme's `field` style.

## Choice list

A list of options with checkboxes or radio buttons, some of them checked.

::: code-tabs#style
@tab Blade
```blade
<x-doc::choices type="checkbox" emphasize-selected>
  <x-doc::choice selected>Library catalog</x-doc::choice>
  <x-doc::choice selected>Web search</x-doc::choice>
  <x-doc::choice>Asked a colleague</x-doc::choice>
</x-doc::choices>
```
@tab PHP
```php
use Quoin\{Document, Page};
use Quoin\Decorator\ChoiceList;

$document = Document::make(Page::a4()->body(
    ChoiceList::checkbox()
        ->option('Library catalog', selected: true)
        ->option('Web search', selected: true)
        ->option('Asked a colleague')
        ->emphasizeSelected(),
));
```
:::

`type` is `checkbox` (the default) or `radio`. In PHP, use `ChoiceList::checkbox()` or `ChoiceList::radio()`. `emphasize-selected` makes the selected labels bold.

In a [tagged PDF](./accessibility.md), each marker is read out as "selected" or "not selected". To change those words, pass `selected-text` and `unselected-text` in Blade, or call `->stateText('ausgewählt', 'nicht ausgewählt')` in PHP. Neither can be blank. The text is only used as alternative text for screen readers, and nothing is drawn.

In Laravel, tags without these attributes use the `quoin::choices.selected` and `quoin::choices.unselected` translations. So one language file localizes every list. See [Translations](../laravel/going-further.md#translations) in the Laravel guide.

The checkboxes and radio buttons are drawn as shapes. They don't depend on your font having ☐ or ● characters, and they look the same in PDF and HTML. In Word they're written as the characters ☐, ▣, ○ and ◉, so there they take the font's look.

The markers are sized to match the text and line up with the first line of each label. A long list can break across pages between options, but never in the middle of one.

## Key-value list

Labels and values in two aligned columns.

::: code-tabs#style
@tab Blade
```blade
<x-doc::key-value label-width="30%">
  <x-doc::kv label="Respondent">Jane Smith</x-doc::kv>
  <x-doc::kv label="Submitted">2026-03-02 14:30</x-doc::kv>
  <x-doc::kv label="Overall"><x-doc::badge tone="tip">Agree</x-doc::badge></x-doc::kv>
</x-doc::key-value>
```
@tab PHP
```php
use Quoin\{Document, Page};
use Quoin\Decorator\{Badge, KeyValueList};
use function Quoin\percent;

$document = Document::make(Page::a4()->body(
    KeyValueList::make()
        ->row('Respondent', 'Jane Smith')
        ->row('Submitted', '2026-03-02 14:30')
        ->row('Overall', Badge::make('Agree')->tone('tip'))
        ->labelWidth(percent(30)),
));
```
:::

It's a borderless table, so the labels line up and a long list breaks cleanly between rows. Without `label-width`, the label column is as wide as the longest label. If your labels are long, set a width so they wrap and leave room for the values.

## Badge

A small rounded label, for statuses and tags.

::: code-tabs#style
@tab Blade
```blade
<x-doc::badge tone="warning">Overdue</x-doc::badge>
```
@tab PHP
```php
use Quoin\{Document, Page};
use Quoin\Decorator\Badge;

$document = Document::make(Page::a4()->body(
    Badge::make('Overdue')->tone('warning'),
));
```
:::

The tones are `neutral` (the default), `note`, `tip`, `warning` and `danger`. They match the callout colors. A badge is a block that's only as wide as its text. For a lighter look, `variant="outline"` draws a border in the tone's color instead of filling the badge.

### Inline badges

To put a badge in the middle of a line of text, use it inside a text tag.

In Blade, `<x-doc::badge>` inside a text tag is an inline badge. The text tags are `<x-doc::text>`, `<x-doc::p>`, a heading `<x-doc::h1>` to `<x-doc::h4>`, and the value of a stat. Anywhere else, it's the block badge above.

A list item or table cell holds blocks, so a badge tag there is a block badge. To get an inline one, write it as markup in the cell's text (`<badge tone="tip">New</badge>`) or wrap the line in `<x-doc::p>`.

In inline markup the tag is `<badge>`, with the same `tone` and `variant` attributes.

::: code-tabs#style
@tab Blade
```blade
<x-doc::text>
  The call returns <x-doc::badge tone="tip">201</x-doc::badge> and the new record.
</x-doc::text>
```
@tab Markup
```php
use Quoin\Text;

Text::markup('The call returns <badge tone="tip">201</badge> and the new record.');
```
@tab PHP
```php
use Quoin\{Span, Text};

Text::make('The call returns ')->append(Span::badge('201', 'tip'), ' and the new record.');
```
:::

A few rules apply to inline badges:

- The label is plain text. A tag inside `<badge>` is an error, and so is an empty label.
- A badge inside `<a>` is part of the link.
- Inline badges use the same theme styles as block badges (`badge`, `badge.<tone>`, `badge.<variant>`).

Each format draws them a little differently:

- The PDF draws a rounded pill on the line. It doesn't split the pill across lines unless the pill is wider than the line. One that doesn't fit moves whole to the next line.
- HTML export writes `<span class="pc-badge">`.
- In Word the badge is shaded text with a little padding, without rounded corners. Google Docs shows the shading only. A block badge with a plain-text label is written the same way in Word.

## Stat

A figure on a tinted panel: a small label, the value in large type, and an optional note under it. Put several in a row to make a summary strip.

::: code-tabs#style
@tab Blade
```blade
<x-doc::row gap="12pt">
  <x-doc::stat label="Revenue" note="Up 12% on Q2" grow="1">$48,200</x-doc::stat>
  <x-doc::stat label="Orders" note="38 refunded" grow="1">1,204</x-doc::stat>
  <x-doc::stat label="Rating" grow="1">4.7</x-doc::stat>
</x-doc::row>
```
@tab PHP
```php
use Quoin\{Document, Page, Row};
use Quoin\Decorator\Stat;
use function Quoin\pt;

$document = Document::make(Page::a4()->body(
    Row::make(
        Stat::make('$48,200')->label('Revenue')->note('Up 12% on Q2')->grow(1),
        Stat::make('1,204')->label('Orders')->note('38 refunded')->grow(1),
        Stat::make('4.7')->label('Rating')->grow(1),
    )->gap(pt(12)),
));
```
:::

The value is the tag's content. It takes inline tags, so `<span color="emerald-600">+4.2%</span>` colors it. `label` and `note` also work as slots.

On its own, a stat spans the width like any box. In a row, each one is as wide as its content, so give each `grow="1"` to share the width evenly.

## Totals

The rows under an invoice or quote: labels on the left, amounts right-aligned, and the total in bold above a rule.

::: code-tabs#style
@tab Blade
```blade
<x-doc::totals>
  <x-doc::kv label="Subtotal">$1,000.00</x-doc::kv>
  <x-doc::kv label="Tax (8.25%)">$82.50</x-doc::kv>
  <x-doc::kv label="Total due" total>$1,082.50</x-doc::kv>
</x-doc::totals>
```
@tab PHP
```php
use Quoin\{Document, Page};
use Quoin\Decorator\Totals;

$document = Document::make(Page::a4()->body(
    Totals::make()
        ->row('Subtotal', '$1,000.00')
        ->row('Tax (8.25%)', '$82.50')
        ->total('Total due', '$1,082.50'),
));
```
:::

The rows are the same `<x-doc::kv>` tags as in a key-value list, and `total` marks the ones to emphasize. Any row can be a total. So a total followed by "Amount paid" and a second total for the balance works too.

The block is 45% of the width and sits at the right. You can change that with `width`, for example `width="2.75in"` or `width="100%"`. You can also put the totals in a row next to a paragraph with `grow="1"`, such as payment notes. The totals keep their width and the paragraph takes the rest.

## Signature

A line to sign on, with the signer's name, role and date under it.

::: code-tabs#style
@tab Blade
```blade
<x-doc::row gap="36pt">
  <x-doc::signature name="Jane Smith" role="Director" date="12 March 2026">
    <x-doc::svg src="signature.svg" alt="Jane Smith's signature" height="28pt" />
  </x-doc::signature>
  <x-doc::signature name="Witness" role="Name and date" />
</x-doc::row>
```
@tab PHP
```php
use Quoin\{Document, Page, Row};
use Quoin\Decorator\Signature;
use function Quoin\pt;

$document = Document::make(Page::a4()->body(
    Row::make(
        Signature::make()->name('Jane Smith')->role('Director')->date('12 March 2026'),
        Signature::make()->name('Witness')->role('Name and date'),
    )->gap(pt(36)),
));
```
:::

Whatever the tag holds sits on the line. That can be a signature image, a typed name, or nothing, which leaves room to sign by hand. `name`, `role` and `date` are each optional, and they also work as slots. The date isn't formatted, so pass it the way the document needs it. A signature is 3 inches wide and never splits across pages.

## Restyling

Each decorator gets its look from named styles in the theme, such as `card`, `card.title` and `callout.warning`. To replace a built-in style, define a style with the same name.

::: code-tabs#style
@tab Laravel config
```php
// config/quoin.php
'styles' => [
    'callout.warning' => ['border-color' => 'orange-500', 'background' => 'orange-50'],
],
```
@tab PHP
```php
use Quoin\{Document, Page};
use Quoin\Decorator\Callout;
use Quoin\Export\PdfOptions;
use Quoin\Style\{Style, Theme};
use Quoin\Value\Color;

$theme = Theme::default()->withStyle('callout.warning', Style::make(
    borderColor: Color::parse('orange-500'),
    background: Color::parse('orange-50'),
));

$document = Document::make(Page::a4()->body(Callout::make('Mind the gap.')->tone('warning')));
$options = new PdfOptions(theme: $theme);
// $document->toPdf($options)->save('out.pdf');
```
:::

Nothing is merged. Your style replaces the built-in one entirely, so include every property you want to keep. The [decorator styles reference](/reference/decorator-styles.md) lists every name and its defaults.

### Adding a tone

To add a tone, define its styles and use its name:

```php
'styles' => [
    'callout.success'       => ['border-color' => 'green-600', 'background' => 'green-50'],
    'callout.title.success' => ['color' => 'green-800'],
    'badge.success'         => ['background' => 'green-100', 'color' => 'green-800'],
],
```

```blade
<x-doc::callout tone="success" title="Submitted">Thank you.</x-doc::callout>
<x-doc::badge tone="success">Passed</x-doc::badge>
```

### Variants

A variant restyles every part of a decorator at once. With `variant="compact"`, the decorator also applies `<name>.compact` after each of its built-in names, whenever your theme defines that name. You only define the parts the variant changes:

```php
'styles' => [
    'callout.compact'       => ['padding' => '4pt 8pt', 'gap' => '2pt'],
    'callout.title.compact' => ['font-size' => '0.9em'],
],
```

```blade
<x-doc::callout tone="tip" title="Shortcut" variant="compact">...</x-doc::callout>
```

```php
use Quoin\Decorator\Callout;

Callout::make('...')->tone('tip')->title('Shortcut')->variant('compact');
```

You can give several variants, separated by spaces (`variant="flat compact"`). They apply in that order.

A variant is a lowercase word of letters, digits and hyphens. Some words aren't allowed:

- A word that appears in one of the decorator's own part names, such as `selected` or `radio` on choices, or `title` on a card. The name it would produce already belongs to an existing part. A word like that is rejected with an error that names the collision.
- On `callout` and `badge`, their own tone words: `note`, `tip`, `warning`, `danger`, and `neutral` on a badge. Use `tone()` for those.

Variants come after the tone (`callout.title.warning`, then `callout.title.compact`). They come before your own `style=""` and style modifiers, which still win on the outer box.

A variant that nothing styles is handled differently in Blade and PHP. In Blade, if the theme has no style for the variant on any part of that decorator, you get an error that lists the names it looked for. In PHP, the variant does nothing, because the decorator has no theme to check against.

A few variants are built in. Your theme can restyle them like any other name:

| Variant | How it looks |
|---|---|
| `<x-doc::field variant="line">` | A form line. There's only a rule along the bottom, and no box. |
| `<x-doc::badge variant="outline">` | A border in the tone's color, with no fill. |
| `<x-doc::card variant="flat">` | A tinted panel with no border. |
| `<x-doc::section variant="large">` | A bigger number and title, with more room around them. |

The [code block](/guide/text.md#code-blocks) also has `strip` and `caption` built in.

### Your own decorator

A decorator is a class that implements `Quoin\Decorator\Decorator`. The interface needs `render()`, the style methods, `variant()`, `variants()` and `partNames()`. Two traits cover most of that. `use HasStyle` covers the style methods, and `use HasVariants` covers `variant()` and `variants()`.

That leaves two methods for you to write. `partNames()` returns every built-in style name the decorator applies, without tones. `render()` builds the content. Build each style name with the `part()` helper so that variants work, and apply the user's own style last:

```php
use Quoin\{Node, Text, View};
use Quoin\Concerns\{HasStyle, HasVariants};
use Quoin\Decorator\Decorator;

final class Stamp implements Decorator
{
    use HasStyle;
    use HasVariants;

    private function __construct(private string $label)
    {
    }

    public static function make(string $label): self
    {
        return new self($label);
    }

    public function partNames(): array
    {
        return ['stamp'];
    }

    public function render(): Node
    {
        return View::make(Text::make($this->label))
            ->apply(trim($this->part('stamp') . ' ' . ($this->styleName() ?? '')))
            ->apply($this->style());
    }
}
```

The theme has no `stamp` style, so the export throws until you add one to your theme's styles. The built-in decorators are final, immutable builders. Follow the same pattern, and return clones from your setters.

The traits keep their own state in private properties that start with `quoin`, and their helper code lives outside the traits. So your decorator can declare a `$style` or `$variants` property of its own, or a `toColor()` method, without a clash.

#### Hooks

- `part($name, $tone = null)` builds a part's style names. First comes the built-in name, then `name.tone` when you pass a `$tone`, then `name.variant?` for each variant the user added. A name that ends in `?` is optional. The theme skips it when it doesn't define it, and `Theme::named()` accepts the suffix for the same reason.
- `toneNames()` is a protected method that returns the tone names your decorator has built in. The default is an empty list. Override it so `variant()` rejects a variant word that equals a tone. Otherwise the tone's colors would apply through the variant.
- `withStyle(Style $patch)` is a protected method that returns a clone with the patch merged into the node's own style. Use it for a setter of your own that sets one style property.

A custom decorator gets no structure role of its own in a tagged PDF. Its parts are tagged by their content: text as paragraphs, images as figures, and so on.

#### Clearing text

On the built-in decorators, an empty string clears text you set earlier. `title('')`, `label('')`, `cite('')`, `name('')` and `placeholder('')` all leave the part out. An empty section number counts as unset too. `heading(null)` clears a heading level. Follow the same rule in your own setters.

## A full example

The `responses` example uses eight of the decorators to lay out a completed feedback form. You can read it in [Blade](https://github.com/One-Learning-Community/quoin/blob/main/examples/laravel/views/responses.blade.php) and in [PHP](https://github.com/One-Learning-Community/quoin/blob/main/examples/core/documents/responses.php).
