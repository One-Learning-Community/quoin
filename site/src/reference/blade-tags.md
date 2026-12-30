# Blade tags

This page lists every tag, the attributes that belong to it, and what it does. A tag marked **Style** also takes every [style attribute](./style-attributes.md), plus `style="name"` for a named style. If you give a tag an attribute it doesn't support, it throws `UnknownAttribute`, with a suggestion if there's a close match.

## Structure

| Tag | Own attributes | Notes |
|---|---|---|
| `<x-doc::document>` | `title`, `author`, `subject`, `keywords`, `lang`, `theme` | The root. It holds `<x-doc::page>` tags, and content with no page gets an implicit one. `:theme` overrides the theme for this document. See [Changing the theme for one document or page](/guide/styles.md#changing-the-theme-for-one-document-or-page). No style. |
| `<x-doc::page>` | `size`, `orientation`, `margin`, `header-gap`, `footer-gap`, `mirror`, `template` or `template-data`, `template-page`, `template-password`, `theme`, `slide-layout`, `fit-content`, `min-text` | `size` is a paper name or `"<width> <height>"`. `orientation` is `portrait` or `landscape`. `template` draws a page of a PDF behind the page and sizes the page from it, so you can't use it with `size` or `orientation`. `mirror` is a boolean attribute that mirrors the left and right margins on even pages. The slots are `header`, `footer`, `first-header`, `first-footer`, `even-header`, `even-footer`, `background`, `overlay`, and `notes`. `notes` holds [speaker notes](/guide/powerpoint-export.md#speaker-notes), and `slide-layout` names a layout in a [PowerPoint template](/guide/powerpoint-export.md#your-own-template); both are for PowerPoint only. `fit-content` keeps the content on [one page](/guide/pages.md#fitting-content-on-one-page): alone, or with the smallest scale (`fit-content="0.6"`). `min-text` sets the smallest text size for it. An empty `first-` or `even-` slot means nothing on that page. Slot names also accept camelCase (`<x-slot:firstHeader>`). If you give both spellings, the later one wins. `:theme` overrides the theme for this page and for its headers, footers, background and overlay. See [Changing the theme for one document or page](/guide/styles.md#changing-the-theme-for-one-document-or-page). No style. |
| `<x-doc::place>` | `x`, `y`, `anchor`, `width` | Only in the `overlay` slot. `x`, `y` and `width` are lengths or percentages of the page. `anchor` is `top-left` (the default), `top`, `top-right`, `left`, `center`, `right`, `bottom-left`, `bottom` or `bottom-right`. `top-center`, `bottom-center`, `center-left` and `center-right` work too. No style. |
| `<x-doc::page-break>` | none | Starts a new page. It also works in a column of a row and in a table cell. See [Controlling page breaks](/guide/pages.md#controlling-page-breaks). |
| `<x-doc::toc>` | `levels`, `title`, `leaders` | Style. A [table of contents](/guide/pages.md#tables-of-contents). `levels` is `"2"` or a range like `"1-3"`. Levels run from 1 to 4, and the default is `1-2`. `title` is a line above the list. `leaders` draws dot leaders and is on by default. `:leaders="false"` or `leaders="false"` turns them off. No content. |
| `<x-doc::page-number>` | `format`, `align`, `size` | Style. `format` uses `{page}` and `{total}`. No content. |

## Layout

| Tag | Own attributes | Notes |
|---|---|---|
| `<x-doc::view>` | `align`, `fit-content`, `min-text` | Style. A generic box. `fit-content` shrinks what's in it to fit its `height` or `max-height`, and `min-text` sets the smallest text size. See [Fitting one text or one box](/guide/pages.md#fitting-one-text-or-one-box). |
| `<x-doc::row>` | `align`, `fit-content`, `min-text` | Style. Its children sit side by side. `fit-content` shrinks what's in it to fit its `height` or `max-height`, and `min-text` sets the smallest text size. See [Fitting one text or one box](/guide/pages.md#fitting-one-text-or-one-box). |
| `<x-doc::column>` | `align`, `fit-content`, `min-text` | Style. Its children run top to bottom. `fit-content` shrinks what's in it to fit its `height` or `max-height`, and `min-text` sets the smallest text size. See [Fitting one text or one box](/guide/pages.md#fitting-one-text-or-one-box). |
| `<x-doc::spacer>` | `gap`, `size` | With `gap` it's a fixed gap. `size` is an alias, and giving both is an error. Without either it's a flexible gap, and its `grow` defaults to 1. It accepts `grow` and `style` (a named style) and nothing else. |
| `<x-doc::column-flow>` | `columns`, `widths`, `column-gap`, `rule` | Style. Text set in [columns](/guide/layout.md#column-flow), like Word's. `columns` is 1 to 45, and the default is 2. `widths="2 1"` sets unequal columns as ratios. `column-gap` is one length, or one per gap, and the default is 36pt. `rule` draws a line in each gap. Write it bare, or as `rule="1pt slate-400"`. `gap` spaces the children, as on any box. It takes no border, background, padding or size, so wrap it in a `view` for those. It can't go inside a table cell, a row, another flow, or a header, footer, background or overlay. |
| `<x-doc::column-break>` | none | Sends what follows to the next column. In the last column, it sends it to the next page. Only inside a `column-flow`. |

On boxes, `align` is short for `align-items`.

## Text

| Tag | Own attributes | Notes |
|---|---|---|
| `<x-doc::text>` | `align`, `size`, `heading`, `fit-content`, `lines`, `min-text` | Style. It takes inline markup: `<b>`, `<i>`, `<u>`, `<s>`, `<mark>`, `<code>`, `<span>`, `<a href>`, `<br>` and `<badge tone variant>`. `heading` (1 to 4) sets the heading level that the document outline and a tagged PDF use. The look stays the same: `<x-doc::h3 heading="2">`. `fit-content` shrinks the text to fit on one line, or on as many as `lines` says, and `min-text` sets the smallest text size. See [Fitting one text or one box](/guide/pages.md#fitting-one-text-or-one-box). |
| `<x-doc::p>` | `align`, `size`, `heading`, `fit-content`, `lines`, `min-text` | Style. The paragraph preset. `heading` (1 to 4) sets the heading level that the document outline and a tagged PDF use. The look stays the same: `<x-doc::h3 heading="2">`. `fit-content` shrinks the text to fit on one line, or on as many as `lines` says, and `min-text` sets the smallest text size. See [Fitting one text or one box](/guide/pages.md#fitting-one-text-or-one-box). |
| `<x-doc::h1>` to `<x-doc::h4>` | `align`, `size`, `heading`, `fit-content`, `lines`, `min-text` | Style. The heading presets. `heading` (1 to 4) sets the heading level that the document outline and a tagged PDF use. The look stays the same: `<x-doc::h3 heading="2">`. `fit-content` shrinks the text to fit on one line, or on as many as `lines` says, and `min-text` sets the smallest text size. See [Fitting one text or one box](/guide/pages.md#fitting-one-text-or-one-box). |
| `<x-doc::markup>` | `html` or `text`, `styles`, `blank-paragraphs`, `images`, `toc` | Converts stored HTML or plain text, or plain HTML written in the slot. Use one of the three. A number passed to `html` or `text` is taken as its string. `styles` and `blank-paragraphs` override the config for this tag, and have no effect with `text`. Tags from this package in the slot are an error, but components that render HTML are fine. `images` is an `ImageResolver` class name to use for this tag instead of `quoin.markup.images`. It can also be `none` (lower case only), which shows each image's alt text. `toc="false"` keeps every heading it converts out of tables of contents. It takes no style attributes. See [Rich text](/guide/rich-text.md). |
| `<x-doc::link>` | `href` | Style. `href` is required. |
| `<x-doc::pre>` | `language`, `theme`, `label`, `variant` | Style. A preformatted block in the `pre` style. With `language` it's a code block. The notes below this table cover code blocks and how the content is read. |
| `<x-doc::code>` | none | Style, applied to the span. Inline code in the `code` style, for use inside `<x-doc::text>`, `<x-doc::p>` and the other text tags. The content is literal text. In PHP, use `Span::code($text)` or `Text::code($text)`. |

On text tags, `align` is `text-align` and `size` is `font-size`.

`<x-doc::pre>` has more to it than fits in a cell:

- **Code blocks.** With `language` it's a [code block](/guide/text.md#code-blocks). The code is colored by a TextMate `theme`, and the default is `quoin-light`. It has a `label`, which defaults to the language's name in capitals, and `false` hides it. It also has a `variant`. `strip` puts the label in a header bar. `caption` puts the label above the box, with a rule on the left. `theme`, `label` and `variant` need a `language`. Highlighting needs `phiki/phiki`.
- **The content is literal.** Tags aren't parsed and entities are decoded, so `{{ $code }}` comes out exactly as the variable's value. Components inside are an error.
- **Indentation.** The first and last blank lines are dropped, and the common leading indentation is removed. The first line's indentation counts too. So put `{{ $code }}` right after the opening tag, or at the same indentation as the rest of the block.
- **A literal tag in a PHP string.** The tag is found by a compile step that runs on every Blade view in the app. If an ordinary (non-document) view has a PHP string holding a literal `<x-doc::pre>` tag, that string gets an invisible U+E000 character after it.
- **Wrapping it in your own component.** If you write `<x-doc::pre>{{ $slot }}</x-doc::pre>` in a component, Blade trims the outer slot before the pre sees it. The first line loses its indentation and later lines keep theirs. Give the slot content that starts at the left edge, or that has an unindented first line.

## Lists

| Tag | Own attributes | Notes |
|---|---|---|
| `<x-doc::ol>` | `start`, `marker` | Style. A numbered list of `<x-doc::li>`. |
| `<x-doc::ul>` | `marker` | Style. A bulleted list of `<x-doc::li>`. |
| `<x-doc::li>` | `value` | Style. Holds any block content, nested lists included. |

`marker` is `decimal`, `lower-alpha`, `upper-alpha`, `lower-roman`, `upper-roman`, `disc`, `circle`, `square` or `none`.

## Tables

| Tag | Own attributes | Notes |
|---|---|---|
| `<x-doc::table>` | `columns`, `repeat-header` | Style. An optional `<x-doc::thead>` comes first, then the `<x-doc::tr>` rows. |
| `<x-doc::thead>` | none | Holds the cells for one header row, or `<x-doc::tr>` rows for several. Any attribute is an error. |
| `<x-doc::tr>` | none | Style. Holds `<x-doc::td>` and `<x-doc::th>`. |
| `<x-doc::td>`, `<x-doc::th>` | `colspan`, `rowspan`, `align` | Style. `th` is a bold header cell. |

## Media and embedding

| Tag | Own attributes | Notes |
|---|---|---|
| `<x-doc::image>` | `src` or `data`, `fit`, `alt` | Style. `fit` is `contain`, `cover` or `fill`. `alt` is the alternative text. `alt=""` marks the image decorative, and leaving `alt` out warns in a tagged PDF. A relative `src` stays inside `quoin.image_path`. |
| `<x-doc::pdf-page>` | `src` or `data`, `page`, `password` | Style. A page of an existing PDF, sized like an image. A relative `src` stays inside `quoin.image_path`. It's left out of HTML and Word exports. |
| `<x-doc::svg>` | `src` or `data`, or SVG markup inside the tag, `alt` | Style. Sized like an image. `alt` replaces the SVG's `<title>` as its alternative text. `alt=""` marks it decorative. An SVG with no `alt` and no `<title>` warns in a tagged PDF. A relative `src` stays inside `quoin.image_path`. |
| `<x-doc::qr-code>` | `value`, `level`, `quiet-zone`, `shape`, `eyes`, `eye-color`, `gradient`, `gradient-type`, `alt` | Style. `alt` is the alternative text, and it's `QR code: <value>` by default. `alt=""` marks the code decorative. `level` is `L`, `M`, `Q` or `H`. The code is square, so size it with `width`. `shape` is `square`, `rounded` or `dots`, and the last two raise `level` to at least `Q`. `eyes` is `square`, `dot` or `pointy`. `gradient` is two colors. Styling needs `bacon/bacon-qr-code`. See [Styled QR codes](/guide/images-and-links.md#styled-qr-codes). No content. |
| `<x-doc::equation>` | `math` or `tex`, `alt` | Style. A block equation. `math` is a string or a node built with `Phactorial\Math`. `alt` is the formula's alternative text in a tagged PDF. Without it the formula's linear text is used, and `alt=""` marks it decorative. No content. Inside a text tag it's an error, so use `<x-doc::math>` there. See [Equations](/guide/equations.md). |
| `<x-doc::math>` | `math` or `tex`, `alt` | Inside a text tag it's an inline equation (`Span::math()`), with no style attributes. Anywhere else it's a block equation, like `<x-doc::equation>`. No content. It can't sit inside a raw inline HTML tag (`<b>`, `<a>`). That throws. |
| `<x-doc::node>` | `node` | Embeds a `Node` or `Component` built in PHP. Anything else throws `InvalidValue`. It takes no style attributes. |

## Decorators

| Tag | Own attributes | Notes |
|---|---|---|
| `<x-doc::card>` | `title`, `heading`, `variant` | Style. `title` also works as a slot. `heading` (1 to 4) makes the title a heading. See [Titles as headings](/guide/decorators.md#titles-as-headings). |
| `<x-doc::callout>` | `tone`, `title`, `variant` | Style. `tone` is `note`, `tip`, `warning`, `danger`, or a tone you define. `type` is an alias, and giving both is an error. |
| `<x-doc::blockquote>` | `cite`, `variant` | Style. `cite` also works as a slot. |
| `<x-doc::section>` | `title`, `number`, `rule`, `heading`, `variant` | Style. `title` also works as a slot. `heading` (1 to 4) makes the title a heading. See [Titles as headings](/guide/decorators.md#titles-as-headings). |
| `<x-doc::field>` | `label`, `placeholder`, `lines`, `variant` | Style. `label` also works as a slot. `lines` is a positive integer. |
| `<x-doc::choices>` | `type`, `emphasize-selected`, `selected-text`, `unselected-text`, `variant` | Style. `type` is `checkbox` or `radio`. `selected-text` and `unselected-text` are the marker's alternative text in tagged PDFs. They default to the `quoin::choices` translations. Holds only `<x-doc::choice>`. |
| `<x-doc::choice>` | `selected` | Valid only inside `<x-doc::choices>`. No style. |
| `<x-doc::key-value>` | `label-width`, `variant` | Style. `label-width` is a length or percentage. Holds only `<x-doc::kv>`. |
| `<x-doc::kv>` | `label`, `total` | A label is required, as an attribute or a slot. `total` (a boolean) marks an emphasized row, and is only allowed inside `<x-doc::totals>`. No style. |
| `<x-doc::totals>` | `variant` | Style. Holds only `<x-doc::kv>` rows, with labels on the left and amounts right-aligned. By default it's 45% wide and sits at the right. |
| `<x-doc::stat>` | `label`, `note`, `variant` | Style. The content is the value, and it takes inline tags. `label` and `note` also work as slots. |
| `<x-doc::signature>` | `name`, `role`, `date`, `variant` | Style. The content sits on the line. It can be an image, a typed name, or nothing. `name`, `role` and `date` also work as slots. |
| `<x-doc::badge>` | `tone`, `variant` | Style. `tone` is `neutral`, `note`, `tip`, `warning`, `danger`, or a tone you define. `type` is an alias, and giving both is an error. Inside a text tag it's an inline badge. See [Inline badges](/guide/decorators.md#inline-badges). |

With `variant`, a decorator also applies `<name>.<variant>` for each part it styles. See [Decorators](/guide/decorators.md).
