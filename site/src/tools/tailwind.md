---
sidebar: false
---

# From Tailwind

If you already have a page styled with Tailwind, you don't have to rewrite it by hand. Paste the HTML or the Blade view below and you get a first draft in document tags. The converter runs in your browser, and nothing is sent anywhere.

<ClientOnly>
  <TailwindTranslator />
</ClientOnly>

## What carries over

- **Boxes.** `flex` becomes `<x-doc::row>`. `flex-col` and plain block elements become `<x-doc::column>`. An element that holds only text becomes `<x-doc::text>`. `p`, `h1` to `h4`, lists, tables, images and links map to the matching tags.
- **Spacing and sizes.** These come from Tailwind's scale, where one step is 4px (3pt). Fractions like `w-1/2` become percentages, and arbitrary values like `p-[13px]` are kept.
- **Colors.** These carry over by name. The whole Tailwind palette is known, so `bg-slate-50` stays `slate-50`.
- **Text.** Sizes, weights, italic, underline, line-through, leading, tracking and alignment all carry over.
- **Borders and corners.** Widths, sides, colors, `border-dashed` and `rounded` carry over. A border with no color class gets `gray-200`, which is Tailwind 3's default.
- **Printing.** `break-inside-avoid` becomes `keep-together`. `break-before-page` and `break-after-page` start new pages. `print:` classes are applied on top of the others. An element that is `hidden` (or `print:hidden`) is removed.
- **Blade.** Echoes, comments and `@` directives stay where they were. Other components (`<x-…>`) are kept. If you've already written some `x-doc` tags, the classes on them become attributes.

## What doesn't

Anything that only makes sense on a screen is left out. Each class that's left out is listed in a `{{-- not translated --}}` comment above the tag, so you can see what was skipped. That covers:

- Breakpoints (`md:`) and states (`hover:`).
- `grid`, shadows and rings.
- `mx-auto`, negative margins and `rounded-full`.
- Color opacity (`bg-red-500/50`).
- Layout classes on tags that can't use them, like `gap-4` on a table cell.

Two more things to know:

- **Links.** Only absolute links are followed. A relative `href="/about"` keeps its text and loses the link. A Blade echo such as `href="{{ route('about') }}"` is kept.
- **Line height.** Tailwind's text sizes also set a line height. The converter keeps the theme's line height unless you add a `leading-` class.

The result can also be a little roomier than the web page. Tailwind resets the margins of paragraphs and headings to zero, but the `p` and heading presets keep theirs.
