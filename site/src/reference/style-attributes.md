# Style attributes

Every tag marked **Style** in the [tag reference](./blade-tags.md) accepts these attributes. Most of them have a PHP method of the same name, which takes typed values like `width(mm(70))` or `background('slate-50')`. Four are named differently in PHP:

| Attribute | In PHP |
|---|---|
| `font-size` | `size()` |
| `font` | `font()` on a component, and the `fontFamily:` argument of `Style::make()`. |
| `border-style` | The `style` argument of `border()`. |
| `align-items` | `align()` |

A bad value, such as a negative width or an `opacity` of 2, throws `InvalidValue`. The error names the attribute and says what it accepts. An attribute bound to `null` (`:width="$maybeNull"`) is the same as leaving it off. An array or object throws.

The tables below use three kinds of value:

- **Lengths** can be `pt`, `mm`, `cm`, `in` or `px`. They can also be relative to the element, with `em` for its font size and `lh` for its line height.
- **Colors** are Tailwind palette names like `slate-500`, hex codes, or `rgb()` and `rgba()`. `accent-1` to `accent-6` are [accent colors](/guide/powerpoint-export.md#colors) that a PowerPoint template can replace.
- **Booleans** can be written on their own (`bold`) or as `true`, `1`, `false` or `0`.

## Box

| Attribute | Example | Accepts |
|---|---|---|
| `width`, `height`, `basis` | `width="70mm"` | A length, a percentage or `auto`. |
| `min-width`, `max-width`, `min-height`, `max-height` | `max-width="80%"` | A length or a percentage. |
| `padding`, `margin`, `border-width` | `margin="6pt 0 0 0"` | One to four lengths, in the order top, right, bottom, left. |
| `border-color`, `background` | `background="slate-50"` | A color. |
| `border-style` | `border-style="dashed"` | `solid` or `dashed`. |
| `radius` | `radius="8pt"` | A length. |
| `opacity` | `opacity="0.5"` | A number from 0 to 1. |

## Flex

| Attribute | Example | Accepts |
|---|---|---|
| `direction` | `direction="column"` | `row` or `column`. |
| `gap` | `gap="8pt"` | A length. |
| `justify` | `justify="space-between"` | `start`, `end`, `center`, `space-between`, `space-around` or `space-evenly`. |
| `align-items`, `align-self` | `align-items="center"` | `start`, `end`, `center` or `stretch`. |
| `grow`, `shrink` | `grow="1"` | A number, 0 or more. |
| `wrap` | `wrap` | A boolean. |

## Text

| Attribute | Example | Accepts |
|---|---|---|
| `font` | `font="Merriweather"` | A family name. |
| `font-size` | `font-size="9pt"` | A length above 0. |
| `weight` | `weight="600"` | An integer from 1 to 1000. |
| `bold`, `italic`, `underline`, `strike` | `bold` | A boolean. |
| `color` | `color="slate-600"` | A color. |
| `line-height` | `line-height="1.4"` | A multiple of the font size, above 0. |
| `letter-spacing` | `letter-spacing="0.6pt"` | A length. |
| `text-align` | `text-align="right"` | `left`, `right`, `center` or `justify`. |
| `white-space` | `white-space="pre-wrap"` | `normal` (the default) or `pre-wrap`, which keeps spaces, tabs and line breaks. The children inherit it. |

## Pagination

| Attribute | Example | Accepts |
|---|---|---|
| `keep-together` | `keep-together` | A boolean. It moves the block to the next page whole instead of splitting it. |
| `keep-with-next` | `keep-with-next` | A boolean. It keeps the block on the same page as the next one. |
| `break-before`, `break-after` | `break-before` | A boolean. It starts a new page. |
| `min-lines` | `min-lines="2"` | An integer, 1 or more. It's the fewest lines of a paragraph that can sit on each side of a page break. |

## Bookmarks

| Attribute | Example | Accepts |
|---|---|---|
| `bookmark` | `bookmark="Summary"` | A title for the PDF's bookmarks panel. Headings get one automatically, and `:bookmark="false"` removes it. |
| `bookmark-level` | `bookmark-level="2"` | An integer, 1 or more. It says how deeply the bookmark is nested. |
| `toc` | `toc="false"` | A boolean. `false` leaves a heading out of every [table of contents](/guide/pages.md#tables-of-contents). The heading keeps its bookmark. |
