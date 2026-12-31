<?php

declare(strict_types=1);

namespace Quoin\Layout;

use Quoin\{Image, Node, OverflowMode, PdfPage, View};
use Quoin\Backend\{Backend, ImageHandle, PdfPageHandle, PdfPageLoader};
use Quoin\Exception\UnsupportedFeature;
use Quoin\Export\{FidelityLevel, FidelityReport};
use Quoin\Page;
use Quoin\Style\{ComputedStyle, PageThemes, StyleResolver, Theme};
use Quoin\Text\{FontRegistry, Itemizer, SvgFonts};
use Quoin\Toc\TocIndex;
use Quoin\Value\{Length, Percent};
use Quoin\Tree\{NodePath, Region};

/**
 * Shared state for one layout run: fonts, theme, images, warnings, the
 * current node path and the overflow mode.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class LayoutContext
{
    /** @var list<string|array{Node, ?ComputedStyle, ?int}> the path's segments; a node's is named only when the path is read (NodePath::segment()) */
    private array $path = [];
    /** @var \SplObjectStorage<Theme, Itemizer> one per theme, which the itemizer reads span styles from */
    private \SplObjectStorage $itemizers;
    /** Open lists by kind, for depth-dependent markers. */
    private int $orderedLists = 0;
    private int $unorderedLists = 0;
    /** @var array<string, true> warnings already reported through warnOnce(), by path and message */
    private array $warned = [];
    /** @var array<string, PdfPageHandle> by source, page and password */
    private array $pdfPages = [];

    /** @var array<string, ImageHandle> */
    private array $images = [];
    /** @var array<string, SvgFonts> by family */
    private array $svgFonts = [];
    /** Path of the deepest node that returned DoesNotFit under fresh constraints; the paginator resets it. */
    public private(set) ?string $lastFailurePath = null;
    /** The region being laid out; the paginator sets it around each call. Body unless it says otherwise. */
    public Region $region = Region::Body;
    /** On to link each fragment to the node it came from (PowerPoint export). */
    public bool $traceSources = false;
    /** On to give fragments structure roles (tagged PDF). */
    public bool $tagged = false;
    /** True while the first page's overlay is laid out when tagging: its content is tagged like the body's, not an artifact. */
    public bool $tagOverlay = false;
    /** True while a table header row's cells are laid out; read only when tagging. */
    public bool $inHeaderRow = false;
    /** @var list<array{node: Node, style: ComputedStyle, width: ?float, from: ?WidthFrom}> every node being laid out, outermost first, the current one last */
    private array $stack = [];
    /** @var \SplObjectStorage<Node, mixed>|null */
    private ?\SplObjectStorage $captions = null;
    /** Stack index of the region root while inRegion() runs, or null outside it. */
    private ?int $rootIndex = null;
    /** Off while laying out headers, footers and backgrounds, which repeat on every page. */
    public bool $bookmarks = true;
    /** Off while laying out repeating bands, like $bookmarks. */
    public bool $anchors = true;
    /** The headings the document's tables of contents list; empty when there is none. */
    public TocIndex $toc;
    /** Off for a trial layout that must not clip a too-tall node in place (Clip mode), so the paginator can try the next page instead. */
    public bool $clipInPlace = true;
    /** Whether the page being laid out has a fitContent(). */
    public bool $fitsPage = false;
    /**
     * What fitContent() scales the content being laid out by afterwards, the page's first, each with how many nodes were
     * open around it.
     *
     * @var list<array{float, int}>
     */
    private array $scales = [];
    /** On while laying out content that has to stay on one page: page and column breaks in it are left out. */
    public private(set) bool $onePage = false;
    /** Off for Word, which lays the content out itself and keeps it at full size. */
    public bool $fitContent = true;
    /**
     * On for a layout that only needs to know where blocks land, such as Word export's table of contents page numbers.
     * Text runs are placed without re-measuring merged runs for kerning across words, and highlights, underlines and
     * links are not drawn. Line breaks and heights are the same as a full layout's; text run x positions are approximate,
     * so nothing may size or break from them.
     */
    public bool $measureOnly = false;
    /** Strict export: content the PDF would drop, such as characters no font has, throws `UnsupportedFeature`. */
    public bool $strict = false;
    /** On inside quietly(). */
    public private(set) bool $quiet = false;
    private bool $heldBack = false;
    /** On inside trial(): warnings, fidelity notes and failure paths are discarded. */
    public private(set) bool $muted = false;
    /** @var array<string, array{string, string, array<string, true>}> missing characters by node path and feature, until flushGlyphNotes() */
    private array $glyphNotes = [];
    public private(set) StyleResolver $styles;
    /** The theme of each page; when set, usePage() switches to the page's theme. */
    public ?PageThemes $themes = null;

    public function __construct(
        public readonly FontRegistry $fonts,
        public private(set) Theme $theme,
        public readonly Backend $backend,
        public readonly OverflowMode $overflow,
        private readonly ?\Closure $onWarning,
        /** @var list<string> */
        private readonly array $fallbackFamilies = [],
        /** The format named in fidelity reports from layout. */
        public readonly string $format = 'pdf',
    ) {
        $this->styles = new StyleResolver($theme);
        $this->itemizers = new \SplObjectStorage();
        $this->toc = TocIndex::empty();
    }

    /** The theme's root style, computed once per layout run so memoized child styles are shared across pages. */
    public function rootStyle(): ComputedStyle
    {
        return $this->styles->root();
    }

    /** Lays out with the page's theme from here on; the same Theme object as before keeps its resolver and itemizer. No-op without page themes. */
    public function usePage(Page $page): void
    {
        if ($this->themes === null) {
            return;
        }
        $this->theme = $this->themes->theme($page);
        $this->styles = $this->themes->styles($page);
    }

    public function itemizer(): Itemizer
    {
        // Strict mode checks text on the painted pages (PageLayout), so a header laid out only to measure it never throws.
        // A weak reference, so the context and its itemizers form no cycle: the export's caches are freed when it returns.
        $self = \WeakReference::create($this);
        return $this->itemizers[$this->theme] ??= new Itemizer($this->fonts, static function (string $msg, string $run = '') use ($self): void {
            // The context outlives its itemizers; if that ever changes, fail loudly rather than drop the warning.
            ($self->get() ?? throw new \LogicException('A warning arrived after its layout context was freed.'))->droppedGlyphs($msg, $run);
        }, $this->fallbackFamilies, $this->theme, $this->styles);
    }

    /** SVG text with characters no font has prints empty boxes: content the PDF drops, so strict mode throws. */
    private function missingGlyphs(string $msg): void
    {
        if ($this->strict) {
            throw UnsupportedFeature::from(new FidelityReport(
                FidelityLevel::Dropped,
                $this->format,
                lcfirst($msg) . ' (register a fallback font that has them)',
                $this->path(),
            ));
        }
    }

    /**
     * Runs $fn for a layout that may never be rendered (the paginator's look-ahead at later headers
     * and footers): a table too wide for its box neither throws nor reports. The second value is
     * false when that held something back, so the caller lays it out again if it is rendered.
     *
     * @template T
     * @param \Closure(): T $fn
     * @return array{T, bool}
     */
    public function quietly(\Closure $fn): array
    {
        [$quiet, $held] = [$this->quiet, $this->heldBack];
        $this->quiet = true;
        $this->heldBack = false;
        try {
            $result = $fn();
            return [$result, !$this->heldBack];
        } finally {
            $this->quiet = $quiet;
            $this->heldBack = $held;
        }
    }

    /**
     * Runs $fn for a layout whose result may be thrown away (a column flow trying heights): nothing it
     * reports is kept, whether a warning, a fidelity note or the failure path, and a too-tall node is not
     * clipped in place.
     *
     * @template T
     * @param \Closure(): T $fn
     * @param ?bool $clean set to false when a report or throw was held back
     * @return T
     */
    public function trial(\Closure $fn, ?bool &$clean = null): mixed
    {
        [$muted, $clip] = [$this->muted, $this->clipInPlace];
        $this->muted = true;
        $this->clipInPlace = false;
        try {
            [$result, $clean] = $this->quietly($fn);
            return $result;
        } finally {
            $this->muted = $muted;
            $this->clipInPlace = $clip;
        }
    }

    /**
     * Runs $fn for a layout that has no next page to go on to, such as a header row or a row with a fixed height:
     * page and column breaks in it are left out, so what follows them stays.
     *
     * @template T
     * @param \Closure(): T $fn
     * @return T
     */
    public function onOnePage(\Closure $fn): mixed
    {
        $was = $this->onePage;
        $this->onePage = true;
        try {
            return $fn();
        } finally {
            $this->onePage = $was;
        }
    }

    /** Inside quietly(): notes that a report or throw was held back. */
    public function holdBack(): void
    {
        $this->heldBack = true;
    }

    /**
     * Reports content the output drops at the current path, once per path and feature; strict mode throws.
     *
     * @throws UnsupportedFeature in strict mode
     */
    public function dropped(string $feature): void
    {
        if ($this->strict && !$this->muted) {
            throw UnsupportedFeature::from(new FidelityReport(FidelityLevel::Dropped, $this->format, $feature, $this->path()));
        }
        $this->note(FidelityLevel::Dropped, $feature);
    }

    /**
     * Tagged PDF: an image or drawing with no alt text and no decorative mark. Warns once per path; strict mode throws.
     *
     * @throws \Quoin\Exception\InvalidStructure in strict mode
     */
    public function missingAlt(string $what): void
    {
        $message = sprintf(
            "%s has no alt text, so a tagged PDF treats it as decorative and a screen reader skips it. Describe it with ->alt('…') (the alt attribute in Blade and markup), or mark it decorative on purpose with ->alt('').",
            $what,
        );
        if ($this->strict && !$this->muted) {
            throw new \Quoin\Exception\InvalidStructure(sprintf('[%s] %s', $this->path(), $message));
        }
        $this->warnOnce($message);
    }

    /** Reports a fidelity approximation at the current path, once per path and feature. */
    public function approximated(string $feature): void
    {
        $this->note(FidelityLevel::Approximated, $feature);
    }

    /**
     * Characters no font has are left out of the PDF's text. The characters are gathered per node and feature while it
     * is laid out and reported by flushGlyphNotes() as one `dropped` note naming them. D9: only formats that draw with
     * the registered fonts (PDF and SVG) report this; Word and browsers fall back to their own fonts. Strict mode
     * throws from the painted pages (PageLayout) instead.
     */
    public function droppedGlyphs(string $feature, string $chars = '', ?string $path = null): void
    {
        if (!in_array($this->format, ['pdf', 'svg'], true) || $this->muted || $this->onWarning === null) {
            return;
        }
        $chars = str_replace("\u{FFFD}", '', $chars); // drawn from the bundled math font, never missing
        if ($chars === '') {
            return;
        }
        $path ??= $this->path();
        $key = $path . "\0" . $feature;
        $this->glyphNotes[$key] ??= [$path, $feature, []];
        foreach (mb_str_split($chars, 1, 'UTF-8') as $ch) {
            $this->glyphNotes[$key][2][$ch] = true;
        }
    }

    /** Reports the gathered missing characters, one note per node and feature; call once after layout. */
    public function flushGlyphNotes(): void
    {
        $notes = $this->glyphNotes;
        $this->glyphNotes = [];
        foreach ($notes as [$path, $feature, $chars]) {
            $this->emit(new FidelityReport(FidelityLevel::Dropped, $this->format, sprintf('%s ("%s")', $feature, implode('', array_map('strval', array_keys($chars)))), $path));
        }
    }

    private function note(FidelityLevel $level, string $feature): void
    {
        if ($this->muted || $this->onWarning === null) {
            return;
        }
        $path = $this->path();
        $key = "\0" . $level->name . "\0" . $path . "\0" . $feature;
        if (isset($this->warned[$key])) {
            return;
        }
        $this->warned[$key] = true;
        $this->emit(new FidelityReport($level, $this->format, $feature, $path));
    }

    private function emit(FidelityReport $report): void
    {
        \assert($this->onWarning !== null);
        $r = new \ReflectionFunction($this->onWarning);
        $r->getNumberOfParameters() === 1 && !$r->isVariadic()
            ? ($this->onWarning)($report->message())
            : ($this->onWarning)($report->message(), $report);
    }

    /** $withPath false: the message already names its node. */
    public function warn(string $msg, bool $withPath = true): void
    {
        if ($this->muted || $this->onWarning === null) {
            return;
        }
        $path = $withPath ? $this->path() : '';
        ($this->onWarning)($path === '' ? $msg : sprintf('[%s] %s', $path, $msg));
    }

    /** Like warn(), but a message already reported for the same path is not repeated, as when a trial layout is run again. */
    public function warnOnce(string $msg, bool $withPath = true): void
    {
        $key = ($withPath ? $this->path() : '') . "\0" . $msg;
        if ($this->muted || isset($this->warned[$key])) {
            return;
        }
        $this->warned[$key] = true;
        $this->warn($msg, $withPath);
    }

    /** $name may carry a sibling index, e.g. "view[2]". */
    public function pushPath(string $name): void
    {
        $this->path[] = $name;
    }

    /** Pushes a node's segment of the path, named only if the path is read (NodePath::segment()). */
    public function pushNodePath(Node $node, ?ComputedStyle $style, ?int $index): void
    {
        $this->path[] = [$node, $style, $index];
    }

    public function popPath(): void
    {
        array_pop($this->path);
    }

    /** @internal LayoutEngine only: the node being laid out, after its style is resolved. */
    public function pushNode(Node $node, ComputedStyle $style, ?Constraints $c = null): void
    {
        $this->stack[] = ['node' => $node, 'style' => $style, 'width' => $c?->width, 'from' => $c?->from];
    }

    /** @internal */
    public function popNode(): void
    {
        array_pop($this->stack);
    }

    /**
     * Runs $fn with the region set; the first node laid out inside is the region's root (the body View,
     * a header or footer column, the background), which ancestors() and lineage() leave out.
     *
     * @template T
     * @param \Closure(): T $fn
     * @return T
     */
    public function inRegion(Region $region, \Closure $fn): mixed
    {
        $was = [$this->region, $this->rootIndex];
        $this->region = $region;
        $this->rootIndex = count($this->stack);
        try {
            return $fn();
        } finally {
            [$this->region, $this->rootIndex] = $was;
        }
    }

    /**
     * The nodes around the one being laid out, from just below the region root to its parent: what a
     * layouter needs to judge itself. Outside inRegion() (a direct engine call) nothing is dropped.
     *
     * @return list<array{node: Node, style: ComputedStyle}>
     */
    public function ancestors(): array
    {
        return array_slice($this->lineage(), 0, -1);
    }

    /**
     * Runs $fn for content laid out in a space larger by 1/$by, to be scaled by $by afterwards.
     *
     * @template T
     * @param \Closure(): T $fn
     * @return T
     */
    public function scaledBy(float $by, \Closure $fn): mixed
    {
        if ($by === 1.0) {
            return $fn();
        }
        $was = $this->scales;
        $this->scales[] = [$by, count($this->stack)];
        try {
            return $fn();
        } finally {
            $this->scales = $was;
        }
    }

    /** What a size in the content being laid out is multiplied by in the end. */
    public function scale(): float
    {
        return (float) array_product(array_column($this->scales, 0));
    }

    /**
     * The width a picture may take in a box this wide, and is a percentage of. While fitContent() scales the content
     * around it, a box that takes its width from the page is wider by as much, so a picture filling it would come out as
     * large as before: it gets the box's width at full size. A width that comes from the content is the same at any scale.
     */
    public function pictureWidth(float $available, ComputedStyle $style): float
    {
        if ($this->scales === []) {
            return $available;
        }
        $last = count($this->stack) - 1;
        // What a width here is at full size: $by of a share, $all of a width that is a share in part; no more than $most.
        [$by, $all, $most, $room] = [1.0, 1.0, \INF, \INF];
        foreach ($this->stack as $i => ['style' => $s, 'width' => $width, 'from' => $from]) {
            foreach ($this->scales as [$scale, $depth]) {
                if ($depth === $i) {
                    $by *= $scale;
                    $all *= $scale;
                }
            }
            if ($from === WidthFrom::Content || $from === WidthFrom::Both) {
                $most = min($most, $room);
                $all = $from === WidthFrom::Both ? $all : 1.0;
                $by = 1.0;
            } elseif ($from === null && $i < $last && $width !== null && ($s->width instanceof Length || ($s->maxWidth instanceof Length && $s->maxWidth->points < $width))) {
                [$by, $all, $most] = [1.0, 1.0, \INF];
            }
            $room = $width === null ? $room : BoxGeometry::contentWidth($s, $width) * $by;
        }
        $share = $style->width instanceof Percent || $style->maxWidth instanceof Percent;

        return min($available * ($share ? $all : $by), $most);
    }

    /** How many fitContent()s there are around the box being laid out, the page's included. */
    public function fitsAround(): int
    {
        $around = array_filter(array_slice($this->stack, 0, -1), static fn (array $at): bool => $at['node'] instanceof View && $at['node']->contentFit() !== null);

        return count($around) + ($this->fitsPage ? 1 : 0);
    }

    /**
     * Like ancestors() but ending with the node being laid out: what a layouter needs to judge its own
     * children, which are not pushed until they are laid out.
     *
     * @return list<array{node: Node, style: ComputedStyle}>
     */
    public function lineage(): array
    {
        return array_slice($this->stack, $this->rootIndex === null ? 0 : $this->rootIndex + 1);
    }

    /** Marks a Text as a caption (a contents list's title), which a tagged PDF gives the Caption role. */
    public function markCaption(Node $node): void
    {
        $this->captions ??= new \SplObjectStorage();
        $this->captions->offsetSet($node);
    }

    public function isCaption(Node $node): bool
    {
        return $this->captions !== null && $this->captions->offsetExists($node);
    }

    public function path(): string
    {
        $names = [];
        foreach ($this->path as $i => $segment) {
            // Named once: a table of contents reads the path at every node.
            $names[] = $this->path[$i] = is_string($segment) ? $segment : NodePath::segment(...$segment);
        }
        return implode(' > ', $names);
    }

    /** Opens a list; returns its 1-based depth among open lists of the same kind. */
    public function enterList(bool $ordered): int
    {
        return $ordered ? ++$this->orderedLists : ++$this->unorderedLists;
    }

    public function leaveList(bool $ordered): void
    {
        if ($ordered) {
            $this->orderedLists = max(0, $this->orderedLists - 1);
        } else {
            $this->unorderedLists = max(0, $this->unorderedLists - 1);
        }
    }

    public function setLastFailurePath(?string $path): void
    {
        if ($this->muted) {
            return;
        }
        $this->lastFailurePath = $path;
    }

    /**
     * @throws \Quoin\Exception\PdfUnreadable
     * @throws \LogicException when the backend cannot draw pages of other PDFs
     */
    public function pdfPage(PdfPage $node): PdfPageHandle
    {
        $backend = $this->backend;
        if (!$backend instanceof PdfPageLoader) {
            throw new \LogicException(sprintf('%s cannot draw pages of other PDFs; use the default PhpPdfBackend.', $backend::class));
        }
        $source = $node->source();
        $key = $source['kind'] . ':' . sha1($source['value']) . ':' . $node->pageNumber() . ':' . sha1($node->password());

        return $this->pdfPages[$key] ??= $node->load($backend);
    }

    public function image(Image $node): ImageHandle
    {
        $source = $node->source();
        $value = $source['value'];
        if ($source['kind'] === 'file') {
            return $this->images['file:' . $value] ??= $this->backend->loadImageFile($value);
        }
        return $this->images['bytes:' . sha1($value)] ??= $this->backend->loadImageBytes($value);
    }

    /** Fonts for SVG text drawn in an element of this style; warnings name the element's path. */
    public function svgFonts(ComputedStyle $style): SvgFonts
    {
        $self = \WeakReference::create($this); // no cycle, as in itemizer()
        $path = $this->path(); // the glyphs are resolved when the page is painted, long after layout left this node
        return $this->svgFonts[strtolower($style->fontFamily) . "\0" . $path] ??= new SvgFonts($this->fonts, $style->fontFamily, $this->fallbackFamilies, static function (string $msg, string $text = '') use ($self, $path): void {
            $ctx = $self->get() ?? throw new \LogicException('A warning arrived after its layout context was freed.');
            $ctx->missingGlyphs($msg);
            $ctx->droppedGlyphs('missing glyphs in SVG text', $text, $path);
        });
    }

    public function resolveStyle(Node $node, ComputedStyle $parent): ComputedStyle
    {
        return $this->styles->resolve($node, $parent);
    }
}
