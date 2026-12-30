<?php

declare(strict_types=1);

namespace Quoin\Layout;

use Quoin\{ColumnBreak, Link, Node, PageBreak, Spacer, Text, View};
use Quoin\Tree\{ColumnFlows, NodePath};
use Quoin\Style\{Align, ComputedStyle, Direction};
use Quoin\Value\{Length, Percent};

/**
 * Column-direction Views (and Links): children stacked top to bottom with
 * margins and gap, fragmented between children or inside a splitting child.
 *
 * A box with an explicit height is monolithic: it never splits, and its free
 * space goes to grow children, then to justify. An Auto-height box laid out
 * with a definiteHeight (flex stretch) stays splittable; when it completes in
 * a single slice it fills at least that height the same way.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class BlockLayouter implements Layouter
{
    private const float EPSILON = 1e-9;
    public const int HOLDS_CONTENT = 0;
    public const int HOLDS_BREAKS = 1;
    public const int HOLDS_BREAKS_AND_SPACE = 2;

    public function layout(Node $node, ComputedStyle $style, Constraints $c, ?BreakToken $token, LayoutEngine $engine): LayoutResult
    {
        return $this->layoutBox($node, $style, $c, $token, $engine, true);
    }

    /**
     * Lays out the content of a table cell. The cell's padding is the row's room, not a box left behind
     * when the cell holds only a break, so such a cell breaks the page as the same break would directly.
     */
    public function layoutCell(Node $node, ComputedStyle $style, Constraints $c, ?BreakToken $token, LayoutEngine $engine): LayoutResult
    {
        return $this->layoutBox($node, $style, $c, $token, $engine, false);
    }

    private function layoutBox(Node $node, ComputedStyle $style, Constraints $c, ?BreakToken $token, LayoutEngine $engine, bool $ownSpace): LayoutResult
    {
        $children = self::children($node);
        $count = count($children);
        $first = $token === null;
        $borderWidth = BoxGeometry::borderBoxWidth($style, $c->width);
        $contentWidth = BoxGeometry::contentWidth($style, $c->width);

        $fixed = $first ? BoxGeometry::explicitHeight($style, $c) : null;
        $stretch = $fixed === null ? BoxGeometry::clampHeight($style, $c, $c->definiteHeight) : null;
        if ($first && $fixed === null) {
            // min-height is a minimum fill, like a stretch: the box grows to it but can still split.
            $floor = BoxGeometry::minimumFill($style, $c);
            if ($floor === false) {
                // A box that starts with a break moves on because of it, whatever its min-height.
                return LayoutResult::doesNotFit(self::startsWithBreak($node, $style, $c, $engine));
            }
            if ($floor !== null) {
                $stretch = max($stretch ?? 0.0, $floor);
            }
        }
        if ($stretch !== null && $c->fill !== null) {
            // A cell in a shared slice cannot grow past it: a min-height beyond the slice is cut to it.
            $stretch = min($stretch, $c->fill);
        }
        if ($fixed !== null && $c->height !== null && $fixed > $c->height + self::EPSILON) {
            return LayoutResult::doesNotFit();
        }

        // A content-sized box whose max-height fits the space is laid out whole and capped (taller ones split).
        $capped = $first && $fixed === null && BoxGeometry::capsWhole($style, $c);
        $available = null;
        if ($fixed === null && !$capped && $c->height !== null) {
            $available = $c->height - ($first ? BoxGeometry::topEdge($style) : 0.0) - BoxGeometry::bottomEdge($style);
        }

        /** @var list<array{node: Node, style: ComputedStyle, index: int, width: float, fresh: bool, columnTop: bool, pageTop: bool, token: ?BreakToken, fragment: Fragment, x: float, y: float, height: float, before: float}> $placed */
        $placed = [];
        $cursor = 0.0;
        $start = min(max(0, $token->index ?? 0), $count);
        $resumeToken = $token?->child;
        $monolithic = $fixed !== null || $capped;
        $onePage = $engine->context()->onePage;
        $breakAt = null;

        for ($i = $start; $i < $count; $i++) {
            $child = $engine->expand($children[$i]);
            $resuming = $resumeToken !== null && $i === $start;

            if ($child instanceof PageBreak || $child instanceof ColumnBreak) {
                if ($child instanceof ColumnBreak && !ColumnFlows::columnBreakAllowed($engine->context()->lineage())) {
                    $ctx = $engine->context();
                    $ctx->pushPath(NodePath::segment($child, null, $i));
                    $path = $ctx->path();
                    $ctx->popPath();
                    throw ColumnFlows::strayBreak($path);
                }
                // A break after content ends the box and is the parent's to honor; one that is all the box holds starts it.
                // A box with space of its own that holds only breaks stays a box that ends in a break, which its parent honors.
                if ($monolithic || ($i === $count - 1 && ($placed !== [] || self::holdsBreaksAndSpace($node, $style, $engine, $ownSpace)))) {
                    continue;
                }
                if ($onePage) {
                    self::noteLeftOut($engine);
                    continue;
                }
                if ($placed === []) {
                    if ($child instanceof ColumnBreak ? $c->columnTop : $c->pageTop) {
                        continue;
                    }
                    return LayoutResult::doesNotFit(self::kind($child));
                }
                $breakAt = new BreakToken(index: $i + 1, forced: self::kind($child));
                break;
            }

            $cs = $engine->styleOf($child, $style, $i);
            if ($cs->breakBefore && !$resuming && !$monolithic && $onePage) {
                self::noteLeftOut($engine);
            } elseif ($cs->breakBefore && !$resuming && !$monolithic) {
                if ($placed !== []) {
                    $breakAt = new BreakToken(index: $i, forced: ForcedBreak::Page);
                    break;
                }
                if (!$c->pageTop) {
                    return LayoutResult::doesNotFit(ForcedBreak::Page);
                }
            }

            $gap = $placed === [] ? 0.0 : $style->gap;
            $mt = $resuming ? 0.0 : $cs->margin->top->points;
            $mb = $cs->margin->bottom->points;
            $ml = $cs->margin->left->points;
            $slot = max(0.0, $contentWidth - $cs->margin->horizontal());
            $align = $cs->alignSelf ?? $style->alignItems;
            $width = $slot;
            $from = null;
            if ($align !== Align::Stretch && !$child instanceof Spacer && !$cs->width instanceof Percent) {
                // Shrink to the content. A percentage width is a share of this box instead, so that child
                // keeps the whole slot to resolve it against; alignment then uses the width it ends up with.
                $natural = $engine->intrinsic($child, $style, $i)['max'];
                $width = $natural > $slot && $child instanceof Text ? $engine->fittedWidth($child, $style, $cs, $natural, $slot, $i) : min($natural, $slot);
                $from = WidthFrom::Content;
                if ($cs->minWidth instanceof Percent || $cs->maxWidth instanceof Percent) {
                    // Percentage limits are shares of this box too: clamp against the slot, then pin the child to
                    // that width so it doesn't resolve them again against its shrunk width.
                    $max = BoxGeometry::resolve($cs->maxWidth, $slot);
                    $min = BoxGeometry::resolve($cs->minWidth, $slot);
                    // A fixed width is kept even when it's wider than the slot, as it would be without the limits.
                    $base = $cs->width instanceof Length ? $cs->width->points : $width;
                    $width = max($min ?? 0.0, min($base, $max ?? \INF));
                    $from = abs($width - $base) < self::EPSILON ? $from : WidthFrom::Space;
                    $pinned = ExactWidth::pin($child, $width, $cs);
                    if ($pinned instanceof Text && $child instanceof Text) {
                        $engine->keepFit($child, $pinned, $width);
                    }
                    $child = $pinned;
                }
            }
            // Inside a monolithic box every child is laid out as if on a fresh page, so leading forced breaks are ignored.
            $fresh = $monolithic || ($c->fresh && $placed === []);
            $height = $available === null ? null : max(0.0, $available - $cursor - $gap - $mt);

            // A box that holds only breaks, last after content, is a trailing break: it ends the box and starts nothing.
            $breakOnly = $child instanceof View || $child instanceof Link ? self::holdsOnlyBreaks($child, $cs, $engine) : false;
            $trailing = $breakOnly && $i === $count - 1 && $placed !== [];
            $columnTop = $monolithic || $trailing || ($c->columnTop && $placed === []);
            $pageTop = $monolithic || $trailing || ($c->pageTop && $placed === []);

            $res = $engine->layout($child, $style, new Constraints($width, $height, $fresh, from: $from, columnTop: $columnTop, pageTop: $pageTop), $resuming ? $resumeToken : null, $i);
            if ($monolithic && $res->status === Status::Partial && $res->fragment !== null && $res->token !== null) {
                $res = LayoutResult::complete(self::continueInPlace($res->fragment, $res->token, $child, $width, $i, $style, $engine));
            }
            if ($res->status === Status::DoesNotFit || $res->fragment === null) {
                if ($monolithic) {
                    // unbounded and fresh: cannot happen for well-behaved layouters, but never drop content silently
                    $engine->context()->warnOnce(sprintf('Content dropped inside fixed-height box: %s[%d]', $child->debugName(), $i));
                    continue;
                }
                if ($placed === []) {
                    return LayoutResult::doesNotFit($res->at);
                }
                if ($res->at !== null) {
                    // The child starts with a break: it goes on as that break would, and the content before it stays where it is.
                    $breakAt = new BreakToken(index: $i, forced: $res->at);
                    break;
                }
                // keep-with-next: walk back over a chain of keepWithNext children placed just before i.
                // A container ending in keepWithNext is re-laid to break before that trailing chain;
                // if nothing of it would remain, the whole container joins the chain.
                $k = count($placed);
                $next = $i;
                $split = null;
                while ($k > 0 && $placed[$k - 1]['index'] === $next - 1) {
                    $p = $placed[$k - 1];
                    if (!$p['style']->keepWithNext) {
                        if (!self::endsWithKeepWithNext($p['node'], $p['style'], $engine)) {
                            break;
                        }
                        $split = self::splitBeforeTrailingKeep($p, $style, $engine);
                        if ($split !== null) {
                            break;
                        }
                    }
                    $k--;
                    $next = $p['index'];
                }
                if ($split !== null) {
                    $p = $placed[$k - 1];
                    $p['fragment'] = $split[0];
                    $p['height'] = $split[0]->height;
                    $p['x'] = self::alignX($p['style']->alignSelf ?? $style->alignItems, $p['style']->margin->left->points, max(0.0, $contentWidth - $p['style']->margin->horizontal()), $split[0]->width);
                    $placed = [...array_slice($placed, 0, $k - 1), $p];
                    $cursor = $p['y'] + $p['height'];
                    $breakAt = new BreakToken(index: $p['index'], child: $split[1]);
                    break;
                }
                if ($k === 0 && !$c->fresh) {
                    return LayoutResult::doesNotFit($res->at);
                }
                if ($k > 0 && $k < count($placed)) {
                    $cursor = $placed[$k]['before'];
                    $breakAt = new BreakToken(index: $placed[$k]['index'], forced: $res->at);
                    $placed = array_slice($placed, 0, $k);
                    break;
                }
                // A child that starts with a page break moves on because of it, not for lack of room.
                $breakAt = new BreakToken(index: $i, forced: $res->at);
                break;
            }

            $f = $res->fragment;
            if ($breakOnly && $res->status === Status::Complete && $f->height === 0.0 && $mt === 0.0 && $mb === 0.0) {
                // The box held only a break, which it has already honored or skipped: it adds nothing of its own.
                continue;
            }
            $before = $cursor;
            $y = $cursor + $gap + $mt;
            $placed[] = [
                'node' => $child,
                'style' => $cs,
                'index' => $i,
                'width' => $width,
                'fresh' => $fresh,
                'columnTop' => $columnTop,
                'pageTop' => $pageTop,
                'token' => $resuming ? $resumeToken : null,
                'fragment' => $f,
                'x' => self::alignX($align, $ml, $slot, $f->width),
                'y' => $y,
                'height' => $f->height,
                'before' => $before,
            ];
            $cursor = $y + $f->height;

            if ($res->status === Status::Partial && $res->token !== null) {
                $breakAt = new BreakToken(index: $i, child: $res->token, forced: $res->token->forced);
                break;
            }
            // Margin-bottom is truncated at the page end, never pushing the box past c.height.
            $cursor = $available === null ? $cursor + $mb : max($cursor, min($cursor + $mb, $available));
            $forcedAfter = !$monolithic && !$breakOnly && $i < $count - 1 ? self::forcesBreakAfter($child, $cs, $engine) : null;
            if ($forcedAfter !== null && $onePage) {
                self::noteLeftOut($engine);
            } elseif ($forcedAfter !== null) {
                $breakAt = new BreakToken(index: $i + 1, forced: $forcedAfter);
                break;
            }
        }

        if ($breakAt !== null && $style->keepTogether && !$c->fresh) {
            return LayoutResult::doesNotFit();
        }

        // Negative margins can pull the content up past its own top: a box is never shorter than nothing.
        $contentHeight = max(0.0, $cursor);
        // A box that breaks fills the slice it was given (fill); one that ends is stretched (definiteHeight).
        $last = $breakAt === null && !$c->open;
        $target = $fixed ?? ($breakAt === null ? $stretch : $c->fill);
        if ($target !== null) {
            $inner = max(0.0, $target - ($first ? BoxGeometry::topEdge($style) : 0.0) - ($last ? BoxGeometry::bottomEdge($style) : 0.0));
            $contentHeight = $fixed !== null ? $inner : max($cursor, $inner);
            if ($breakAt === null) {
                $placed = self::distribute($placed, $contentHeight - $cursor, $style, $engine);
            }
        }

        $cutByMax = false;
        if ($fixed === null && $first && $last) {
            $uncapped = $contentHeight;
            $contentHeight = BoxGeometry::capContent($style, $c, $contentHeight);
            $cutByMax = $contentHeight < $uncapped - self::EPSILON;
        }
        // The height the box allows its content: its fixed height, or its max-height. A box that sizes itself to its
        // content cannot overflow itself, and a cut to the page comes later.
        $allowed = $fixed !== null || $cutByMax ? $contentHeight : null;
        if ($capped) {
            $fit = BoxGeometry::fitContent($style, $c, $contentHeight);
            if ($fit === null) {
                return LayoutResult::doesNotFit();
            }
            $contentHeight = $fit;
        }
        $f = new Fragment($borderWidth, BoxGeometry::outerHeight($style, $contentHeight, $first, $last));
        BoxGeometry::decorate($f, $style, $first, $last);
        if ($allowed !== null) {
            // The bottom of the content itself: a last child's bottom margin is space, not content.
            $bottom = 0.0;
            foreach ($placed as $p) {
                $bottom = max($bottom, $p['y'] + $p['fragment']->height);
            }
            BoxGeometry::contain($f, $bottom, $allowed, $engine);
        }
        $ox = $style->borderWidth->left->points + $style->padding->left->points;
        $oy = $first ? BoxGeometry::topEdge($style) : 0.0;
        foreach ($placed as $p) {
            $f->addChild($ox + $p['x'], $oy + $p['y'], $p['fragment']);
        }

        return $breakAt === null ? LayoutResult::complete($f) : LayoutResult::partial($f, $breakAt);
    }

    public function intrinsic(Node $node, ComputedStyle $style, LayoutEngine $engine): array
    {
        if ($style->width instanceof Length) {
            return ['min' => $style->width->points, 'max' => $style->width->points];
        }
        $min = 0.0;
        $max = 0.0;
        foreach (self::children($node) as $i => $child) {
            $child = $engine->expand($child);
            if ($child instanceof Spacer || $child instanceof PageBreak || $child instanceof ColumnBreak) {
                continue;
            }
            $margin = $engine->styleOf($child, $style, $i)->margin->horizontal();
            $size = $engine->intrinsic($child, $style, $i);
            $min = max($min, $size['min'] + $margin);
            $max = max($max, $size['max'] + $margin);
        }
        $edges = $style->padding->horizontal() + $style->borderWidth->horizontal();
        return ['min' => $min + $edges, 'max' => $max + $edges];
    }

    private static function noteLeftOut(LayoutEngine $engine): void
    {
        $engine->context()->approximated('page break in content that stays on one page (left out)');
    }

    /**
     * The kind of break $node starts with that this spot does not skip, if any: what a box that
     * refuses for another reason reports, so its parent moves it on as that break would.
     */
    private static function startsWithBreak(Node $node, ComputedStyle $style, Constraints $c, LayoutEngine $engine): ?ForcedBreak
    {
        $onePage = $engine->context()->onePage;
        if ($onePage || BoxGeometry::explicitHeight($style, $c) !== null || BoxGeometry::capsWhole($style, $c)) {
            return null;
        }
        $children = self::children($node);
        foreach ($children as $i => $raw) {
            $child = $engine->expand($raw);
            if ($child instanceof PageBreak || $child instanceof ColumnBreak) {
                if ($child instanceof ColumnBreak && !ColumnFlows::columnBreakAllowed($engine->context()->lineage())) {
                    return null;
                }
                if ($child instanceof ColumnBreak ? $c->columnTop : $c->pageTop) {
                    continue;
                }
                return self::kind($child);
            }
            if ($engine->styleOf($child, $style, $i)->breakBefore && !$c->pageTop) {
                return ForcedBreak::Page;
            }
            return null;
        }
        return null;
    }

    /**
     * What $node holds, as rendered (a component counts as what it renders): something other than breaks
     * (HOLDS_CONTENT), only page and column breaks, or boxes that hold only those, and adds no space of its
     * own (HOLDS_BREAKS), or the same but with space of its own: padding, a border, a margin or a minimum height
     * (HOLDS_BREAKS_AND_SPACE).
     *
     * A box that holds only breaks and nothing else is its break: the box honors or skips it when it starts and
     * the parent does not honor it again after the box; a breakAfter() or breakBefore() on it is that same break.
     * One with space of its own stays a box that ends in a break, which its parent honors after it.
     *
     * The last child is asked first: a box that does not end in a break is told apart at once, and components
     * are rendered only in a box that does, as forcesBreakAfter() does when it looks for a break at the end.
     *
     * @return self::HOLDS_*
     */
    public static function whatBoxHolds(View|Link $node, ComputedStyle $style, LayoutEngine $engine, bool $ownSpace = true): int
    {
        if (!$ownSpace) {
            // Asked about the box's content alone: its own space is not counted, so the answer is not the box's to keep.
            $holds = self::breaksIn($node, $style, $engine, false);
            return $holds;
        }
        $known = $engine->breakOnlyBoxes();
        if (isset($known[$node])) {
            return $known[$node];
        }
        // Follow the last children down first, without styles: a chain that does not end in a break settles every box on it.
        $chain = [$node];
        $end = $node;
        while (true) {
            $kids = $end->children();
            if ($kids === []) {
                break;
            }
            $last = $kids[count($kids) - 1];
            $end = $last instanceof Node ? $last : $engine->expandAhead($last);
            if (!($end instanceof View || $end instanceof Link)) {
                break;
            }
            $chain[] = $end;
        }
        if (!($end instanceof PageBreak || $end instanceof ColumnBreak)) {
            // Remembered for each box on the chain, so a box is asked once and a component at its end is rendered once, on whatever page.
            foreach ($chain as $box) {
                $known[$box] = self::HOLDS_CONTENT;
            }
            return self::HOLDS_CONTENT;
        }
        $holds = self::breaksIn($node, $style, $engine);
        $known[$node] = $holds;
        return $holds;
    }

    public static function holdsOnlyBreaks(View|Link $node, ComputedStyle $style, LayoutEngine $engine): bool
    {
        return self::whatBoxHolds($node, $style, $engine) === self::HOLDS_BREAKS;
    }

    /**
     * Whether $node holds only page breaks, or boxes that hold only those, and no space of its own: what a bare PageBreak
     * is where a break has no page to end. A column break is left out, so the box still reports it as stray.
     */
    public static function holdsOnlyPageBreaks(View|Link $node, ComputedStyle $style, LayoutEngine $engine): bool
    {
        return self::holdsOnlyBreaks($node, $style, $engine) && !self::hasColumnBreak($node, $engine);
    }

    private static function hasColumnBreak(View|Link $box, LayoutEngine $engine): bool
    {
        foreach ($box->children() as $child) {
            $child = $engine->expandAhead($child);
            if ($child instanceof ColumnBreak || (($child instanceof View || $child instanceof Link) && self::hasColumnBreak($child, $engine))) {
                return true;
            }
        }

        return false;
    }

    /** @return self::HOLDS_* */
    private static function breaksIn(View|Link $node, ComputedStyle $style, LayoutEngine $engine, bool $ownSpace = true): int
    {
        if ($style->height instanceof Length) {
            return self::HOLDS_CONTENT;
        }
        $children = $node->children();
        if ($children === []) {
            return self::HOLDS_CONTENT;
        }
        $column = $style->direction === Direction::Column;
        $holds = $ownSpace && self::addsSpace($style) ? self::HOLDS_BREAKS_AND_SPACE : self::HOLDS_BREAKS;
        for ($i = count($children) - 1; $i >= 0; $i--) {
            $child = $engine->expandAhead($children[$i]);
            if ($child instanceof PageBreak || $child instanceof ColumnBreak) {
                if (!$column) {
                    return self::HOLDS_CONTENT;
                }
                continue;
            }
            if (!($child instanceof View || $child instanceof Link)) {
                return self::HOLDS_CONTENT;
            }
            $inner = self::whatBoxHolds($child, $engine->styleOf($child, $style, $i), $engine);
            if ($inner === self::HOLDS_CONTENT) {
                return self::HOLDS_CONTENT;
            }
            $holds = max($holds, $inner);
        }
        return $holds;
    }

    private static function holdsBreaksAndSpace(Node $node, ComputedStyle $style, LayoutEngine $engine, bool $ownSpace): bool
    {
        return ($node instanceof View || $node instanceof Link) && self::whatBoxHolds($node, $style, $engine, $ownSpace) === self::HOLDS_BREAKS_AND_SPACE;
    }

    /** Whether the box takes up room of its own, with nothing in it. */
    private static function addsSpace(ComputedStyle $style): bool
    {
        return BoxGeometry::topEdge($style) !== 0.0 || BoxGeometry::bottomEdge($style) !== 0.0
            || $style->margin->top->points !== 0.0 || $style->margin->bottom->points !== 0.0
            || $style->minHeight !== null;
    }

    private static function kind(Node $break): ForcedBreak
    {
        return $break instanceof ColumnBreak ? ForcedBreak::Column : ForcedBreak::Page;
    }

    /** @return list<\Quoin\Node|\Quoin\Component> */
    private static function children(Node $node): array
    {
        if ($node instanceof View || $node instanceof Link) {
            return $node->children();
        }
        throw new \LogicException(sprintf('BlockLayouter cannot lay out %s.', $node::class));
    }

    /**
     * The kind of forced break laying out $node ends with: its own breakAfter,
     * or (recursively) a trailing PageBreak / ColumnBreak / breakAfter as its
     * last child. Null when it ends without one.
     */
    private static function forcesBreakAfter(Node $node, ComputedStyle $style, LayoutEngine $engine): ?ForcedBreak
    {
        if ($style->breakAfter) {
            return ForcedBreak::Page;
        }
        if (!($node instanceof View || $node instanceof Link) || $style->height instanceof Length) {
            return null;
        }
        $children = $node->children();
        if ($children === [] || $style->direction !== Direction::Column) {
            return null;
        }
        $i = count($children) - 1;
        $last = $engine->expand($children[$i]);
        if ($last instanceof PageBreak || $last instanceof ColumnBreak) {
            return self::kind($last);
        }
        return self::forcesBreakAfter($last, $engine->styleOf($last, $style, $i), $engine);
    }

    /**
     * True when $node is a splittable column container whose last child is
     * keepWithNext, or (recursively) itself ends with keepWithNext.
     */
    private static function endsWithKeepWithNext(Node $node, ComputedStyle $style, LayoutEngine $engine): bool
    {
        if (!($node instanceof View || $node instanceof Link) || $style->height instanceof Length || $style->direction !== Direction::Column) {
            return false;
        }
        $children = $node->children();
        if ($children === []) {
            return false;
        }
        $i = count($children) - 1;
        $last = $engine->expand($children[$i]);
        if ($last instanceof PageBreak || $last instanceof ColumnBreak) {
            return false;
        }
        $ls = $engine->styleOf($last, $style, $i);
        return $ls->keepWithNext || self::endsWithKeepWithNext($last, $ls, $engine);
    }

    /**
     * Re-lays a placed container ending in keepWithNext with its height cut
     * at the top of that trailing chain, so the chain moves on with the next
     * sibling. Null when nothing of the container would remain before it.
     *
     * @param array{node: Node, style: ComputedStyle, index: int, width: float, fresh: bool, columnTop: bool, pageTop: bool, token: ?BreakToken, fragment: Fragment, x: float, y: float, height: float, before: float} $p
     * @return ?array{Fragment, BreakToken}
     */
    private static function splitBeforeTrailingKeep(array $p, ComputedStyle $parent, LayoutEngine $engine): ?array
    {
        $cut = self::trailingKeepOffset($p['node'], $p['style'], $p['fragment'], $engine);
        if ($cut === null) {
            return null;
        }
        $res = $engine->layout($p['node'], $parent, new Constraints($p['width'], $cut, $p['fresh'], columnTop: $p['columnTop'], pageTop: $p['pageTop']), $p['token'], $p['index']);
        if ($res->status !== Status::Partial || $res->fragment === null || $res->token === null) {
            return null;
        }
        return [$res->fragment, $res->token];
    }

    /**
     * The constraint height at which $node (already laid out as $f) breaks
     * just before its trailing keepWithNext chain; null when the chain starts
     * at its first placed child. Trailing fragment children map one-to-one
     * onto trailing node children: a completed, non-monolithic container
     * places every child after a leading skipped PageBreak.
     */
    private static function trailingKeepOffset(Node $node, ComputedStyle $style, Fragment $f, LayoutEngine $engine): ?float
    {
        if (!($node instanceof View || $node instanceof Link)) {
            return null;
        }
        $children = $node->children();
        $frags = $f->children();
        $n = count($children);
        $m = count($frags);
        $j = $n - 1;
        while ($j >= 0 && $n - $j <= $m) {
            $cs = $engine->styleOf($engine->expand($children[$j]), $style, $j);
            if (!$cs->keepWithNext) {
                break;
            }
            $j--;
        }
        $bottom = BoxGeometry::bottomEdge($style);
        if ($j < $n - 1) {
            $first = $m - ($n - 1 - $j);
            return $first <= 0 ? null : $frags[$first]['y'] + $bottom;
        }
        if ($m === 0) {
            return null;
        }
        $last = $engine->expand($children[$n - 1]);
        $inner = self::trailingKeepOffset($last, $engine->styleOf($last, $style, $n - 1), $frags[$m - 1]['fragment'], $engine);
        if ($inner === null) {
            // the last child is all chain: cut before it, unless it is all that was placed
            return $m === 1 ? null : $frags[$m - 1]['y'] + $bottom;
        }
        return $frags[$m - 1]['y'] + $inner + $bottom;
    }

    /**
     * A monolithic box never splits: a child's forced-break slices are laid
     * out one after another (fresh, unbounded, no gap) into one wrapper.
     */
    private static function continueInPlace(Fragment $firstSlice, BreakToken $token, Node $child, float $width, int $index, ComputedStyle $style, LayoutEngine $engine): Fragment
    {
        $slices = [$firstSlice];
        for ($guard = 0; $guard < 10_000; $guard++) {
            $res = $engine->layout($child, $style, new Constraints($width, null, true), $token, $index);
            if ($res->fragment === null) {
                break;
            }
            $partial = $res->status === Status::Partial && $res->token !== null;
            if ($partial && $res->token == $token) {
                break; // no progress: the repeated slice is dropped
            }
            $slices[] = $res->fragment;
            if (!$partial) {
                break;
            }
            $token = $res->token;
        }
        $wrapper = new Fragment(max(array_map(static fn (Fragment $f): float => $f->width, $slices)), 0.0);
        $y = 0.0;
        foreach ($slices as $slice) {
            $wrapper->addChild(0.0, $y, $slice);
            $y += $slice->height;
        }
        $wrapper->height = $y;
        return $wrapper;
    }

    private static function alignX(Align $align, float $marginLeft, float $slot, float $width): float
    {
        return $marginLeft + match ($align) {
            Align::Center => ($slot - $width) / 2,
            Align::End => $slot - $width,
            Align::Start, Align::Stretch => 0.0,
        };
    }

    /**
     * Gives free space to grow children (re-laid out at their new definite
     * height), or else shifts children per justify.
     *
     * @param list<array{node: Node, style: ComputedStyle, index: int, width: float, fresh: bool, columnTop: bool, pageTop: bool, token: ?BreakToken, fragment: Fragment, x: float, y: float, height: float, before: float}> $placed
     * @return list<array{node: Node, style: ComputedStyle, index: int, width: float, fresh: bool, columnTop: bool, pageTop: bool, token: ?BreakToken, fragment: Fragment, x: float, y: float, height: float, before: float}>
     */
    private static function distribute(array $placed, float $free, ComputedStyle $style, LayoutEngine $engine): array
    {
        $n = count($placed);
        if ($free <= self::EPSILON || $n === 0) {
            return $placed;
        }
        $totalGrow = array_sum(array_map(static fn (array $p): float => $p['style']->grow, $placed));
        if ($totalGrow > 0.0) {
            $shift = 0.0;
            foreach ($placed as $k => $p) {
                $p['y'] += $shift;
                if ($p['style']->grow > 0.0) {
                    $extra = $free * $p['style']->grow / $totalGrow;
                    $target = $p['height'] + $extra;
                    $res = $engine->layout($p['node'], $style, new Constraints($p['width'], null, $p['fresh'], $target, columnTop: $p['columnTop'], pageTop: $p['pageTop']), null, $p['index']);
                    if ($res->status === Status::Complete && $res->fragment !== null) {
                        $p['fragment'] = $res->fragment;
                    }
                    $p['height'] = $target;
                    $shift += $extra;
                }
                $placed[$k] = $p;
            }
            return $placed;
        }

        [$lead, $between] = BoxGeometry::justify($style->justify, $free, $n);
        foreach ($placed as $k => $p) {
            $placed[$k]['y'] += $lead + $between * $k;
        }
        return $placed;
    }
}
