<?php

declare(strict_types=1);

namespace Quoin\Pptx;

use Quoin\Backend\DefaultBackend;
use Quoin\{Column, Document};
use Quoin\Exception\InvalidStructure;
use Quoin\Export\{ExportOptions, Exporter, Fidelity, NoteReporter, Output};
use Quoin\Layout\{Constraints, LayoutContext, LayoutEngine, Paginator, PlacedPage};
use Quoin\Office\{LineMetrics, Raster};
use Quoin\Paint\Painter;
use Quoin\Pptx\Map\{Maths, Palette, Pictures, SlideWriter, TextWriter};
use Quoin\Pptx\Package\{Presentation, Slide, Template};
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
    /** How far apart two sizes may be and still count as one: 13.333 in is not quite 960 pt. */
    private const float SAME_SIZE = 0.5;
    private const float NOTES_WIDTH = 432.0;

    public function export(Document $doc, ExportOptions $options): Output
    {
        $options = PptxOptions::from($options);
        $fonts = $options->fonts();
        $template = $options->template() === null ? null : Template::open($options->template());
        $palette = new Palette($template);
        $themes = PageThemes::for($palette->theme($options->theme()), $doc);
        $backend = DefaultBackend::make(false);
        $fidelity = new Fidelity('pptx', $options);
        NoteReporter::report($doc, $themes, $fidelity);

        $ctx = new LayoutContext(FontRegistry::fromSet($fonts, $backend), $themes->document(), $backend, $options->overflow(), $options->onWarning(), $fonts->fallbacks, 'pptx');
        $ctx->themes = $themes;
        $ctx->strict = $options->strict();
        $ctx->bookmarks = false;
        $ctx->traceSources = true;
        $ctx->toc = TocIndex::collect($doc, $themes);

        $lang = $doc->meta()->lang ?? 'en-US';
        $font = $fonts->wordName($themes->document()->fontFamily);
        $first = $doc->pages()[0] ?? null;
        if ($template !== null && $first !== null && (abs($first->width() - $template->width) > self::SAME_SIZE || abs($first->height() - $template->height) > self::SAME_SIZE)) {
            [$w, $h] = [round($template->width / 72, 3), round($template->height / 72, 3)];
            throw new InvalidStructure(sprintf('The first page is %s x %s in, and the slides of the template %s are %s x %s in; make the pages that size, as in Page::size(in(%4$s), in(%5$s)).', round($first->width() / 72, 3), round($first->height() / 72, 3), $options->template(), $w, $h));
        }
        $presentation = new Presentation($font);
        $text = new TextWriter($fonts, new LineMetrics($fonts), $fidelity, new Maths($lang, $palette), $palette, $lang);
        $pictures = new Pictures(Raster::detect($options->rsvgConvert()), $fidelity, $backend, $palette);
        /** @var ?array{float, float} $size */
        $size = null;
        /** @var array<string, int> $anchors the slide of each heading a table of contents lists */
        $anchors = [];
        $engine = new LayoutEngine($ctx);
        $paginator = new Paginator($engine, $ctx);
        $slides = $paginator->paginate($doc, static function (PlacedPage $page, int $number) use (&$size, &$anchors, $template, $engine, $ctx, $text, $presentation, $fidelity, $pictures): Slide {
            $size ??= [$page->width, $page->height];
            if (abs($size[0] - $page->width) > 0.01 || abs($size[1] - $page->height) > 0.01) {
                $fidelity->approximated('page size different from the first (a presentation has one slide size)', "slide $number");
            }
            $anchors += Painter::anchorsOn($page, $number);
            $text->useTheme($ctx->theme, $ctx->fonts->has(FontSet::MATH_FAMILY) ? $ctx->fonts->mathFont()['handle'] : null);
            $slide = $presentation->slide();
            (new SlideWriter($slide, $text, $fidelity, $pictures))->write($page);
            $layout = $page->page?->slideLayoutName();
            if ($template === null && $layout !== null && $page->first) {
                $fidelity->approximated("slide layout \"$layout\", which needs a template", "slide $number");
            }
            $slide->layout = $template === null ? null : $layout;
            $notes = $page->first ? $page->page?->notesNodes() ?? [] : [];
            if ($notes !== []) {
                $column = Column::make(...$notes);
                $parts = [];
                $token = null;
                do {
                    // A page break in the notes ends a part; they have no pages, so what follows goes on below.
                    $before = $token;
                    $part = $engine->layout($column, $ctx->rootStyle(), new Constraints(self::NOTES_WIDTH, null, true), $token, pathName: 'notes');
                    if ($part->fragment !== null) {
                        $parts[] = $part->fragment;
                    }
                    $token = $part->token;
                } while ($token !== null && $token != $before);
                $slide->notes = new Slide($presentation);
                (new SlideWriter($slide->notes, $text, $fidelity, $pictures))->notes($parts);
            }

            return $slide;
        });
        if ($slides === [] || $size === null) {
            throw new InvalidStructure('A document needs at least one page.');
        }
        foreach ($paginator->results as $i => $result) {
            $more = $paginator->overflows[$i];
            if ($more > 0 && !$result->minimumReached) {
                $fidelity->approximated("content taller than its slide, which took $more more slide" . ($more === 1 ? '' : 's'), count($doc->pages()) > 1 ? sprintf('page[%d]', $result->page - 1) : 'page');
            }
        }
        if ($size[0] < Presentation::MIN_SIDE || $size[1] < Presentation::MIN_SIDE || $size[0] > Presentation::MAX_SIDE || $size[1] > Presentation::MAX_SIDE) {
            $fidelity->approximated('slide size outside what PowerPoint allows (1 to 56 in), clamped', 'document');
        }

        return new Output($presentation->bytes($template ?? Template::plain($font, self::side($size[0]), self::side($size[1])), $doc->meta(), $anchors), self::MIME, 'pptx', $paginator->results);
    }

    /** Within what PowerPoint takes. */
    private static function side(float $points): float
    {
        return max(Presentation::MIN_SIDE, min(Presentation::MAX_SIDE, $points));
    }

    public function defaultOptions(): PptxOptions
    {
        return new PptxOptions();
    }
}
