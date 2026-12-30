<?php

declare(strict_types=1);

namespace Quoin\Pptx;

use Quoin\Backend\DefaultBackend;
use Quoin\Document;
use Quoin\Exception\InvalidStructure;
use Quoin\Export\{ExportOptions, Exporter, Fidelity, NoteReporter, Output};
use Quoin\Layout\{LayoutContext, LayoutEngine, Paginator, PlacedPage};
use Quoin\Office\{LineMetrics, Raster};
use Quoin\OverflowMode;
use Quoin\Paint\Painter;
use Quoin\Pptx\Map\{Maths, Pictures, SlideWriter, TextWriter};
use Quoin\Pptx\Package\{Presentation, Slide};
use Quoin\Style\PageThemes;
use Quoin\Text\{FontRegistry, FontSet};
use Quoin\Toc\TocIndex;

/**
 * PowerPoint (.pptx) export: each laid-out page is a slide. Positions come from the layout and content from the nodes,
 * so a paragraph is one text box, a table is a table, a list has real bullets and an equation can be edited.
 */
final class PptxExporter implements Exporter
{
    public const string MIME = 'application/vnd.openxmlformats-officedocument.presentationml.presentation';

    public function export(Document $doc, ExportOptions $options): Output
    {
        $options = PptxOptions::from($options);
        $fonts = $options->fonts();
        $themes = PageThemes::for($options->theme(), $doc);
        $backend = DefaultBackend::make(false);
        $fidelity = new Fidelity('pptx', $options);
        NoteReporter::report($doc, $themes, $fidelity);

        $ctx = new LayoutContext(FontRegistry::fromSet($fonts, $backend), $themes->document(), $backend, OverflowMode::Throw, $options->onWarning(), $fonts->fallbacks, 'pptx');
        $ctx->themes = $themes;
        $ctx->strict = $options->strict();
        $ctx->bookmarks = false;
        $ctx->traceSources = true;
        $ctx->toc = TocIndex::collect($doc, $themes);

        $lang = $doc->meta()->lang ?? 'en-US';
        $presentation = new Presentation($fonts->wordName($themes->document()->fontFamily));
        $text = new TextWriter($fonts, new LineMetrics($fonts), $fidelity, new Maths($lang), $lang);
        $pictures = new Pictures(Raster::detect($options->rsvgConvert()), $fidelity, $backend);
        /** @var ?array{float, float} $size */
        $size = null;
        /** @var array<string, int> $anchors the slide of each heading a table of contents lists */
        $anchors = [];
        $slides = (new Paginator(new LayoutEngine($ctx), $ctx))->paginate($doc, static function (PlacedPage $page, int $number) use (&$size, &$anchors, $ctx, $text, $presentation, $fidelity, $pictures): Slide {
            $size ??= [$page->width, $page->height];
            if (abs($size[0] - $page->width) > 0.01 || abs($size[1] - $page->height) > 0.01) {
                $fidelity->approximated('page size different from the first (a presentation has one slide size)', "slide $number");
            }
            $anchors += Painter::anchorsOn($page, $number);
            $text->useTheme($ctx->theme, $ctx->fonts->has(FontSet::MATH_FAMILY) ? $ctx->fonts->mathFont()['handle'] : null);
            $slide = $presentation->slide();
            (new SlideWriter($slide, $text, $fidelity, $pictures))->write($page);

            return $slide;
        });
        if ($slides === [] || $size === null) {
            throw new InvalidStructure('A document needs at least one page.');
        }
        if (count($slides) > count($doc->pages())) {
            $fidelity->approximated(sprintf('content taller than its slide: %s became %d slides', count($doc->pages()) === 1 ? '1 page' : count($doc->pages()) . ' pages', count($slides)), 'document');
        }
        if ($size[0] < Presentation::MIN_SIDE || $size[1] < Presentation::MIN_SIDE || $size[0] > Presentation::MAX_SIDE || $size[1] > Presentation::MAX_SIDE) {
            $fidelity->approximated('slide size outside what PowerPoint allows (1 to 56 in), clamped', 'document');
        }

        return new Output($presentation->bytes($size[0], $size[1], $doc->meta(), $anchors), self::MIME, 'pptx');
    }

    public function defaultOptions(): PptxOptions
    {
        return new PptxOptions();
    }
}
