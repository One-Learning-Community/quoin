# Text

Text is measured with the embedded font's own metrics, so line breaks land where they should. Lines wrap between words. Justified text stretches the spaces between words. A bold or italic run keeps its style when it wraps onto the next line.

## Paragraphs and headings

There are three kinds of text block. Each has a PHP method and a Blade tag:

| PHP | Blade | Use it for |
|---|---|---|
| `Text::make('…')` | `<x-doc::text>` | Plain text in whatever style it inherits. |
| `Text::p('…')` | `<x-doc::p>` | A paragraph, using the theme's paragraph style. |
| `Text::h1('…')` to `h4` | `<x-doc::h1>` to `<x-doc::h4>` | Headings. They stay on the same page as the block after them (see below). |

By default a heading stays on the same page as the block after it, so it isn't left alone at the bottom of a page. You can turn that off with `->keepWithNext(false)` in PHP, or `:keep-with-next="false"` in Blade. In Word the heading paragraph gets keep-with-next, and in HTML it gets `break-after: avoid`. There's one case where the heading still ends up alone: when it and the block after it can't fit on one page together.

Sometimes you want text to count as a heading without the `h1` to `h4` look. In PHP, use `Text::make('…')->asHeading(2)`. There's no Blade tag for this. The text keeps its own style, and it gets everything else a heading gets:

- A bookmark and a [table of contents](./pages.md#tables-of-contents) entry.
- An `h2` tag in HTML.
- A Heading 2 style in Word.

Unlike the presets, it doesn't keep with the next block unless you add `->keepWithNext()`. `headingLevel()` returns a text's level, 1 to 4, or `null` when it isn't a heading.

Font, size, weight, color and alignment are inherited. That means text follows what you set on the box around it:

::: code-tabs#style
@tab Blade
```blade
<x-doc::column color="slate-600" font-size="9pt">
  <x-doc::text>Both lines inherit the color and size.</x-doc::text>
  <x-doc::text bold align="right">This one is bold and right-aligned.</x-doc::text>
</x-doc::column>
```
@tab PHP
```php
use Quoin\{Column, Document, Page, Text};
use function Quoin\pt;

$document = Document::make(Page::letter()->body(
    Column::make(
        Text::make('Both lines inherit the color and size.'),
        Text::make('This one is bold and right-aligned.')->bold()->right(),
    )->color('slate-600')->size(pt(9)),
));
```
:::

On text tags, `align` and `size` are shorthand for `text-align` and `font-size`. On boxes, `align` means something else: it positions the children.

## Text that isn't valid UTF-8

Sometimes text isn't valid UTF-8. A database column in the wrong encoding is a common cause. This doesn't stop the export. Each bad byte becomes the replacement character, and the node gets one `approximated` note, which makes [strict mode](./rich-text.md#strict-mode) say so. The same goes for link text, table cells, code blocks and equations.

Document metadata and `PageNumber` formats are the exception. They have no node to carry a note, so bad bytes there throw `InvalidValue`.

## Keeping spaces and line breaks

By default, a run of whitespace collapses to one space, and a newline counts as a space. The `white-space` style attribute changes that. In PHP it's `Style::make(whiteSpace: WhiteSpace::PreWrap)`. It takes `normal` (the default) or `pre-wrap`. It's inherited, so you can set it on a box or on a single span.

Text pasted from Word or a CMS often has invisible formatting characters in it: soft hyphens, zero-width joiners and spaces, direction marks, word joiners and byte order marks. These are not drawn. The line and paragraph separators U+2028 and U+2029 are treated as newlines.

This is what `pre-wrap` does:

- Spaces are kept, one for each space in the text. That includes the spaces at the start of a line.
- A newline (`\n`, `\r\n` or `\r`) starts a new line.
- A tab moves to the next multiple of four space widths, counted from the start of the line.
- A line longer than the box still wraps. It wraps at a space where it can, and anywhere otherwise. The spaces at a wrap point are dropped, not carried to the next line. The spaces that start a line of the source stay.
- Justified text is not stretched on these lines, because their spaces are part of the layout.

A `pre-wrap` span inside normal text keeps its own spaces, while the text around it collapses as usual.

The exports keep the spacing too:

- In HTML, a `pre` block is written as `<pre>` and inline `code` as `<code>`, with `white-space: pre-wrap` and `tab-size: 4`.
- In Word, the spaces are kept, tabs become real tabs and line breaks become `w:br`. Word's tab stops aren't four space widths apart, so tabbed text can line up differently there than in the PDF.

Blade has two tags for this. `<x-doc::pre>` makes a block in the `pre` style, which is monospace and `pre-wrap`. `<x-doc::code>` makes an inline `code` span inside a text tag. Both take their content literally, so a variable echoed with `{{ $code }}` keeps its `<`, `&` and quotes:

```blade
<x-doc::p>Call <x-doc::code>render()</x-doc::code> once.</x-doc::p>
<x-doc::pre>
    if ($a < $b && $c) {
        echo "ok";
    }
</x-doc::pre>
```

In PHP, `Span::code()` makes the same inline code span. `Text::code()` gives you a text that is only that span. Neither one reads markup, so there's nothing to escape:

```php
use Quoin\{Span, Text};

Text::make('Call ')->append(Span::code('render()'), ' once.');
Text::code('/v2/shipments');
```

The result is identical to `<x-doc::code>` and to `<code>` in markup. That's true in the PDF, in HTML and in Word.

## Code blocks

A code block is a `pre` block with a language. It's colored by a TextMate theme, and it carries a small label with the language's name. The highlighting is done by [Phiki](https://github.com/phikiphp/phiki), which is an optional package:

```bash
composer require phiki/phiki
```

::: code-tabs#style
@tab Blade
```blade
<x-doc::pre language="php">
    $total = array_sum($prices);
    echo "Total: {$total}";
</x-doc::pre>
```
@tab PHP
```php
use Quoin\{Document, Page};
use Quoin\Decorator\CodeBlock;

$document = Document::make(Page::letter()->body(
    CodeBlock::make('$total = array_sum($prices);')->language('php'),
));
```
:::

In Blade, the content is literal, as it is for any `pre`. `{{ $code }}` comes out exactly as the variable's value.

The language name can be an alias. `bash`, `sh`, `shell` and `zsh` all highlight as shell, `js` as JavaScript, `ts` as TypeScript, `py` as Python and `yml` as YAML.

Three things can stop a block from being highlighted the way you asked:

- Phiki isn't installed. The block is still drawn, as plain text.
- Phiki doesn't know the language. The block is still drawn, as plain text.
- The theme is unknown. The default theme is used instead, and the code is still highlighted.

In all three cases the export reports "dropped syntax highlighting". When the package is missing, the note says to install `phiki/phiki`. In [strict mode](/guide/rich-text.md#strict-mode) the export throws instead.

### Labels

The label is the language's display name in upper case, so `language="php"` shows `PHP`. You can replace it with `label`, which shows your text as you wrote it. Pass `false` to turn the label off:

```blade
<x-doc::pre language="json" label="composer.json">{ "name": "acme/app" }</x-doc::pre>
<x-doc::pre language="json" :label="false">{ "name": "acme/app" }</x-doc::pre>
```

In PHP, that's `->label('composer.json')` and `->label(false)`.

A few language names mean "don't color this". `text`, `plaintext`, `txt` and `plain` give a `TEXT` label and no colors. `nohighlight` and `no-highlight` give no label and no colors.

### Looks

By default the label sits at the top right of the box, on a small line above the code. Two variants move it:

- `strip` puts a header bar across the top of the box, with the label in it.
- `caption` puts the label above the box, and draws a rule down the left side instead of a border.

```blade
<x-doc::pre language="php" variant="strip">$a = 1;</x-doc::pre>
```

In PHP, use `->variant('strip')` or `->variant('caption')`. You can't combine the two.

In Laravel, `quoin.code.variant` sets a default for every block. Plain PHP has no document-wide default. Pass `new CodeHighlighting(variant: 'caption')` to each block with `->highlighting()`, or to Markup with `new MarkupOptions(code: new CodeHighlighting(variant: 'caption'))`.

### Keeping a block on one page

If a block lands on a page break, it's split like any other text. To move the whole block to the next page instead, use `->keepTogether()` in PHP, or `keep-together` on `<x-doc::pre>`:

```blade
<x-doc::pre language="php" keep-together>$a = 1;</x-doc::pre>
```

A block taller than a page still splits. In Word, the default look keeps its lines together, and `strip` keeps its header bar with the code.

### Themes and colors

All the colors come from the TextMate theme. That covers the block's background, its text and every token. The default theme is `quoin-light`. You can pick another one for a single block, or for all of them:

::: code-tabs#style
@tab Blade
```blade
<x-doc::pre language="php" theme="github-dark">$a = 1;</x-doc::pre>
```
@tab PHP
```php
use Quoin\Code\CodeHighlighting;
use Quoin\Decorator\CodeBlock;

CodeBlock::make('$a = 1;')->language('php')->theme('github-dark');

// every block that gets this configuration
CodeBlock::make('$a = 1;')->language('php')->highlighting(new CodeHighlighting(theme: 'nord'));
```
:::

Phiki comes with many themes and languages. The themes include `github-light`, `github-dark`, `dracula`, `nord`, `one-dark-pro` and `solarized-light`. The full lists are in [Phiki's documentation](https://phiki.dev). If you name a theme that doesn't exist, the block falls back to the default, with a "dropped syntax highlighting" note.

A document or page can set the default for blocks that don't name a theme. Use `codeTheme` in a `ThemeOverride`, or `code_theme` in a Laravel `:theme`. See [Changing the theme for one document or page](./styles.md#changing-the-theme-for-one-document-or-page).

A few details about where each part of the look comes from:

- The muted label and border colors are worked out from the brightness of the theme's background. A dark theme gets a light label.
- The geometry, meaning the padding, the radius and the label's size, comes from the `code-block` [named styles](/reference/decorator-styles.md).
- The block's own style, such as `->background()` or `background="…"`, overrides the theme's colors.

To recolor every block, pick or write a theme.

### Your own grammars and themes

You can register four things on the highlighter:

- A grammar, which is a TextMate grammar JSON file.
- A theme, which is a VS Code or TextMate theme JSON file.
- An alias for a language name.
- An injection grammar.


::: code-tabs#style
@tab Laravel
```php
// config/quoin.php
'code' => [
    'theme' => 'my-theme',
    'grammars' => ['demo' => resource_path('grammars/demo.tmLanguage.json')],
    'themes' => ['my-theme' => resource_path('themes/my-theme.json')],
    'aliases' => ['dm' => 'demo'],
    'injections' => [
        ['path' => resource_path('grammars/todo.injection.json'), 'into' => ['source.demo', 'source.php']],
    ],
],
```
@tab PHP
```php
use Quoin\Code\{CodeHighlighting, PhikiHighlighter};
use Quoin\Decorator\CodeBlock;

$highlighter = (new PhikiHighlighter())
    ->grammar('demo', 'grammars/demo.tmLanguage.json')
    ->theme('my-theme', 'themes/my-theme.json')
    ->alias('dm', 'demo')
    ->injection('grammars/todo.injection.json', ['source.demo', 'source.php']);

$block = CodeBlock::make('demo text')
    ->language('dm')
    ->highlighting(new CodeHighlighting($highlighter, theme: 'my-theme'));
```
:::

To turn highlighting off for a block, pass `CodeHighlighting::none()`. The block is drawn as plain text.

One thing to watch in PHP: registering returns a new highlighter and leaves the one you called it on unchanged. So build yours with `(new PhikiHighlighter())->grammar(...)` and pass it to `new CodeHighlighting($highlighter, ...)`, as above. If you call `grammar()`, `theme()`, `alias()` or `injection()` and don't use the result, nothing happens.

An injection grammar is the VS Code kind, with an `injectionSelector` and `patterns`. Here's how it behaves:

- It's merged into each grammar listed in `into`. You name those grammars by scope.
- It applies when one of those grammars is the block's language. It doesn't apply where that grammar is only embedded inside another.
- The host grammars have to be registered first. In the config, `grammars` is read before `injections`. Bundled grammars are already there.

A registered grammar can be embedded in another by its scope name.

A path that doesn't exist, or a file that isn't a valid grammar or theme, throws when the highlighter is built. In Laravel, the message names the config key, such as `quoin.code.grammars.demo`.

### In markup

`Markup::html()` and `<x-doc::markup>` turn `<pre><code class="language-php">` into a code block. The block uses the document's defaults for the theme, the variant and the registered grammars. `lang-php` works too, and so does putting the class on the `pre`.

Tags inside the code are dropped and their text is kept. `<br>` becomes a newline. For any tag other than `span`, `code` and `br`, you get an approximated note.

If you'd like these to stay plain `pre` blocks, turn the conversion off with `new MarkupOptions(code: false)` in PHP, or `'markup' => ['highlight' => false]` in Laravel.

In plain PHP, you set the defaults for these blocks with `new MarkupOptions(code: new CodeHighlighting(theme: 'github-dark', variant: 'strip'))`.

### Word and HTML

In Word, the default look is written as shaded, bordered paragraphs, and `strip` and `caption` are written as tables. In HTML, a code block is a `<pre><code>` with colored spans. When there's a language, the `<code>` gets `class="language-php"`.

Word can't round corners. So the `radius` of the default look is reported as dropped. `strip` has a radius too, and `caption` has none. A strict Word export throws for it unless you set `radius: 0` on the block. The label's weight of 600 is reported as approximated, which strict export allows.

## Inline formatting

Inside a line of text you can use a handful of inline tags. They work in the text tags in Blade and in `Text::markup()` in PHP. The tags are `<b>`, `<i>`, `<u>`, `<s>`, `<mark>`, `<span>` with style attributes, `<a href>`, `<br>`, `<code>` and `<badge>`. Any other tag throws an error.

::: code-tabs#style
@tab Blade
```blade
<x-doc::text>
  Plain, <b>bold</b>, <i>italic</i>, <span color="indigo-600">colored</span> and a <mark>highlighted</mark> word.
</x-doc::text>
```
@tab PHP
```php
use Quoin\{Document, Page, Text};

$document = Document::make(Page::letter()->body(
    Text::markup('Plain, <b>bold</b>, <i>italic</i>, <span color="indigo-600">colored</span> and a <mark>highlighted</mark> word.'),
));
```
:::

`<mark>` gives its text a `yellow-200` background. `<code>` sets its text in the monospace font with the `code` style. In PHP, `Span::code($text)` does the same for literal text, without markup.

If a span's style has horizontal padding or a border, the span is drawn as a small box in the line, with its background and border around the padded text. A `code` style that you've given padding in your theme is one example.

`<badge>` draws a small pill in the line. It takes two attributes:

- `tone` is `neutral`, `note`, `tip`, `warning`, `danger` or a tone you define. `type` still works as an alias of `tone`.
- `variant` picks a variant of the badge style.

A badge's label is plain text, with no tags inside. In PHP, `Span::badge($text, $tone, $variant)` builds one without markup. See [Inline badges](./decorators.md#inline-badges).

In PHP you can also build the runs yourself:

```php
use Quoin\{Document, Page, Span, Text};
use Quoin\Style\Style;

$document = Document::make(Page::letter()->body(
    Text::spans(
        Span::text('Built from '),
        Span::text('spans', new Style(fontWeight: 700)),
        Span::break(),
        Span::text('after a line break, with '),
        Span::link('a link', 'https://example.com'),
    ),
));
```

`Span::link($text, $href, $style)` takes the same addresses as `<a href>`, which are `http`, `https`, `mailto`, `tel` and `#fragment`. Any other address throws `InvalidArgument`.

Build spans with the static methods, not with `new Span()`. The constructor is internal and may change.

This page is about text you write in your own templates. If you have HTML from a rich text editor, or plain text from a form, see [Rich text](./rich-text.md).

## Lists

`ListNode::ordered()` and `ListNode::unordered()` take a list of items. If you pass a string or another component, it's wrapped in a list item for you. An item can hold any content, including another list.

::: code-tabs#style
@tab Blade
```blade
<x-doc::ol start="3" marker="upper-alpha">
  <x-doc::li>
    Plan
    <x-doc::ul><x-doc::li>Scope</x-doc::li><x-doc::li>Budget</x-doc::li></x-doc::ul>
  </x-doc::li>
  <x-doc::li>Build</x-doc::li>
  <x-doc::li value="10">Ship</x-doc::li>
</x-doc::ol>
```
@tab PHP
```php
use Quoin\{Document, ListItem, ListNode, Page};
use Quoin\Style\ListMarker;

$document = Document::make(Page::letter()->body(
    ListNode::ordered(
        ListItem::make('Plan', ListNode::unordered('Scope', 'Budget')),
        'Build',
        ListItem::make('Ship')->withValue(10),
    )->start(3)->marker(ListMarker::UpperAlpha),
));
```
:::

If you don't pick a marker, it changes with the nesting depth. Numbered lists go `1.`, `a.`, `i.` and bulleted lists go `•`, `◦`, `▪`. Markers are right-aligned, so `9.` and `10.` line up.

These are the markers you can pick:

| Marker | Looks like |
|---|---|
| `decimal`, `lower-alpha`, `upper-alpha`, `lower-roman`, `upper-roman` | `1.` `a.` `A.` `i.` `I.` |
| `disc`, `circle`, `square` | `•` `◦` `▪` |
| `none` | There's no marker, but the indent stays. |

A long list item can split across pages, and its marker always stays with the first line.

A top-level list has the theme's paragraph spacing after it. There are a few cases where it doesn't add that spacing:

- The last item already ends with it, for example because it ends in a paragraph. The list doesn't get the spacing twice.
- The list is nested inside another list.
- The list is the last thing in a table cell, or in a box with padding, a border or a background. The box's own edge follows the list there.

A list with a margin set keeps the spacing that margin gives it.

In Word export, lists are real Word lists. Press Enter in Word and the list continues. Renumbering works, and so do the bullet and number buttons. The one exception is a list with marker `none`, which stays as indented paragraphs.

A few things look or behave differently in Word:

- Word draws the markers its own way, left-aligned. In the PDF they're right-aligned.
- A very wide label, such as `VIII.` or `100.` and beyond, pushes the item's text to the next tab stop.
- Alphabetic numbering past `z` follows Word: `aa`, `bb`, and so on.
- Nested lists sit one level deeper. Extra blocks in an item, such as paragraphs and tables, stay indented under it.

Item values need a little care:

- A value on the first item is the list's start number.
- An item whose number breaks the sequence partway through a numbered list (`ListItem::withValue()` or `<li value>`) starts a new Word list from that item on. This is reported as approximated.
- Bulleted lists ignore these values.
- Word can't show a number below 1, or a roman numeral above 3999. A list with numbers like that keeps typed markers instead, and this is also reported as approximated.
