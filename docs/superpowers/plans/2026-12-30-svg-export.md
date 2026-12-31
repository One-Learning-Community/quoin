# SVG Page Previews Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** `Document::toSvg()` writes one self-contained SVG per page that matches the PDF, and `$doc->svg()` serves them from Laravel.

**Architecture:** The PDF and SVG exporters share one layout step that ends in `PageDisplayList`s. A `SvgPageWriter` turns each list into an SVG, with glyph ids, positions and outlines from the PDF's own font object.

**Tech Stack:** PHP 8.4, dskripchenko/php-pdf ^1.30, PHPUnit 13, PHPStan.

**Spec:** `docs/superpowers/specs/2026-12-30-svg-export-design.md`. Working reference for the drawing code: `spike/svg-preview/SvgSpikeBackend.php` on the local branch `spike/svg-preview`. Read it, but don't copy its reflection workarounds.

## Global Constraints

- PHP `^8.4`. Run suites on 8.4 and 8.5, with `php -d xdebug.mode=off`.
- PDF output must not change by a byte. No golden file may change.
- Only `src/Backend/PhpPdf` may reference `Dskripchenko\*`.
- New types outside the public API carry `@internal`. Public: `Document::toSvg()`, `SvgOptions`, `SvgPages`, and Laravel's `PendingSvg` and `PendingDocument::svg()`.
- American spelling. Comments, messages and docs name the actor, not the project. No consumer-specific scenarios.
- No new Composer dependencies, no changes to Phactorial, and no outside programs at run time.
- Commit locally. Don't push, tag or release without asking the user.
- Commit messages have no session links.

## Review Focus

1. Two different documents inline in one web page: each keeps its own letters and clips. (Task 3)
2. An embedded SVG styled with selectors php-pdf ignores, such as `g .a`: the preview looks like the PDF, not like a browser. (Task 4)
3. Text with `<`, `&` or quotes in a title, link or embedded SVG: the output is still well-formed XML. (Tasks 4 and 5)
4. An ordinary `.otf` text font, which the PDF accepts: an exception that names the file and says to use a TrueType version. (Task 2)
5. An SVG export after a PDF export of the same `Document`, and the other way around: both match a fresh export. (Task 3)

---

### Task 1: One layout step for both exporters

**Files:**
- Create: `packages/core/src/Export/PageLayout.php`
- Modify: `packages/core/src/Export/PdfExporter.php`
- Test: `packages/core/tests/Export/PageLayoutTest.php`

**Interfaces:**
- Produces:
  - `PageLayout::of(Document $doc, ExportOptions $options, Backend $backend, OverflowMode $overflow, string $format, bool $bookmarks = false, bool $tagged = false): self` (`@internal`)
  - public readonly `list<PageDisplayList> $pages` and `list<PageResult> $results`
  - `flushGlyphNotes(): void`, called again after writing, because embedded SVG text picks its fonts then

- [ ] **Step 1: Write the failing tests**
  - `test_it_lays_out_every_page`: a document with a `PageBreak` gives 2 `pages`, and `results` has one entry.
  - `test_strict_missing_glyphs_name_the_format`: with `strict: true`, format `'svg'` and text no font has, the `UnsupportedFeature` message contains `svg`.
- [ ] **Step 2: Run** `vendor/bin/phpunit tests/Export/PageLayoutTest.php`. Expected: class not found.
- [ ] **Step 3: Implement** by moving code out of `PdfExporter::export()`: everything from `PageThemes::for()` through `requireGlyphs()`, plus `requireGlyphs()` and `textRuns()`. `$format` replaces the literal `'pdf'` in both places. Tagging checks stay in `PdfExporter`.
- [ ] **Step 4: Run** the whole core suite and `composer analyse`. Expected: both pass, and `git status` shows no golden or snapshot changes.
- [ ] **Step 5: Commit** `refactor: share the layout step between exporters`.

### Task 2: Glyphs, outlines and image bytes from the backend

**Files:**
- Create: `packages/core/src/Backend/PhpPdf/GlyphOutlines.php`
- Modify: `packages/core/src/Backend/PhpPdf/PhpPdfFont.php`, `packages/core/src/Backend/PhpPdf/PhpPdfBackend.php`
- Test: `packages/core/tests/Backend/PhpPdfFontTest.php`, `packages/core/tests/Backend/GlyphOutlinesTest.php`, `packages/core/tests/Backend/PhpPdfBackendTest.php`

**Interfaces:**
- Produces:
  - `PhpPdfFont::path(): string` and `PhpPdfFont::unitsPerEm(): int`
  - `PhpPdfFont::glyphRun(string $text, float $size, float $letterSpacing = 0.0): list<array{gid: int, x: float}>`, with `x` in points from the start of the run
  - `PhpPdfFont::outline(int $gid): string`: absolute SVG path data in font units, y up, `''` for a glyph with no shape. It delegates to `GlyphOutlines`, built on first use.
  - `PhpPdfBackend::keepImageBytes(): self` and `PhpPdfBackend::imageBytes(ImageHandle $image): string`. Bytes are kept only after `keepImageBytes()`, so PDF exports use no more memory.

- [ ] **Step 1: Write the failing tests**
  - `test_glyph_run_ends_where_advance_does`: for `AVATAR To. office` at 12 pt, with letter spacing 0 and 2, the last glyph's `x` plus that glyph's own width (plus the spacing) equals `advance()` within 0.0001.
  - `test_glyph_run_kerns_only_without_letter_spacing`: for `AV`, the second `x` is less than `advance('A', 12)` without spacing, and equals `advance('A', 12) + 2` with spacing 2.
  - `test_outlines_match_phactorials_for_a_truetype_math_font`: for every glyph of the bundled STIX Two Math, `outline()` equals `Font::fromFile(Math::stixTwoMathPath())->outlinePath()`.
  - `test_a_composite_glyph_has_all_its_parts`: in Inter Regular, `é` has more `M` commands than `e`.
  - `test_a_space_has_no_outline`.
  - `test_a_cff_math_font_is_read`: `outline()` for `A` in the Fira Math fixture contains `C`.
  - `test_an_ordinary_cff_font_is_refused_by_name`: the same fixture with its `MATH` directory tag renamed throws `UnsupportedFeature`; the message has the file's base name and `TrueType`.
  - `test_image_bytes_are_the_original`: the bytes given to `loadImageBytes()` come back unchanged, including for a WebP.
- [ ] **Step 2: Run** the three test files. Expected: undefined methods and class.
- [ ] **Step 3: Implement.** `glyphRun()` follows `advance()`: `.notdef` is 1000 units wide, and pairs kern only when the spacing is 0. `GlyphOutlines` reads `loca` through `TtfFile::tableInfo()` and `rawBytes()`, and parses with php-pdf's `SimpleGlyph` and `CompositeGlyph`. Composite rules: a 2x2 transform is `x' = x*xx + y*yx + dx`, `y' = x*xy + y*yy + dy`, with the four values in file order `xx, xy, yx, yy`; nesting stops at 8 levels; a component placed by matching points (`isXY` false) gets the offset between the two points. Curve rules: a contour starts on its first on-curve point, or midway between its first two points if it has none, and two off-curve points in a row have an on-curve point midway.
- [ ] **Step 4: Run** the core suite and `composer analyse`. Expected: both pass.
- [ ] **Step 5: Commit** `feat: glyph positions, outlines and image bytes for a second page writer`.

### Task 3: The page writer and `toSvg()`

**Files:**
- Create: `packages/core/src/Export/{SvgExporter,SvgOptions,SvgPages}.php`, `packages/core/src/Vector/SvgPageWriter.php`
- Modify: `packages/core/src/Document.php`
- Test: `packages/core/tests/Export/SvgExporterTest.php`, `packages/core/tests/Vector/SvgPageWriterTest.php`

**Interfaces:**
- Consumes: `PageLayout::of()` and the Task 2 methods.
- Produces:
  - `Document::toSvg(?SvgOptions $options = null): SvgPages`, with the garbage-collector pause `export()` uses
  - `SvgOptions extends ExportOptions`: the four shared parameters, then `OverflowMode $overflow = OverflowMode::Throw`; `overflow(): OverflowMode`; `SvgOptions::from(ExportOptions $o): self`
  - `SvgPages implements \Countable, \IteratorAggregate`: `page(int $number): Output` counts from 1 and throws `InvalidArgument` outside the range; `all(): list<Output>`; `pages(): list<PageResult>`, as on `Output`
  - `SvgPageWriter::write(PageDisplayList $page, string $label): string`

Drawing rules the tests can't fully pin:
- The root has `width` and `height` in `pt`, a matching `viewBox`, `role="img"` and `aria-label`. A white rectangle comes first.
- The label is `<title>, page 2 of 5`, or `Page 2 of 5` for an untitled document.
- Glyphs are `<path>`s in `<defs>`, placed with `<use>` inside one group per run whose transform flips y.
- Dashes are `3 * width` and `2 * width`. A corner radius is at most half the shorter side.
- Opacity multiplies down onto each shape, as `PhpPdfBackend::drawOpacity()` does. Never use a group `opacity`.
- Build the body with a placeholder id prefix, then replace it with the first 8 hex digits of the body's SHA-1.
- `Anchor` and `Bookmark` draw nothing. `Tagged` draws its contents.

- [ ] **Step 1: Write the failing writer tests**
  - `test_text_is_outlines`: the output has `<use` and neither `<text` nor `font-family`.
  - `test_a_repeated_glyph_is_stored_once`: `aaa` gives one `<path id=` and three `<use`.
  - `test_opacity_lands_on_each_shape`: a filled rectangle with color alpha 0.5 inside `Opacity(0.5)` has `fill-opacity="0.25"`.
  - `test_web_links_are_clickable_and_internal_ones_left_out`: `https://example.org/?a=1&b=2` gives an `<a href` with `&amp;`; `#part` gives no `<a`.
  - `test_ids_differ_between_different_pages`: two pages with different text share no id.
  - `test_same_page_gives_same_bytes`.
- [ ] **Step 2: Write the failing exporter tests**
  - `test_one_output_per_page`: 2 pages give `count() === 2`, mime `image/svg+xml`, extension `svg`, and well-formed XML.
  - `test_page_out_of_range`: `page(0)` and `page(3)` of 2 throw `InvalidArgument`.
  - `test_title_is_escaped_in_the_label`: the title `A < B & "C"` reads back unchanged through `DOMDocument`.
  - `test_a_placed_pdf_page_is_left_out_with_a_note`: one `FidelityReport` with level `Dropped` and format `svg`, whose path names the page. With `strict: true` it throws `UnsupportedFeature`. Cover both `Page::template()` and a `PdfPage` node.
  - `test_pdf_and_svg_exports_do_not_affect_each_other`: with a fixed creation date, PDF bytes before and after `toSvg()` are equal, and so are SVG bytes before and after `toPdf()`.
- [ ] **Step 3: Run** both files. Expected: classes not found.
- [ ] **Step 4: Implement.** `DrawSvg` throws a `\LogicException` until Task 4.
- [ ] **Step 5: Run** the core suite and `composer analyse`. Expected: both pass.
- [ ] **Step 6: Commit** `feat: Document::toSvg() writes a page as SVG`.

### Task 4: Embedded SVGs that look like the PDF's

**Files:**
- Create: `packages/core/src/Vector/EmbeddedSvg.php`
- Modify: `packages/core/src/Vector/SvgPageWriter.php`, `packages/core/src/Vector/SvgDocument.php` (make `UNSUPPORTED` readable)
- Test: `packages/core/tests/Vector/EmbeddedSvgTest.php`, `packages/core/tests/Visual/SvgMatchesPdfTest.php`

**Interfaces:**
- Consumes: `PhpPdfFont::glyphRun()`, `outline()` and `unitsPerEm()`.
- Produces: `EmbeddedSvg::outlined(DrawSvg $op): string`, the cleaned SVG source. The writer embeds it as an `<image>` with a base64 `data:image/svg+xml` address and `preserveAspectRatio="none"`.

The PDF draws these with php-pdf's `SvgRenderer`, so its behavior is the reference:
- Style rules match a tag, a `.class` or an `#id` only, and never override an attribute already there. Apply those to the elements, then remove every `<style>`.
- Remove the elements in `SvgDocument::UNSUPPORTED` with their contents, and `opacity` on `<g>`.
- Text is the element's own characters with whitespace collapsed. Its font, size, weight, style and anchor come from inline `style`, then the attribute, then the nearest ancestor. Weight 600 and up is bold. The default size is 16. Fonts come from `$op->fonts->resolve()`.

- [ ] **Step 1: Write the failing unit tests**
  - `test_text_becomes_outlines_in_the_resolved_font`: no `<text` is left, and the `<use` count equals the visible glyph count.
  - `test_anchor_middle_centers_the_run`: the group's x equals `x - advance / 2`.
  - `test_what_the_pdf_skips_is_removed`: `clipPath`, `tspan` and `foreignObject` are gone, and so is `opacity` on a `<g>`.
  - `test_only_the_selectors_the_pdf_reads_apply`: `.a{fill:red}` lands as an attribute; `g .a{fill:blue}` has no effect.
  - `test_text_with_markup_characters_stays_well_formed`: `R&amp;D &lt;5` parses.
- [ ] **Step 2: Write the failing visual test** `SvgMatchesPdfTest`. It skips without `pdftoppm`, `rsvg-convert` or GD. For each existing visual fixture with no placed PDF page, plus a new chart fixture ported from the spike's `stress.php`:
  - rasterize the PDF and the SVG at 144 dpi, and blur both with GD's Gaussian filter
  - `ImageDiff::compare()` is under 0.01, and is also less than the same comparison with the PDF page shifted by one pixel
- [ ] **Step 3: Run** both. Expected: they fail.
- [ ] **Step 4: Implement**, then run the core suite and `composer analyse`. Expected: both pass. If a fixture is over the limit, look at the diff image before touching the limit.
- [ ] **Step 5: Commit** `feat: draw embedded SVGs in page previews as the PDF does`.

### Task 5: Laravel

**Files:**
- Create: `packages/laravel/src/PendingSvg.php`
- Modify: `packages/laravel/src/PendingDocument.php`, `packages/laravel/src/QuoinManager.php`
- Test: `packages/laravel/tests/Feature/SvgPagesTest.php`

**Interfaces:**
- Consumes: `Document::toSvg()`, `SvgOptions`, `SvgPages`.
- Produces:
  - `QuoinManager::svgOptions(): SvgOptions`, from the shared options and the configured overflow mode
  - `PendingDocument::svg(): PendingSvg`, kept after the first call like `html()`
  - `PendingSvg implements \Countable, \IteratorAggregate`: `page(int $number): PendingOutput`, named `page-<number>.svg`. Iterating gives `PendingOutput`s. The document renders once, on first use.

- [ ] **Step 1: Write the failing tests**
  - `test_a_page_is_a_response`: `svg()->page(1)->toResponse($request)` has status 200 and content type `image/svg+xml`.
  - `test_pages_count_and_iterate`: 2 pages give a count of 2 and two different strings.
  - `test_pages_render_once`: a component that counts its renders is rendered once across `count()`, `page(1)` and iterating.
  - `test_configured_fonts_and_strictness_apply`: with `quoin.strict` on, a placed PDF page throws.
- [ ] **Step 2: Run** `vendor/bin/phpunit tests/Feature/SvgPagesTest.php` in `packages/laravel`. Expected: undefined method.
- [ ] **Step 3: Implement**, then run the Laravel suite and its PHPStan. Expected: both pass.
- [ ] **Step 4: Commit** `feat: serve page previews from Laravel with svg()`.

### Task 6: Docs, examples and the final check

**Files:**
- Create: `site/src/guide/svg-previews.md`, `examples/svg/render.php`
- Modify: `site/src/.vuepress/config.ts` (after `html-export.md`), the Laravel page that lists output formats, `README.md`, `CHANGELOG.md`

- [ ] **Step 1: Write the guide page** with the plain-writing skill. It covers: showing pages inline and in an `<img>`; the Laravel route; what's left out (placed PDF pages, links within the document, selectable text); that Word and PowerPoint can differ; fonts (TrueType, not ordinary `.otf`); offering the PDF as well for screen readers; and making PNGs from the PDF.
- [ ] **Step 2: Write the example** in the form of `examples/html/render.php`, and run it.
- [ ] **Step 3: Run** all four package suites on PHP 8.4 and 8.5, in parallel, plus PHPStan. Expected: all pass.
- [ ] **Step 4: Look at** the example pages in Chrome, Safari and Firefox beside the PDF. Report any browser that isn't available.
- [ ] **Step 5: Commit** `docs: SVG page previews`. Pushing and the 1.2.0 release are the user's call.
