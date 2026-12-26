# Decorator styles

Each decorator gets its look from a few named styles. This page lists those names and what each one is set to by default. Every theme has them, even one you build from scratch. To change one, define a style with the same name in `config/quoin.php` or with `Theme::withStyle()`. See [Restyling](/guide/decorators.md#restyling) for an example.

In the table, colors are Tailwind palette names. A name like `-500` means that shade of the tone's color.

| Styles | Defaults |
|---|---|
| `card`, `card.title`, `card.body` | The card has a 1pt `slate-300` border and a 4pt radius. The title is a bold `slate-100` strip with 3pt corners. The body has 10pt padding. |
| `callout`, `callout.<tone>`, `callout.title`, `callout.title.<tone>` | A 3pt rule on the left and a tinted box. The color is `sky`, `emerald`, `amber` or `red` for `note`, `tip`, `warning` and `danger`. The rule is in `-500` and the box in `-50`. The title is bold, in `-800`. |
| `blockquote`, `blockquote.cite` | A 3pt `slate-300` rule on the left, with the text in italic `slate-700`. The cite is upright, at `0.9em` in `slate-500`. |
| `section`, `section.heading`, `section.number`, `section.title`, `section.rule`, `section.body` | A 6pt gap. The title is bold. The number is bold `slate-500` and 18pt wide. The rule is 0.75pt `slate-200`. The heading is always a row, so a `direction` in the `section.heading` style has no effect. |
| `field`, `field.label`, `field.placeholder` | The field has a 1pt `slate-300` border and a 3pt radius. The label is `0.9em` in `slate-600`. The placeholder is italic `slate-400`. |
| `choice`, `choice.option`, `choice.marker`, `choice.marker.radio`, `choice.marker.selected`, `choice.mark`, `choice.mark.radio`, `choice.label.selected` | The marker is `0.75em` with a 1pt `slate-400` border, and it's round for radio. A selected option has a `slate-800` border, a `0.42em` inner mark and a bold label. There's 6pt between the marker and the label. |
| `key-value`, `key-value.label`, `key-value.value` | No borders. Labels are in `slate-600`. |
| `pre`, `code` | Monospace (the theme's mono family) at `0.9em` on a `slate-100` background. `pre` also keeps spaces, tabs and line breaks (`white-space: pre-wrap`), with 6pt 8pt padding and a 6pt bottom margin. `code` is inline, with no padding. |
| `code-block`, `code-block.code`, `code-block.label`, `code-block.bar` | The box (`<x-doc::pre language>`) has a 0.5pt border, a 3pt radius, 6pt 8pt padding and a 6pt bottom margin. The code is monospace at `0.9em` with `pre-wrap`. The label is `0.7em`, semibold and right-aligned. The bar (`strip` only) has a bottom border. Colors aren't built in. They come from the code theme, and only the block's own style (`->background()` in PHP, `background="…"` on the tag) overrides them. Named styles only set geometry. To recolor every block, pick or write a theme. |
| `code-block.strip`, `code-block.code.strip`, `code-block.bar.strip`, `code-block.label.strip`, `code-block.caption`, `code-block.label.caption`, `code-block.code.caption` | The `strip` and `caption` looks, applied after the plain name. `strip` moves the padding from the box to the code and puts the label on the left. `caption` drops the border, radius and padding of the box and gives the code a 2pt rule on the left. The block itself puts the label above the box, so `code-block.label.caption` only sets the label's alignment and margin. These are built in, unlike other variants. |
| `toc`, `toc.title`, `toc.entry`, `toc.level-1`, `toc.level-2`, `toc.level-3`, `toc.level-4` | The [table of contents](/guide/pages.md#tables-of-contents). It isn't a decorator, but it's styled the same way. `toc` is the block, with a 12pt bottom margin. `toc.title` is 14pt bold with an 8pt bottom margin. `toc.entry` is every entry, with a 3pt bottom margin. `toc.level-1` is bold with 6pt above. `toc.level-2`, `-3` and `-4` indent by 12pt, 24pt and 36pt. |
| `markup.table`, `markup.th`, `markup.td`, `markup.hr` | The tables and rules in [converted rich text](/guide/rich-text.md). A table gets a 0.75pt `slate-300` rule on its top and left, and each cell gets one on its right and bottom. That way the grid has no doubled lines. A header cell (`th`) has a `slate-50` background. A rule (`hr`) is a 0.75pt `slate-300` line with 6pt above and below. |
| `equation` | A displayed equation (`Equation::make()`, `<x-doc::equation>`). It has a 6pt bottom margin, like a paragraph. |
| `badge`, `badge.<tone>` | A bold pill at `0.9em`. The color is `slate`, `sky`, `emerald`, `amber` or `red` for `neutral`, `note`, `tip`, `warning` and `danger`. The background is in `-100` and the text in `-800`. Each tone also sets a `-300` border color, which only shows when a border is drawn (the `outline` variant). |
| `stat`, `stat.label`, `stat.value`, `stat.note` | A `slate-50` panel with 6pt corners and 10pt 12pt padding. The label is `0.75em`, bold `slate-500`. The value is `1.8em`, bold `slate-900`. The note is `0.8em` in `slate-600`. |
| `totals`, `totals.label`, `totals.value`, `totals.total-label`, `totals.total-value` | The block is 45% wide, aligned to the end of its container, and doesn't shrink (`shrink: 0`). So when it sits in a row beside a paragraph that grows, the paragraph gives way. Labels are in `slate-600` and values are right-aligned. There's 2pt above and below each row, and 12pt between the columns. A total row has a bold `slate-900` `1.1em` label and value, with a 1pt `slate-300` rule above and 4pt over the text. |
| `signature`, `signature.line`, `signature.name`, `signature.role`, `signature.date` | The block is 216pt (3in) wide and kept together. The line is at least 30pt high, with a 0.75pt `slate-700` rule along its bottom, and its content rests on the rule. The name is bold and sits 4pt below the line. The role and date are `0.85em` in `slate-600`. |
| `field.line`, `badge.outline`, `card.flat`, `card.title.flat`, `section.large`, `section.title.large`, `section.number.large` | The built-in variants. `field.line` keeps only a 1pt `slate-400` bottom rule, with no radius and 2pt 0 padding. `badge.outline` has no fill and a 0.75pt border in the tone's color. `card.flat` drops the border for a `slate-50` panel, and its title strip loses its rule. `section.large` sets the title and number at `1.35em`, with an 8pt gap and 10pt below. |

If you set `pre` or `code` in your theme, you replace the whole built-in style. For example, a `pre` that sets only `font-family` loses `white-space: pre-wrap`, its padding and its background. If you just want a different font, set `mono_family` instead. If you do override `pre`, include `white-space: pre-wrap`.

## How the names combine

A decorator with a tone applies two styles, one after the other. A `warning` callout applies `callout` and then `callout.warning`. Its title applies `callout.title` and then `callout.title.warning`. Where the two overlap, the later style wins. The base style sets the shape and the tone style sets the colors, so you can replace either one on its own.

Badges work the same way (`badge`, then `badge.<tone>`), and so do selected checkboxes (`choice.marker`, then `choice.marker.selected`).

## Variants

A variant adds one more style after each name a decorator applies. With `variant="large"` (`->variant('large')` in PHP), every name above is followed by the same name with `.large` added, such as `section.title.large` or `callout.title.large`, if your theme defines it.

The styles apply in this order: the built-in name, the tone, the variant, then your own `style=""`.

Tone names (`badge.<tone>`, `callout.<tone>`, `callout.title.<tone>`) don't take variant suffixes. Variants follow the part names that have no tone in them.

Variant styles mostly aren't built in. The exceptions are the code block's `strip` and `caption`, and the four in the table above. See [Variants](/guide/decorators.md#variants).
