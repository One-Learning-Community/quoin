# PowerPoint export spike

Date: 2026-12-28. Question: can Quoin write an editable `.pptx`, with positions from the layout and content from the nodes?

Answer: yes, as far as LibreOffice shows, and every part of the sample deck is valid against the ISO 29500 transitional schemas. **Not yet opened in PowerPoint, Keynote or Google Slides.**

Run `php examples/pptx/deck.php [dir]` (after `composer --working-dir=packages/pptx install`). It writes the same deck as `.pptx` and PDF.

## How it works

- Core: `Fragment::$source` links a box to its node, computed style and path. `LayoutEngine::layout()` sets it when `LayoutContext::$traceSources` is on; it is off for every other export.
- `packages/pptx` walks each `PlacedPage` and writes the XML itself. No PowerPoint library.
- `Text` is one text box, a list of text is one text box with real bullets, a `Table` is a native table with its spans, an `Image` is a picture (cover becomes a crop), `{page}` is a slide number field, and a container's fill and border are one shape.
- The first heading on a slide is its title placeholder.
- Equations are native, in PowerPoint's own form (`a14:m` around Phactorial's OMML, with `w:rPr` rewritten as `a:rPr`), on their own line, in a paragraph, a list or a table cell. PowerPoint needs a second version of the shape for programs that don't know them: a picture for a block equation, linear text otherwise. LibreOffice shows that second version; forced to read the native one, it reads block equations and skips inline ones.
- SVG is embedded as SVG with a 300 dpi PNG beside it, with everything external removed. QR codes are PNG only, drawn by the Word package's QR renderer: LibreOffice draws a gradient code's SVG as nothing, and Imagick reads it as black. The Imagick problem is every SVG gradient's, at least with this Mac's build: a plain red-to-blue one comes out black, and right with `rsvg-convert`, which `new PptxExporter($path)` takes. It is only the PNG beside the SVG, which PowerPoint 2016 and later should not need.
- WebP becomes PNG through GD, as in Word export (AVIF too where GD reads it; not tried here). Opacity on a picture is PowerPoint's own transparency.
- Text laid out on one line does not wrap, so another font can't push a word down. Wrapping text gets 1pt of slack.

## Not done

- Tables of contents are dropped with a note. Opacity on anything but a picture is ignored with a note.
- A table cell holding anything but text, lists and equations loses its content (a PowerPoint cell holds only text).
- A paragraph split over two slides keeps its text but loses its inline styles.
- A list holding anything but text becomes separate text boxes.
- Links inside the document, speaker notes, and layouts beyond Title Only and Blank.
- SVG needs Imagick or `rsvg-convert`. Rounded image corners are not drawn (nor in the PDF).

## For a real version

- Move `LineMetrics`, `Raster` and `DeterministicZip` from `quoin/docx` to core; the spike requires the whole Word package for them.
- Give Phactorial a DrawingML writer; the spike rewrites the Word run properties with a regular expression.
- Equations are laid out with STIX Two Math but PowerPoint sets them in Cambria Math, so their widths differ a little.
- Choose what overflow does: the spike continues on another slide with a note.
- Group a card's box with its text, so it moves as one.
- Large text sits low in LibreOffice, with a stand-in font: about 4pt at 36pt and 7pt at 60pt. Measure in PowerPoint before correcting.
