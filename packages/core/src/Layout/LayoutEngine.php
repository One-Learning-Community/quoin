<?php

declare(strict_types=1);

namespace Quoin\Layout;

use Quoin\{ColumnBreak, Component, Equation, Image, Link, ListItem, ListNode, Node, OverflowMode, PageBreak, PageNumber, PdfPage, Place, QrCode, Spacer, Svg, Table, TableCell, TableRow, Text, Toc, View};
use Quoin\Exception\{InvalidStructure, InvalidValue, UnknownAttribute};
use Quoin\Paint\{Anchor, Bookmark, Tag};
use Quoin\Style\{ComputedStyle, Direction, StyleName};
use Quoin\Toc\{HeadingText, TocLine};
use Quoin\Tree\{Expander, NodePath, Region};
use Quoin\Support\{AltText, Fit};
use Quoin\Value\Auto;

/**
 * Dispatches nodes to their layouters. Expands Components, resolves the
 * node's computed style and maintains the context's node path.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class LayoutEngine
{
    /** @var array<class-string<Node>, Layouter> */
    private array $layouters = [];

    /**
     * Intrinsic sizes memoized per node and parent style (by identity) for this
     * engine's layout run. Nodes are immutable and their computed style is a
     * function of node and parent, so the sizes are too.
     *
     * @var \SplObjectStorage<Node, \SplObjectStorage<ComputedStyle, array{min: float, max: float}>>
     */
    private \SplObjectStorage $intrinsics;
    /** @var \SplObjectStorage<Node, \SplObjectStorage<ComputedStyle, array{min: float, max: float}>> the same while sizes are measured as if text breaks anywhere */
    private \SplObjectStorage $anywhereIntrinsics;
    private bool $anywhere = false;
    /** @var \SplObjectStorage<Node, array<array-key, array{float, bool, ?ComputedStyle}>> the scale fitContent() found, by the space it was given */
    private \SplObjectStorage $fits;
    /** @var \SplObjectStorage<ComputedStyle, array<array-key, ComputedStyle>> framed() */
    private \SplObjectStorage $frames;
    /** @var \SplObjectStorage<Node, 0|1|2> what a box holds, by box; see BlockLayouter::whatBoxHolds() */
    private \SplObjectStorage $breakOnly;
    /** @var \SplObjectStorage<Component, Node> components rendered ahead of their layout, which takes them from here */
    private \SplObjectStorage $ahead;

    private readonly BlockLayouter $block;
    private readonly FlexLayouter $flex;
    private readonly TableLayouter $table;
    private readonly ColumnFlowLayouter $columnFlow;

    public function __construct(private readonly LayoutContext $ctx)
    {
        $this->intrinsics = new \SplObjectStorage();
        $this->anywhereIntrinsics = new \SplObjectStorage();
        $this->fits = new \SplObjectStorage();
        $this->frames = new \SplObjectStorage();
        $this->breakOnly = new \SplObjectStorage();
        $this->ahead = new \SplObjectStorage();
        $this->block = new BlockLayouter();
        $this->flex = new FlexLayouter();
        $this->columnFlow = new ColumnFlowLayouter();
        $leaf = new LeafLayouter();
        $this->layouters[Text::class] = new TextLayouter();
        $this->layouters[Link::class] = new LinkLayouter($this->block);
        $this->layouters[Image::class] = new ImageLayouter();
        $this->layouters[QrCode::class] = new QrCodeLayouter();
        $this->layouters[Equation::class] = new EquationLayouter();
        $this->layouters[Svg::class] = new SvgLayouter();
        $this->layouters[PdfPage::class] = new PdfPageLayouter();
        $this->layouters[Place::class] = new PlaceLayouter();
        $this->table = new TableLayouter($this->block);
        $this->layouters[Table::class] = $this->table;
        $this->layouters[TableCell::class] = $this->table;
        $this->layouters[Spacer::class] = $leaf;
        $this->layouters[PageBreak::class] = $leaf;
        $this->layouters[ColumnBreak::class] = $leaf;
        $this->layouters[PageNumber::class] = $leaf;
        $this->layouters[ListNode::class] = new ListLayouter();
        $this->layouters[MarkedItem::class] = new MarkedItemLayouter();
        $toc = new TocLayouter($this->block);
        $this->layouters[Toc::class] = $toc;
        $this->layouters[TocLine::class] = $toc;
    }

    public function blockLayouter(): BlockLayouter
    {
        return $this->block;
    }

    public function flexLayouter(): FlexLayouter
    {
        return $this->flex;
    }

    public function tableLayouter(): TableLayouter
    {
        return $this->table;
    }

    /** Renders components down to a node, with the current page's theme for those that depend on it. */
    public function expand(Node|Component $node): Node
    {
        if ($node instanceof Component && isset($this->ahead[$node])) {
            // Rendered by expandAhead() for a look at what it holds: that render is the one laid out.
            $rendered = $this->ahead[$node];
            unset($this->ahead[$node]);
            return $rendered;
        }
        return Expander::expand($node, $this->ctx->theme);
    }

    /**
     * Renders a component to look at what it holds before it is laid out. The next expand() of it returns
     * this render, so looking ahead does not render it a second time.
     */
    public function expandAhead(Node|Component $node): Node
    {
        if ($node instanceof Node) {
            return $node;
        }
        return $this->ahead[$node] ??= Expander::expand($node, $this->ctx->theme);
    }

    /**
     * What is known of which boxes hold only breaks, kept for the whole layout (see forgetBoxes()): a box's answer comes
     * from the boxes in it, so asking again at each level of nesting, or on each page a box spans, would walk the same
     * boxes, and render the components in them, again.
     *
     * @return \SplObjectStorage<Node, 0|1|2>
     */
    public function breakOnlyBoxes(): \SplObjectStorage
    {
        return $this->breakOnly;
    }

    public function context(): LayoutContext
    {
        return $this->ctx;
    }

    /**
     * $index is the node's position among its siblings; it is shown in the
     * path, e.g. "column[2]". $pathName replaces the node's path segment
     * (the paginator names the page body "body").
     */
    public function layout(Node|Component $node, ComputedStyle $parent, Constraints $c, ?BreakToken $token = null, ?int $index = null, ?string $pathName = null): LayoutResult
    {
        $node = $this->expand($node);
        if ($pathName !== null) {
            $this->ctx->pushPath($pathName);
        } else {
            $this->ctx->pushNodePath($node, null, $index);
        }
        $pushed = false;
        try {
            $style = $this->enter($node, $parent, $index, $pathName);
            $this->ctx->pushNode($node, $style, $c);
            $pushed = true;
            $layouter = $this->layouterFor($node, $style);
            $own = $style;
            [$result, $style, $scale] = $this->fitted($layouter, $node, $parent, $own, $c, $token);
            $this->tag($result, $node, $pathName, $index);
            if ($this->ctx->traceSources && $result->fragment !== null) {
                // A layouter that hands on its child's fragment keeps the child as the source.
                $result->fragment->source ??= new Source($node, $style, $this->ctx->path(), $token !== null, $result->status === Status::Partial, scale: $scale);
            }
            if ($token === null && $this->ctx->bookmarks && $result->fragment !== null) {
                $bookmark = self::bookmark($node, $style);
                if ($bookmark !== null) {
                    $result->fragment->addOp($bookmark);
                }
            }
            if ($token === null && $this->ctx->anchors && $this->ctx->toc->hasToc() && $result->fragment !== null) {
                $entry = $this->ctx->toc->forKey($this->ctx->path());
                if ($entry !== null) {
                    $result->fragment->addOp(new Anchor($entry->destination, 0.0, 0.0));
                }
            }
            if ($result->status === Status::DoesNotFit && $c->fresh) {
                $clipped = $c->height !== null && $this->ctx->overflow === OverflowMode::Clip && $this->ctx->clipInPlace
                    ? $this->clipped($layouter, $node, $parent, $own, $c, $token)
                    : null;
                if ($clipped !== null) {
                    $this->tag($clipped, $node, $pathName, $index);
                    return $clipped;
                }
                $this->recordFailure();
            }
            return $result;
        } finally {
            if ($pushed) {
                $this->ctx->popNode();
            }
            $this->ctx->popPath();
        }
    }

    /**
     * A page is done: drops the caches that only spare work within a page, the measured sizes and
     * broken lines of everything laid out so far. Content laid out again later (a repeated table
     * header, the rest of a split row) is measured again, with the same result. Keeping them for a
     * whole long document held most of its layout memory.
     */
    public function pageDone(): void
    {
        $this->intrinsics = new \SplObjectStorage();
        $this->anywhereIntrinsics = new \SplObjectStorage();
        $this->fits = new \SplObjectStorage();
        $this->frames = new \SplObjectStorage();
        foreach ($this->layouters as $layouter) {
            if ($layouter instanceof TextLayouter) {
                $layouter->forgetLines();
            }
        }
    }

    /**
     * Forgets what is known of which boxes hold only breaks. That answer depends on the node tree and on what
     * Component::render() returns, which takes no context, and on the page's theme: so it is kept for all the pages
     * laid out with one theme, and dropped when the theme can change (a new page template) or a layouter is replaced.
     * The scale fitContent() tries, and the widths a column flow tries, do not change it: it reads only whether the
     * padding, border, margin and minimum height are zero, and the direction, none of which a scale or a width turns on or off.
     */
    public function forgetBoxes(): void
    {
        $this->breakOnly = new \SplObjectStorage();
        $this->ahead = new \SplObjectStorage();
    }

    /**
     * Test seam and extension point: lays out $class nodes with $layouter.
     *
     * @param class-string<Node> $class
     */
    public function register(string $class, Layouter $layouter): void
    {
        $this->layouters[$class] = $layouter;
        $this->intrinsics = new \SplObjectStorage();
        $this->anywhereIntrinsics = new \SplObjectStorage();
        $this->fits = new \SplObjectStorage();
        $this->frames = new \SplObjectStorage();
        $this->forgetBoxes();
    }

    /**
     * Lays the node out, at the scale its fitContent() needs: in a space larger by as much, and then brought back to
     * size. The box itself keeps its size, so its style is enlarged first. Returns the style it ended up with, and the scale.
     *
     * @return array{LayoutResult, ComputedStyle, float}
     */
    private function fitted(Layouter $layouter, Node $node, ComputedStyle $parent, ComputedStyle $style, Constraints $c, ?BreakToken $token): array
    {
        $fit = ($node instanceof Text || $node instanceof View) && $this->ctx->fitContent ? $node->contentFit() : null;
        $scale = 1.0;
        if ($fit !== null) {
            [$scale, $minimum] = $this->scaleFor($fit, $layouter, $node, $parent, $style, $c);
            if ($minimum && $node instanceof Text) {
                // A layout that may never be rendered, such as of a later page's header, reports nothing.
                $this->ctx->quiet && !$this->ctx->muted ? $this->ctx->holdBack() : $this->ctx->approximated(sprintf('text longer than %s at the smallest scale Text::fitContent() may use (%s), written on more', $fit->lines === 1 ? '1 line' : $fit->lines . ' lines', round($scale, 3)));
            }
        }
        if ($scale === 1.0) {
            return [$layouter->layout($node, $style, $c, $token, $this), $style, 1.0];
        }
        $frame = $this->framed($style, $scale);
        $res = $this->ctx->scaledBy($scale, fn (): LayoutResult => $layouter->layout($node, $frame, $c->scaled(1 / $scale), $token, $this));
        if ($res->fragment !== null) {
            $f = Scaled::fragment($res->fragment, $scale, $frame->borderWidth);
            $res = $res->status === Status::Partial && $res->token !== null ? LayoutResult::partial($f, $res->token) : LayoutResult::complete($f);
        }

        return [$res, $style->filled($scale), $scale];
    }

    /** The style with its box enlarged for a layout at this scale: one instance, as the caches go by it. */
    private function framed(ComputedStyle $style, float $scale): ComputedStyle
    {
        $known = $this->frames[$style] ?? [];
        $known["$scale"] ??= $style->framed(1 / $scale);
        $this->frames[$style] = $known;

        return $known["$scale"];
    }

    /** $to is $from pinned to $width, no narrower than $from was found to fit: it has the same scale. */
    public function keepFit(Text $from, Text $to, float $width): void
    {
        foreach ($this->fits[$from] ?? [] as $key => $known) {
            if ($to !== $from && (float) $key <= $width + 1e-6) {
                $this->fits[$to] = ["$width" => [$known[0], $known[1], null]];
            }
        }
    }

    /**
     * How wide a text is that takes the width of its content, up to $slot: with fitContent(), what is left of its natural
     * width once it is scaled to fit $slot, so that a centered one is centered by its text.
     */
    public function fittedWidth(Text $text, ComputedStyle $parent, ComputedStyle $style, float $natural, float $slot, int $index): float
    {
        $fit = $this->ctx->fitContent ? $text->contentFit() : null;
        if ($fit === null || !$style->width instanceof Auto) {
            return min($natural, $slot);
        }
        $this->ctx->pushNodePath($text, $style, $index);
        try {
            [$scale, $minimum] = $this->scaleFor($fit, $this->layouterFor($text, $style), $text, $parent, $style, new Constraints($slot, null));
        } finally {
            $this->ctx->popPath();
        }
        $edges = $style->padding->horizontal() + $style->borderWidth->horizontal();
        $width = min($slot, ($natural - $edges) * $scale + $edges + 0.01);
        if (!$minimum && $width < $slot) {
            // Laid out at this width, it is to have the scale it was measured with.
            $known = $this->fits[$text] ?? [];
            $known["$width"] = [$scale, false, $style];
            $this->fits[$text] = $known;
        }

        return $width;
    }

    /**
     * The largest scale at which a text fits its lines or a box's content fits the box, and false; or the smallest one
     * allowed, and true.
     *
     * @return array{float, bool}
     */
    private function scaleFor(Fit $fit, Layouter $layouter, Text|View $node, ComputedStyle $parent, ComputedStyle $style, Constraints $c): array
    {
        if ($node instanceof View) {
            if ($style->height instanceof Auto && $style->maxHeight === null) {
                throw new InvalidStructure(sprintf('fitContent() on a box fits its content to the box\'s height, and this one has none (at %s). %s, or use Page::fitContent() to fit the page.', $this->ctx->path(), $node->columnSpec() === null ? 'Set a height or max-height' : 'Put the column flow in a box with a height, and give that box the fitContent()'));
            }
            if (BoxGeometry::explicitHeight($style, $c) === null && BoxGeometry::resolve($style->maxHeight, $c->definiteHeight) === null) {
                return [1.0, false]; // a share of a height that isn't known yet
            }
        }
        $key = $node instanceof Text ? "$c->width" : "$c->width|$c->definiteHeight";
        $known = $this->fits[$node][$key] ?? null;
        if ($known !== null && ($known[2] === null || $known[2] === $style)) {
            return [$known[0], $known[1]];
        }
        $least = $fit->minText === null ? null : TextSizes::leastIn($node, $parent, $fit->minText->points, $this->ctx->styles, $this->ctx->theme);
        $fitsAt = function (float $scale, bool &$small) use ($fit, $layouter, $node, $style, $c): bool {
            $frame = $this->framed($style, $scale);
            $space = (new Constraints($c->width, null, true, $c->definiteHeight, from: $c->from))->scaled(1 / $scale);
            if ($node instanceof Text) {
                // PowerPoint's font may run wider than this one, so a line made to fit there gets some room to spare.
                $spare = $this->ctx->format === 'pptx' && $scale < 1.0 ? 0.97 : 1.0;
                return !$layouter instanceof TextLayouter || $layouter->fitsLines($node, $frame, BoxGeometry::contentWidth($frame, $space->width) * $spare, $fit->lines, $this);
            }
            $res = $this->ctx->trial(fn (): LayoutResult => $this->ctx->scaledBy($scale, fn (): LayoutResult => $layouter->layout($node, $frame, $space, null, $this)), $clean);
            $small = $fit->minText !== null && $res->fragment !== null && TextSizes::tooSmall($res->fragment, $fit->minText->points, $scale);

            return $clean && $res->status === Status::Complete;
        };
        // A box inside others that fit their content is laid out again for each scale they try, so it tries fewer:
        // larger steps first, and then the ones in between.
        $by = $node instanceof Text ? 1 : min(8, 2 ** $this->ctx->fitsAround());
        $scale = 1.0;
        $fits = false;
        foreach ($fit->scales($least, $by) as $try) {
            $small = false;
            $fits = $fitsAt($try, $small);
            if ($small) {
                $fits = false;
                break;
            }
            $scale = $try;
            if ($fits) {
                break;
            }
        }
        for ($up = $by / 2; $fits && $scale < 1.0 && $up >= 1; $up /= 2) {
            $try = round($scale + $up * Fit::STEP, 4);
            $scale = $try < 1.0 && $fitsAt($try, $small) && !$small ? $try : $scale;
        }
        $known = $this->fits[$node] ?? [];
        $known[$key] = [$scale, !$fits, $style];
        $this->fits[$node] = $known;

        return [$scale, !$fits];
    }

    /**
     * Clip overflow: a node too tall for an empty page is laid out unbounded
     * and clipped to the space it was offered, so its siblings still flow.
     */
    private function clipped(Layouter $layouter, Node $node, ComputedStyle $parent, ComputedStyle $style, Constraints $c, ?BreakToken $token): ?LayoutResult
    {
        [$res, $style, $scale] = $this->fitted($layouter, $node, $parent, $style, $c->unbounded(), $token);
        if ($res->status !== Status::Complete || $res->fragment === null || $c->height === null) {
            return null;
        }
        if ($this->ctx->traceSources) {
            $res->fragment->source ??= new Source($node, $style, $this->ctx->path(), $token !== null, false, scale: $scale);
        }
        $f = new Fragment($c->width, min($res->fragment->height, $c->height));
        $f->clip = [0.0, 0.0, $c->width, $c->height];
        $f->addChild(0.0, 0.0, $res->fragment);
        $this->ctx->warn(sprintf('Content clipped: "%s" is taller than the available space.', $this->ctx->path()), withPath: false);
        return LayoutResult::complete($f);
    }

    /** Keeps an already recorded descendant failure: the deepest node is the useful one. */
    private function recordFailure(): void
    {
        $path = $this->ctx->path();
        $last = $this->ctx->lastFailurePath;
        if ($last !== null && str_starts_with($last, $path . ' > ')) {
            return;
        }
        $this->ctx->setLastFailurePath($path);
    }

    /**
     * Runs $fn with intrinsic sizes measured as if text may break anywhere (its widest letter per
     * line at least) and images, SVGs and PDF pages may scale down: the narrowest a box can get without its content
     * overflowing it, as with CSS overflow-wrap: anywhere. Fixed widths stay as they are.
     *
     * @template T
     * @param \Closure(): T $fn
     * @return T
     */
    public function breakingAnywhere(\Closure $fn): mixed
    {
        $was = $this->anywhere;
        $this->anywhere = true;
        try {
            return $fn();
        } finally {
            $this->anywhere = $was;
        }
    }

    /** True inside breakingAnywhere(). */
    public function breaksAnywhere(): bool
    {
        return $this->anywhere;
    }

    /** @return array{min: float, max: float} */
    public function intrinsic(Node|Component $node, ComputedStyle $parent, ?int $index = null): array
    {
        $node = $this->expand($node);
        $cache = $this->anywhere ? $this->anywhereIntrinsics : $this->intrinsics;
        $byParent = $cache[$node] ?? null;
        if ($byParent !== null && isset($byParent[$parent])) {
            return $byParent[$parent];
        }
        $this->ctx->pushNodePath($node, null, $index);
        try {
            $style = $this->enter($node, $parent, $index);
            // Pushed as in layout(), so a layouter can judge its placement while measuring.
            $this->ctx->pushNode($node, $style);
            try {
                $size = $this->layouterFor($node, $style)->intrinsic($node, $style, $this);
            } finally {
                $this->ctx->popNode();
            }
            if ($byParent === null) {
                /** @var \SplObjectStorage<ComputedStyle, array{min: float, max: float}> $byParent */
                $byParent = new \SplObjectStorage();
                $cache[$node] = $byParent;
            }
            $byParent[$parent] = $size;
            return $size;
        } finally {
            $this->ctx->popPath();
        }
    }

    /**
     * The node's intrinsic size with its own width left out: what its content needs, as for a flex item's
     * automatic minimum (CSS `min-width: auto`). A node with no width of its own is measured as usual.
     *
     * @return array{min: float, max: float}
     */
    public function contentIntrinsic(Node|Component $node, ComputedStyle $parent, ?int $index = null): array
    {
        $node = $this->expand($node);
        $this->ctx->pushNodePath($node, null, $index);
        try {
            $style = $this->enter($node, $parent, $index);
            if ($style->width instanceof Auto) {
                return $this->intrinsic($node, $parent, $index);
            }
            $auto = new ComputedStyle(...[...get_object_vars($style), 'width' => Auto::instance()]);

            $this->ctx->pushNode($node, $auto);
            try {
                return $this->layouterFor($node, $auto)->intrinsic($node, $auto, $this);
            } finally {
                $this->ctx->popNode();
            }
        } finally {
            $this->ctx->popPath();
        }
    }

    /** Computed style of a child node, with style errors reported at its path. */
    public function styleOf(Node $node, ComputedStyle $parent, ?int $index = null): ComputedStyle
    {
        $this->ctx->pushNodePath($node, null, $index);
        try {
            return $this->enter($node, $parent, $index);
        } finally {
            $this->ctx->popPath();
        }
    }

    /**
     * Resolves the node's style while a provisional path entry is pushed, so
     * style errors name the node, then renames the entry by computed direction.
     */
    private function enter(Node $node, ComputedStyle $parent, ?int $index, ?string $pathName = null): ComputedStyle
    {
        try {
            $style = $this->ctx->resolveStyle($node, $parent);
        } catch (UnknownAttribute | InvalidValue $e) {
            throw $e->within('at ' . $this->ctx->path());
        }
        if ($node instanceof View) {
            // Invalid column gaps throw here, on entering the view, as they did when its path segment was named eagerly.
            $node->columnSpec();
        }
        $this->ctx->popPath();
        if ($pathName !== null) {
            $this->ctx->pushPath($pathName);
        } else {
            $this->ctx->pushNodePath($node, $style, $index);
        }
        return $style;
    }

    /** Gives the result's fragment its structure role when tagging, unless a layouter already did. */
    private function tag(LayoutResult $result, Node $node, ?string $pathName, ?int $index): void
    {
        if ($this->ctx->tagged && $result->fragment !== null && $result->fragment->tag === null) {
            $result->fragment->tag = $this->tagFor($node, $pathName, $index);
        }
    }

    /** The structure role of a node's fragment, or null for none (its content joins the parent). */
    private function tagFor(Node $node, ?string $pathName, ?int $index): ?Tag
    {
        $key = $this->ctx->path();
        $region = $this->ctx->region;
        if ($region !== Region::Body && !($region === Region::Overlay && $this->ctx->tagOverlay)) {
            return Tag::artifact($key, match (true) {
                $region === Region::Background || $region === Region::Overlay => Tag::BACKGROUND,
                default => Tag::PAGINATION,
            });
        }
        if ($pathName === 'marker') {
            return new Tag('Lbl', $key);
        }
        if ($node instanceof PdfPage) {
            $this->ctx->dropped('the content of an imported PDF page from the tagged structure (it stays an artifact that a screen reader cannot see)');
        }
        return match (true) {
            // The contents list's title: tagged-PDF practice (ISO 32000-1 14.8.4.3) keeps a TOC to TOCI, TOC and Caption children.
            $node instanceof Text && $this->ctx->isCaption($node) => new Tag('Caption', $key),
            $node instanceof Text && ($node->isHtmlCode() || StyleName::leads($node->styleName(), 'pre')) => new Tag('Code', $key, attributes: ['O' => 'Layout', 'Placement' => 'Block']),
            $node instanceof Text => new Tag(($level = HeadingText::level($node)) !== null ? 'H' . min(6, $level) : 'P', $key),
            $node instanceof View && $node->structRoleName() !== null => new Tag($node->structRoleName(), $key, alt: $node->structAltText()),
            $node instanceof Toc => new Tag('TOC', $key),
            $node instanceof TocLine => new Tag('TOCI', $key),
            $node instanceof Link => new Tag('Link', $key),
            $node instanceof ListNode => new Tag('L', $key),
            $node instanceof MarkedItem => new Tag('LI', $key),
            $node instanceof Table => new Tag('Table', $key),
            $node instanceof TableCell => $this->cellTag($node, $key, $index),
            $node instanceof Image => ($alt = AltText::spoken($node)) !== ''
                ? new Tag('Figure', $key, alt: $alt)
                : $this->undescribed($node->isDecorative(), 'An image'),
            $node instanceof Svg => ($alt = AltText::spoken($node)) !== ''
                ? new Tag('Figure', $key, alt: $alt)
                : $this->undescribed($node->isDecorative(), 'An SVG with no title'),
            $node instanceof QrCode => $node->isDecorative() ? Tag::artifact($key) : new Tag('Figure', $key, alt: AltText::spoken($node)),
            $node instanceof Equation => $node->isDecorative()
                ? Tag::artifact($key)
                : new Tag('Formula', $key, alt: AltText::spoken($node), attributes: ['O' => 'Layout', 'Placement' => 'Block']),
            $node instanceof PdfPage, $node instanceof Spacer => Tag::artifact($key),
            default => null,
        };
    }

    /** An artifact for an image with no description; a missing alt (not a deliberate `alt('')`) is reported first. */
    private function undescribed(bool $decorative, string $what): Tag
    {
        if (!$decorative) {
            $this->ctx->missingAlt($what);
        }
        return Tag::artifact($this->ctx->path());
    }

    /** TH for a header cell (its scope a column in the header rows, a row elsewhere), TD otherwise; spans are attributes. */
    private function cellTag(TableCell $cell, string $key, ?int $column): Tag
    {
        $header = $cell->header() || $this->ctx->inHeaderRow;
        $attributes = [];
        if ($header) {
            $attributes = ['O' => 'Table', 'Scope' => $this->ctx->inHeaderRow ? 'Column' : 'Row'];
        }
        foreach (['ColSpan' => $cell->colsSpanned(), 'RowSpan' => $cell->rowsSpanned()] as $name => $span) {
            if ($span > 1) {
                $attributes = ['O' => 'Table'] + $attributes + [$name => $span];
            }
        }
        return new Tag($header ? 'TH' : 'TD', $key, attributes: $attributes, column: $column);
    }

    /** A heading's automatic bookmark, or the one set with bookmark(); placed on the block's first fragment only. */
    private static function bookmark(Node $node, ComputedStyle $style): ?Bookmark
    {
        $heading = $node instanceof Text ? HeadingText::level($node) : null;
        $title = $style->bookmark ?? ($node instanceof Text && $heading !== null ? HeadingText::plain($node) : null);
        $title = $title === null ? '' : trim((string) preg_replace('/\s+/u', ' ', $title));
        if ($title === '') {
            return null;
        }
        return new Bookmark($style->bookmarkLevel ?? $heading ?? 1, $title, 0.0, 0.0);
    }

    private function layouterFor(Node $node, ComputedStyle $style): Layouter
    {
        if ($node instanceof View) {
            if ($node->columnSpec() !== null) {
                return $this->columnFlow;
            }
            return $style->direction === Direction::Row ? $this->flex : $this->block;
        }
        return $this->layouters[$node::class] ?? throw self::misplaced($node, $this->ctx->path());
    }

    /** The error for a node that sits where it cannot be laid out, such as a table row in a column. */
    public static function misplaced(Node $node, string $path): InvalidStructure
    {
        $reflection = new \ReflectionClass($node);

        return new InvalidStructure(sprintf(
            '%s cannot go here, at "%s": %s',
            $reflection->isAnonymous() ? 'A custom node' : $reflection->getShortName(),
            $path,
            match (true) {
                $node instanceof ListItem => 'a list item belongs inside ListNode::ordered() or ListNode::unordered()',
                $node instanceof TableRow, $node instanceof TableCell => 'table rows and cells belong inside a Table',
                !$reflection->isAnonymous() && str_starts_with($node::class, 'Quoin\\') => 'it cannot be laid out inside other content',
                default => 'no layouter is registered for ' . (strstr($node::class, "\0", true) ?: $node::class),
            },
        ));
    }
}
