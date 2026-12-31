<?php

declare(strict_types=1);

namespace Quoin\Export;

use Quoin\Backend\PhpPdf\PhpPdfBackend;
use Quoin\Document;
use Quoin\Vector\SvgPageWriter;

/**
 * Not an Exporter, whose result is one file: this gives one per page.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class SvgExporter
{
    public function export(Document $doc, SvgOptions $options): SvgPages
    {
        // The PDF writer's own fonts and images, so text is measured and shaped as in the PDF.
        $backend = (new PhpPdfBackend($options->cacheDir()))->keepImageBytes();
        $layout = PageLayout::of($doc, $options, $backend, $options->overflow(), 'svg');
        $writer = new SvgPageWriter($backend);
        $title = trim($doc->meta()->title ?? '');
        $total = count($layout->pages);
        $svgs = [];
        foreach ($layout->pages as $i => $page) {
            $label = sprintf($title === '' ? 'Page %d of %d' : 'page %d of %d', $i + 1, $total);
            $svgs[] = new Output($writer->write($page, $title === '' ? $label : "$title, $label"), 'image/svg+xml', 'svg');
        }
        $layout->flushGlyphNotes(); // embedded SVG text resolves its fonts while the pages are written

        return new SvgPages($svgs, $layout->results);
    }
}
