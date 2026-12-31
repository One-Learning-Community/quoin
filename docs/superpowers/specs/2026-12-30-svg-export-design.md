# SVG export for page previews

Status: approved 2026-12-30, with the Laravel helper added. Spike: local branch `spike/svg-preview` (throwaway).

## Why

An application wants to show a document in the browser exactly as its PDF will look, without a PDF viewer. HTML export
can't do that, because the browser lays the text out again. An SVG drawn from the PDF's own page layout can.

## Goals

- One SVG per page that matches the PDF in line breaks, page breaks, positions and colors.
- Plain PHP. Each SVG is one self-contained file with no scripts, web fonts or outside files.
- Safe to put inline in a page, several at a time, or in an `<img>`.

## Not goals

- Selectable or searchable text. Text is drawn as shapes.
- PNG output. Rasterize the PDF for that: `rsvg-convert` blurs SVGs embedded in these pages.
- Previewing what Word or PowerPoint will show. They lay text out themselves.
- Editing the SVG afterwards.

## Approaches

1. **SVG with text as outlines (picked).** Pure PHP, sharp at any zoom, and nothing on the viewer's side can change the
   text. It needs a writer of our own, and can't show placed PDF pages.
2. **The PDF in PDF.js.** Nothing to build, and it shows the real file. It needs a JavaScript viewer in the page.
3. **PNG from the PDF.** Small to build, but it needs a program on the server and has a fixed resolution.

SVG with real `<text>` was dropped: viewers may ignore embedded fonts, and then the text no longer matches.

For a placed PDF page, converting it with an outside program (to SVG or to a picture) was considered. Leaving it out, as
Word export does, was picked.

## What the spike showed

- 17 of 18 pages differed from the PDF in 0 to 0.35% of pixels in Chrome. The other page has a placed PDF page.
- A chart with text, gradients and dashes differed in 0.02% of pixels at four times the size.
- 12 to 129 KB a page (5 to 37 KB gzipped), written in 2 to 10 ms a document after layout.
- 20 dense pages, inline or as images, showed in about 0.3 s.

Not tested: Safari, Firefox, right-to-left text.

## Design

**API.** `Document::toSvg(?SvgOptions $options = null): SvgPages`. `SvgPages` is countable and iterable, and holds one
`Output` (`image/svg+xml`, `svg`) per page, in order. `SvgOptions` takes the shared options (theme, fonts, warnings,
strict) and the overflow mode. The existing `Exporter` contract returns one file, so SVG doesn't implement it.

**Layout.** The part of `PdfExporter` that goes from a document to painted pages moves into a shared internal class. Both
exporters call it, so they can't drift apart. PDF output must not change by a byte.

**Text.** Glyph ids, widths, kerning and ligatures come from the php-pdf font the PDF uses. As in the PDF, letter-spaced
text isn't kerned. Each glyph's outline is stored once per page and reused.

**Outlines.** php-pdf already parses TrueType glyphs, simple and composite, in public classes. A small class in
`Backend/PhpPdf` turns their points into paths. A trial version gave the same shapes as Phactorial for all 28,027 glyphs
in the nine bundled fonts. Phactorial doesn't change: reading ordinary fonts isn't its job. A CFF math font (`.otf`)
keeps using Phactorial's reader, which already opens it. Any other CFF font throws an exception that names the file and
says to use a TrueType version. If that comes up in practice, the place for a CFF reader is php-pdf.

**Ids.** Ids start with a short hash of the page's content. Without that, two documents inline in one web page could
draw each other's letters. The same document still gives the same bytes.

**Opacity.** It's applied to each shape, not to the group, because that's what the PDF does.

**Embedded SVGs.** Each is read the way php-pdf's SVG renderer reads it, and written as new shapes with every property
spelled out. That renderer supports part of SVG and treats some of it differently from a browser: `x` and `y` on a
`<use>`, unknown colors, group opacity. Copying the source would show the browser's reading of it. Writing new shapes also
keeps the source's styles, ids and scripts out of the page. (Changed while building: the first design embedded each as an
image, which cut off content outside the view box and came out blurred in `rsvg-convert`.)

**Images.** Embedded in the file, in their original format. An animated one goes in as the still frame the PDF shows.

**Links.** Web and mail links stay clickable when the SVG is inline. Links within the document are left out, since their
target may be in another file.

**Placed PDF pages.** Left out, with a "dropped" note that names the page. Strict mode throws. The space stays empty.

**Laravel.** `$doc->svg()` returns a `PendingSvg`: countable, iterable, and `page(int $number)` gives a `PendingOutput`,
so a page can be returned from a route, stored or attached like any other output. It uses the fonts, theme, strictness
and overflow already configured. No new config keys.

**Accessibility.** Each SVG has `role="img"` and a label with the document title and page number. The docs say to offer
the PDF as well, because a screen reader can't read outlined text.

## Order of work

1. Core: the shared layout step, then the SVG writer, options and `toSvg()`.
2. Laravel: `svg()` and `PendingSvg`.
3. Docs: a guide page and an example. A changelog entry.

## Testing

- Unit tests for each kind of drawing operation, ids, links, dropped pages and strict mode.
- A visual test that rasterizes both files and compares them, with a half-point shift as the control. It skips when the
  programs it needs are missing, like the current visual tests.
- A chart using features the PDF writer skips, to show that the preview skips them too.
- A manual look in Safari and Firefox before release.

## Left to the builder

How much precision numbers keep, class names inside the writer, and how outlines are cached between pages.
