<?php

declare(strict_types=1);

namespace Quoin\Export;

use Quoin\Backend\Backend;
use Quoin\Document;
use Quoin\Exception\UnsupportedFeature;
use Quoin\Layout\{LayoutContext, LayoutEngine, Paginator};
use Quoin\OverflowMode;
use Quoin\Paint\{Clip, Op, Opacity, PageDisplayList, Painter, Tagged, TextRun};
use Quoin\Style\PageThemes;
use Quoin\Text\FontRegistry;
use Quoin\Toc\TocIndex;

/**
 * A document laid out and painted: the one step the PDF and SVG exporters share, so their pages can't drift apart.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final readonly class PageLayout
{
    /**
     * @param list<PageDisplayList> $pages
     * @param list<PageResult> $results
     */
    private function __construct(
        public array $pages,
        public array $results,
        private LayoutContext $ctx,
    ) {
    }

    /** The font registry is built on $backend, which must also be the one that draws the pages. $format is named in fidelity reports. */
    public static function of(Document $doc, ExportOptions $options, Backend $backend, OverflowMode $overflow, string $format, bool $bookmarks = false, bool $tagged = false): self
    {
        $fonts = $options->fonts();
        $themes = PageThemes::for($options->theme(), $doc);
        NoteReporter::report($doc, $themes, new Fidelity($format, $options));
        $ctx = new LayoutContext(
            FontRegistry::fromSet($fonts, $backend),
            $themes->document(),
            $backend,
            $overflow,
            $options->onWarning(),
            $fonts->fallbacks,
            $format,
        );
        $ctx->themes = $themes;
        $ctx->bookmarks = $bookmarks;
        $ctx->tagged = $tagged;
        $ctx->strict = $options->strict();
        $ctx->toc = TocIndex::collect($doc, $themes);
        // Each page is painted as soon as it is laid out, so its layout is freed before the next page's.
        $paginator = new Paginator(new LayoutEngine($ctx), $ctx);
        $pages = Painter::resolve($paginator->paginate($doc, Painter::paintPage(...)));
        $ctx->flushGlyphNotes();
        if ($options->strict()) {
            self::requireGlyphs($pages, $format);
        }

        return new self($pages, $paginator->results, $ctx);
    }

    /** Call again once the pages are written: embedded SVG text resolves its fonts only then. */
    public function flushGlyphNotes(): void
    {
        $this->ctx->flushGlyphNotes();
    }

    /**
     * Strict mode: text on a page with characters its font has no glyph for (they print as empty boxes) throws.
     *
     * @param list<PageDisplayList> $pages
     * @throws UnsupportedFeature
     */
    private static function requireGlyphs(array $pages, string $format): void
    {
        foreach ($pages as $i => $page) {
            foreach (self::textRuns($page->ops) as $run) {
                if ($run->font->covers($run->text)) {
                    continue;
                }
                $missing = implode('', array_filter(
                    array_unique(mb_str_split($run->text, 1, 'UTF-8')),
                    static fn (string $ch): bool => !$run->font->covers($ch),
                ));
                throw UnsupportedFeature::from(new FidelityReport(
                    FidelityLevel::Dropped,
                    $format,
                    sprintf('characters no font has ("%s"; register a fallback font that has them)', $missing),
                    sprintf('page %d', $i + 1),
                ));
            }
        }
    }

    /**
     * @param list<Op> $ops
     * @return iterable<TextRun>
     */
    private static function textRuns(array $ops): iterable
    {
        foreach ($ops as $op) {
            if ($op instanceof TextRun) {
                yield $op;
            } elseif ($op instanceof Clip || $op instanceof Opacity || $op instanceof Tagged) {
                yield from self::textRuns($op->ops);
            }
        }
    }
}
