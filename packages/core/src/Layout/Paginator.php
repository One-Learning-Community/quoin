<?php

declare(strict_types=1);

namespace Quoin\Layout;

use Quoin\{Column, Component, Document, Node, OverflowMode, Page, PageVariant, View};
use Quoin\Value\{Length, Percent};
use Quoin\Exception\{InvalidStructure, LayoutOverflow};
use Quoin\Export\PageResult;
use Quoin\Paint\Tag;
use Quoin\Style\ComputedStyle;
use Quoin\Support\Fit;
use Quoin\Tree\Region;

/**
 * Flows each Page template's body across physical pages between its header
 * and footer, with its background behind. Header, footer and background
 * fragments are laid out once per template (once per variant) and reused on the pages that use them.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class Paginator
{
    private const int MAX_PAGES = 10_000;

    /** @var (\Closure(PlacedPage, int): mixed)|null */
    private ?\Closure $each = null;

    /** The scale of the body being laid out. */
    private float $scale = 1.0;
    private bool $fitsPage = false;

    /** How many pages of the current run the body went on from because room ran out. */
    private int $ranOver = 0;

    /** @var list<PageResult> what became of each page of the document, once paginate() is done */
    public private(set) array $results = [];

    /** @var list<int> for each of them, how many of its pages it went on from because room ran out, not at a page break */
    public private(set) array $overflows = [];

    public function __construct(private readonly LayoutEngine $engine, private readonly LayoutContext $ctx)
    {
    }

    /**
     * The document's pages, in order. With $each, every page is handed to it as soon as it is laid out, with its
     * 1-based number, and the list holds what it returns instead: the page's layout can then be freed page by page.
     *
     * @template T
     * @param (\Closure(PlacedPage, int): T)|null $each
     * @return ($each is null ? list<PlacedPage> : list<T>)
     */
    public function paginate(Document $doc, ?\Closure $each = null): array
    {
        $out = [];
        $this->each = $each;
        $this->results = [];
        $this->overflows = [];
        $templates = $doc->pages();
        foreach ($templates as $i => $page) {
            // Overflow paths start at the template: "page > body > image[1]", or "page[2] > ..." with several.
            $name = count($templates) > 1 ? sprintf('page[%d]', $i) : 'page';
            $this->ctx->pushPath($name);
            $first = count($out) + 1;
            $this->ranOver = 0;
            try {
                [$scale, $minimum] = $this->paginatePage($page, $name, $out);
                $result = new PageResult($i + 1, $first, count($out) + 1 - $first, $scale, $minimum);
                $this->results[] = $result;
                $this->overflows[] = $this->ranOver;
                if ($minimum) {
                    $this->ctx->approximated(sprintf('content taller than its page at the smallest scale Page::fitContent() may use (%s), %s', round($scale, 3), $result->spilled() ? "which became {$result->count} pages" : 'cut off'));
                }
            } finally {
                $this->scale = 1.0;
                $this->fitsPage = false;
                $this->ctx->popPath();
            }
        }
        return $out;
    }

    /**
     * @param list<mixed> $out
     * @return array{float, bool} the body's scale, and whether it is the smallest one allowed and still too large
     */
    private function paginatePage(Page $page, string $name, array &$out): array
    {
        $page->checkMargins($name);
        $this->ctx->usePage($page);
        $this->engine->forgetBoxes();
        $root = $this->ctx->rootStyle();
        $w = $page->width();
        $h = $page->height();
        $m = $page->margins();
        $top = $m->top->points;
        $contentWidth = $w - $m->left->points - $m->right->points;
        $contentHeight = $h - $top - $m->bottom->points;
        $runStart = count($out);

        /** @var array{headers: array<string, ?Fragment>, footers: array<string, ?Fragment>, bands: array<string, array{header: ?Fragment, footer: ?Fragment, headerSpace: float, footerSpace: float}>} $cache each variant laid out once per run */
        $cache = ['headers' => [], 'footers' => [], 'bands' => []];
        $bandsFor = function (PageVariant $hv, PageVariant $fv, bool $report = true) use ($page, $root, $contentWidth, $contentHeight, $name, &$cache): array {
            return $this->bands($page, $root, $contentWidth, $contentHeight, $name, $cache, $hv, $fv, $report);
        };

        // Page 1's band first, so its no-room error or warning comes before anything the layers might report.
        $bandsFor($page->headerVariantOn(true, $runStart + 1), $page->footerVariantOn(true, $runStart + 1));

        $background = null;
        if ($page->backgroundNodes() !== []) {
            $background = $this->inRegion(Region::Background, fn (): ?Fragment => $this->withoutBookmarks(fn (): ?Fragment => $this->engine->layout(Column::make(...$page->backgroundNodes()), $root, new Constraints($w, null, true, $h), pathName: 'background')->fragment));
        }

        /** @var list<array{x: float, y: float, fragment: Fragment}> $layers */
        $layers = [];
        $template = $page->templatePage();
        if ($template !== null) {
            $fragment = $this->inRegion(Region::Background, fn (): ?Fragment => $this->engine->layout($template, $root, new Constraints($w, null, true, $h), pathName: 'template')->fragment);
            if ($fragment !== null) {
                $layers[] = ['x' => 0.0, 'y' => 0.0, 'fragment' => $fragment];
            }
        }
        if ($background !== null) {
            $layers[] = ['x' => 0.0, 'y' => 0.0, 'fragment' => $background];
        }
        $overlay = $this->overlay($page, $root, $w, $h);
        // A tagged PDF has an overlay's content once, on the run's first page; on the pages after it, it is page furniture.
        $overlayRepeat = $this->ctx->tagged ? self::asArtifact($overlay) : $overlay;

        $body = Column::make(...$page->bodyNodes());
        $this->ctx->styles->wrapper($body);
        $token = null;
        $scale = 1.0;
        $minimum = false;
        while (true) {
            $number = count($out) + 1;
            $firstOfRun = count($out) === $runStart;
            $band = $bandsFor($page->headerVariantOn($firstOfRun, $number), $page->footerVariantOn($firstOfRun, $number));
            $left = $page->marginsOn($number)->left->points;
            $bodyY = $top + $band['headerSpace'];
            $bodyHeight = $contentHeight - $band['headerSpace'] - $band['footerSpace'];
            $header = $band['header'];
            $footer = $band['footer'];
            $emit = function (Fragment $body) use (&$out, $page, $w, $h, $layers, $overlay, $overlayRepeat, $runStart, $header, $footer, $left, $top, $bodyY, $m): void {
                if (count($out) >= self::MAX_PAGES) {
                    throw new LayoutOverflow('document', sprintf('more than %d pages', self::MAX_PAGES));
                }
                $before = $header === null ? $layers : [...$layers, ['x' => $left, 'y' => $top, 'fragment' => $header]];
                $after = $footer === null ? [] : [['x' => $left, 'y' => $h - $m->bottom->points - $footer->height, 'fragment' => $footer]];
                $placed = new PlacedPage($w, $h, [...$before, ['x' => $left, 'y' => $bodyY, 'fragment' => $body], ...$after, ...(count($out) === $runStart ? $overlay : $overlayRepeat)], $page, count($out) === $runStart);
                $out[] = $this->each === null ? $placed : ($this->each)($placed, count($out) + 1);
                $this->engine->pageDone();
            };

            if ($firstOfRun && $page->contentFit() !== null && $this->ctx->fitContent) {
                $this->fitsPage = true;
                [$scale, $minimum] = $this->scaleFor($page, $page->contentFit(), $body, $root, $contentWidth, $bodyHeight, $name);
                $this->scale = $scale;
            }

            // A page shorter than a later one (a tall first-page or even-page header) may be what is in the way
            // of a block. Look at the next two pages, which cover the odd/even cycle, without reporting: they
            // may never be rendered.
            $nextBodyHeight = 0.0;
            foreach ([1, 2] as $ahead) {
                $band = $bandsFor($page->headerVariantOn(false, $number + $ahead), $page->footerVariantOn(false, $number + $ahead), false);
                $nextBodyHeight = max($nextBodyHeight, $contentHeight - $band['headerSpace'] - $band['footerSpace']);
            }
            $shorter = $nextBodyHeight > $bodyHeight;
            // Clip mode would clip a block in place on such a page; try it unclipped first, so the block can
            // move to the taller page as in Throw mode.
            $trial = $shorter && $this->ctx->overflow === OverflowMode::Clip;
            $res = $this->layoutBody($body, $root, $contentWidth, $bodyHeight, $token, clipInPlace: !$trial);
            if ($shorter && !self::progressed($res, $token)) {
                if ($this->fits($body, $root, $contentWidth, $nextBodyHeight, $token)) {
                    // Leave this page's body empty and retry on the next one, reporting its band now that it
                    // will be rendered.
                    $bandsFor($page->headerVariantOn(false, $number + 1), $page->footerVariantOn(false, $number + 1));
                    $emit(new Fragment($contentWidth, 0.0));
                    $this->ranOver++;
                    continue;
                }
                if ($trial) {
                    // The block fits on no page: clip it here, as on any other page.
                    $res = $this->layoutBody($body, $root, $contentWidth, $bodyHeight, $token, clipInPlace: true);
                }
            }
            if ($res->status === Status::Complete && $res->fragment !== null) {
                $emit(Scaled::fragment($res->fragment, $scale));
                return [$scale, $minimum];
            }
            if ($res->status === Status::Partial && $res->fragment !== null && $res->token != $token) {
                if ($res->token !== null && $page->contentFit() !== null && $this->ctx->fitContent) {
                    self::refuseBreak($res->token, $name);
                }
                $emit(Scaled::fragment($res->fragment, $scale));
                $token = $res->token;
                if (self::ranOut($token)) {
                    $this->ranOver++;
                }
                continue;
            }

            // DoesNotFit on a fresh page, or a Partial that made no progress.
            $path = $this->ctx->lastFailurePath ?? $name . ' > body';
            if ($this->ctx->overflow === OverflowMode::Throw) {
                throw new LayoutOverflow($path, 'content is taller than the page body');
            }
            // Last resort: the engine clips single overflowing nodes, so this is only reached when the body
            // itself cannot progress.
            $res = $this->ctx->scaledBy($scale, fn (): LayoutResult => $this->inRegion(Region::Body, fn (): LayoutResult => $this->engine->layout($body, $root, new Constraints($contentWidth / $scale, null, true), $token, pathName: 'body')));
            if ($res->fragment !== null) {
                $clip = new Fragment($contentWidth, $bodyHeight);
                $clip->clip = [0.0, 0.0, $contentWidth, $bodyHeight];
                $clip->addChild(0.0, 0.0, Scaled::fragment($res->fragment, $scale));
                $emit($clip);
            }
            $this->ctx->warn(sprintf('Content clipped: "%s" made no progress; the rest of this page template was clipped and any remaining content dropped.', $path), withPath: false);
            return [$scale, $minimum];
        }
    }

    /**
     * The header and footer for one pair of variants, with the room they take, laid out once per run.
     * When they leave no room for content, Throw mode throws and Clip mode clips them and warns;
     * $report false is a look-ahead at a page that may never be rendered, so it neither throws nor
     * warns, and does not remember the result.
     *
     * @param array{headers: array<string, ?Fragment>, footers: array<string, ?Fragment>, bands: array<string, array{header: ?Fragment, footer: ?Fragment, headerSpace: float, footerSpace: float}>} $cache
     * @return array{header: ?Fragment, footer: ?Fragment, headerSpace: float, footerSpace: float}
     */
    private function bands(Page $page, ComputedStyle $root, float $contentWidth, float $contentHeight, string $name, array &$cache, PageVariant $hv, PageVariant $fv, bool $report): array
    {
        $key = $hv->value . '|' . $fv->value;
        if (isset($cache['bands'][$key])) {
            return $cache['bands'][$key];
        }
        $held = false;
        if (array_key_exists($hv->value, $cache['headers'])) {
            $header = $cache['headers'][$hv->value];
        } else {
            [$header, $keep] = $this->bandSlot($page->headerNodesOf($hv), $root, $contentWidth, self::slotName('header', $hv), $report);
            $keep ? $cache['headers'][$hv->value] = $header : $held = true;
        }
        if (array_key_exists($fv->value, $cache['footers'])) {
            $footer = $cache['footers'][$fv->value];
        } else {
            [$footer, $keep] = $this->bandSlot($page->footerNodesOf($fv), $root, $contentWidth, self::slotName('footer', $fv), $report);
            $keep ? $cache['footers'][$fv->value] = $footer : $held = true;
        }
        $headerSpace = $header === null ? 0.0 : $header->height + $page->headerGapLength()->points;
        $footerSpace = $footer === null ? 0.0 : $footer->height + $page->footerGapLength()->points;

        $noRoom = $contentHeight - $headerSpace - $footerSpace <= 0.0;
        if ($noRoom) {
            $label = $name . match (true) {
                $hv === PageVariant::First || $fv === PageVariant::First => ' (first page)',
                $hv === PageVariant::Even || $fv === PageVariant::Even => ' (even page)',
                default => '',
            };
            if ($report && ($this->ctx->overflow === OverflowMode::Throw || $contentHeight <= 0.0)) {
                throw new LayoutOverflow($label, 'header and footer leave no room for content');
            }
            // Clip mode: header and footer (with their gaps) each keep at most a third of the page body.
            $limit = $contentHeight / 3;
            if ($header !== null && $headerSpace > $limit) {
                $header = self::clipTo($header, max(0.0, $limit - $page->headerGapLength()->points));
                $headerSpace = $limit;
            }
            if ($footer !== null && $footerSpace > $limit) {
                $footer = self::clipTo($footer, max(0.0, $limit - $page->footerGapLength()->points));
                $footerSpace = $limit;
            }
            if ($report) {
                $this->ctx->warn(sprintf('Content clipped: header and footer leave no room for content on "%s"; each was clipped to a third of the page body.', $label), withPath: false);
            }
        }
        $band = ['header' => $header, 'footer' => $footer, 'headerSpace' => $headerSpace, 'footerSpace' => $footerSpace];
        if (($report || !$noRoom) && !$held) {
            $cache['bands'][$key] = $band;
        }
        return $band;
    }

    /**
     * The largest scale at which the whole body fits this page, and false; or the smallest one allowed, and true.
     * At each scale the body is laid out on a page larger by as much, which is the same as making everything in it
     * smaller.
     *
     * @return array{float, bool}
     */
    private function scaleFor(Page $page, Fit $fit, Node|Component $body, ComputedStyle $root, float $contentWidth, float $bodyHeight, string $name): array
    {
        $least = $fit->minText === null ? null : TextSizes::least($page, $fit->minText->points, $this->ctx->themes ?? $this->ctx->styles, $this->ctx->theme);
        $fallback = null;
        $last = 1.0;
        foreach ($fit->scales($least) as $scale) {
            $this->scale = $scale;
            $res = $this->ctx->trial(fn (): LayoutResult => $this->layoutBody($body, $root, $contentWidth, $bodyHeight, null, clipInPlace: false), $clean);
            // Each scale breaks the lines anew.
            $this->engine->pageDone();
            if ($res->token !== null) {
                self::refuseBreak($res->token, $name);
            }
            if ($fit->minText !== null && $res->fragment !== null && TextSizes::tooSmall($res->fragment, $fit->minText->points, $scale)) {
                break; // text that TextSizes::least() can't tell the size of, such as in a box with a fitContent() of its own
            }
            $last = $scale;
            if ($res->status === Status::Complete && $res->fragment !== null && $res->fragment->height <= $bodyHeight / $scale + 0.01) {
                if ($clean) {
                    return [$scale, false];
                }
                // Something in it is too large for its own box, such as a table wider than the page: smaller may help.
                $fallback ??= $scale;
            }
        }

        return $fallback === null ? [$last, true] : [$fallback, false];
    }

    /** @throws InvalidStructure when the body stopped at a page break, which one page has no place for */
    private static function refuseBreak(BreakToken $token, string $name): void
    {
        for ($at = $token; $at !== null; $at = $at->child) {
            if ($at->forced === ForcedBreak::Page) {
                throw new InvalidStructure(sprintf('Page::fitContent() keeps the body on one page, so it can\'t have a break that starts a new page, such as a page break or a column break that moves on to a new page (at %s > body). Put what follows the break in a Page of its own.', $name));
            }
        }
    }

    /** Whether room ran out where the body stopped, in one of its columns or cells at least, and not just at page breaks. */
    private static function ranOut(?BreakToken $token): bool
    {
        if ($token === null) {
            return false;
        }
        if ($token->forced !== ForcedBreak::Page) {
            return true; // a column break only gets here when the next column had no room for what follows it
        }
        for ($at = $token; $at !== null; $at = $at->child) {
            if (array_any($at->parallel, self::ranOut(...))) {
                return true;
            }
        }

        return false;
    }

    private function layoutBody(Node|Component $body, ComputedStyle $root, float $contentWidth, float $bodyHeight, ?BreakToken $token, bool $clipInPlace): LayoutResult
    {
        $this->ctx->setLastFailurePath(null);
        $was = $this->ctx->clipInPlace;
        $this->ctx->clipInPlace = $clipInPlace;
        $this->ctx->fitsPage = $this->fitsPage;
        try {
            return $this->ctx->scaledBy($this->scale, fn (): LayoutResult => $this->inRegion(Region::Body, fn (): LayoutResult => $this->engine->layout($body, $root, new Constraints($contentWidth / $this->scale, $bodyHeight / $this->scale, true), $token, pathName: 'body')));
        } finally {
            $this->ctx->clipInPlace = $was;
            $this->ctx->fitsPage = false;
        }
    }

    private static function progressed(LayoutResult $res, ?BreakToken $token): bool
    {
        if ($res->status === Status::Complete) {
            return $res->fragment !== null;
        }
        return $res->status === Status::Partial && $res->fragment !== null && $res->token != $token;
    }

    /** Whether the rest of the body makes progress in a body of this height, without clipping anything in place. */
    private function fits(Node|Component $body, ComputedStyle $root, float $contentWidth, float $bodyHeight, ?BreakToken $token): bool
    {
        $failure = $this->ctx->lastFailurePath;
        $res = $this->layoutBody($body, $root, $contentWidth, $bodyHeight, $token, clipInPlace: false);
        $this->ctx->setLastFailurePath($failure);
        return self::progressed($res, $token);
    }

    private static function slotName(string $band, PageVariant $v): string
    {
        return match ($v) {
            PageVariant::Default => $band,
            PageVariant::First => 'first-' . $band,
            PageVariant::Even => 'even-' . $band,
        };
    }

    private static function clipTo(Fragment $f, float $height): Fragment
    {
        $clip = new Fragment($f->width, $height);
        $clip->clip = [0.0, 0.0, $f->width, $height];
        $clip->addChild(0.0, 0.0, $f);
        return $clip;
    }

    /**
     * Each place, laid out once and put with its anchor at its point on the page.
     *
     * @return list<array{x: float, y: float, fragment: Fragment}>
     */
    private function overlay(Page $page, ComputedStyle $root, float $w, float $h): array
    {
        $layers = [];
        $this->ctx->pushPath('overlay');
        $this->ctx->tagOverlay = $this->ctx->tagged;
        try {
            foreach ($page->overlayPlaces() as $i => $place) {
                $box = View::make(...$place->children());
                $given = $place->boxWidth();
                $width = $given === null
                    ? min($w, $this->engine->intrinsic($box, $root)['max'])
                    : max(0.0, self::resolve($given, $w));
                $fragment = $this->inRegion(Region::Overlay, fn (): ?Fragment => $this->withoutBookmarks(fn (): ?Fragment => $this->engine->layout($box, $root, new Constraints($width, null, true), pathName: sprintf('place[%d]', $i))->fragment));
                if ($fragment === null) {
                    continue;
                }
                $anchor = $place->anchorPoint();
                $layers[] = [
                    'x' => self::resolve($place->x(), $w) - $anchor->across() * $fragment->width,
                    'y' => self::resolve($place->y(), $h) - $anchor->down() * $fragment->height,
                    'fragment' => $fragment,
                ];
            }
        } finally {
            $this->ctx->tagOverlay = false;
            $this->ctx->popPath();
        }

        return $layers;
    }

    /**
     * The layers with each fragment wrapped in an artifact, so a tagged PDF keeps them as page furniture.
     *
     * @param list<array{x: float, y: float, fragment: Fragment}> $layers
     * @return list<array{x: float, y: float, fragment: Fragment}>
     */
    private static function asArtifact(array $layers): array
    {
        $out = [];
        foreach ($layers as $i => $layer) {
            $wrap = new Fragment($layer['fragment']->width, $layer['fragment']->height);
            $wrap->tag = Tag::artifact(sprintf('overlay[%d]', $i), Tag::BACKGROUND);
            $wrap->addChild(0.0, 0.0, $layer['fragment']);
            $out[] = ['x' => $layer['x'], 'y' => $layer['y'], 'fragment' => $wrap];
        }

        return $out;
    }

    private static function resolve(Length|Percent $v, float $basis): float
    {
        return $v instanceof Percent ? $v->resolve($basis) : $v->points;
    }

    /**
     * A header or footer band. Without $report it is laid out quietly, as it may never be rendered;
     * the second value is false when that held back a report or throw, so it is not to be kept.
     *
     * @param list<\Quoin\Node|\Quoin\Component> $nodes
     * @return array{?Fragment, bool}
     */
    private function bandSlot(array $nodes, ComputedStyle $root, float $width, string $pathName, bool $report): array
    {
        if ($report) {
            return [$this->slot($nodes, $root, $width, $pathName), true];
        }
        return $this->ctx->quietly(fn (): ?Fragment => $this->slot($nodes, $root, $width, $pathName));
    }

    /** @param list<\Quoin\Node|\Quoin\Component> $nodes */
    private function slot(array $nodes, ComputedStyle $root, float $width, string $pathName): ?Fragment
    {
        if ($nodes === []) {
            return null;
        }
        // The slot names are the region names.
        $region = Region::from($pathName);
        $column = Column::make(...$nodes);
        $this->ctx->styles->wrapper($column);
        return $this->inRegion($region, fn (): ?Fragment => $this->withoutBookmarks(fn (): ?Fragment => $this->engine->layout($column, $root, new Constraints($width, null, true), pathName: $pathName)->fragment));
    }

    /**
     * @template T
     * @param \Closure(): T $layout
     * @return T
     */
    private function inRegion(Region $region, \Closure $layout): mixed
    {
        // Only the body goes on to a next page.
        return $this->ctx->inRegion($region, $region === Region::Body ? $layout : fn (): mixed => $this->ctx->onOnePage($layout));
    }

    /**
     * Repeating bands would add the same bookmark or anchor on every page.
     *
     * @param \Closure(): ?Fragment $layout
     */
    private function withoutBookmarks(\Closure $layout): ?Fragment
    {
        $was = [$this->ctx->bookmarks, $this->ctx->anchors];
        $this->ctx->bookmarks = false;
        $this->ctx->anchors = false;
        try {
            return $layout();
        } finally {
            [$this->ctx->bookmarks, $this->ctx->anchors] = $was;
        }
    }
}
