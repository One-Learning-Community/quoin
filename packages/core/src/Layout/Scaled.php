<?php

declare(strict_types=1);

namespace Quoin\Layout;

use Quoin\Paint\{Anchor, Bookmark, Clip, DrawImage, DrawPdfPage, DrawSvg, Line, Link, Op, Opacity, PageNumberSlot, Rect, Tagged, TextRun, TocSlot};
use Quoin\Style\ComputedStyle;
use Quoin\Value\Edges;

/**
 * A copy of a laid-out box at another size, with everything in it: what Page::fitContent() lays out on a larger page
 * and then brings back to the page's own size. Every exporter reads the final sizes from it.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class Scaled
{
    /** @var \SplObjectStorage<ComputedStyle, ComputedStyle> */
    private \SplObjectStorage $styles;

    private function __construct(private readonly float $by)
    {
        $this->styles = new \SplObjectStorage();
    }

    /** @param ?Edges $border the border of $f itself when it was made larger first: it comes back as wide as it was, however thin */
    public static function fragment(Fragment $f, float $by, ?Edges $border = null): Fragment
    {
        if ($by === 1.0) {
            return $f;
        }
        $scaled = new self($by);
        $sides = $border === null ? [] : [$border->top->points, $border->right->points, $border->bottom->points, $border->left->points];

        return $scaled->copy($f, array_values(array_filter($sides, static fn (float $side): bool => $side > 0.0)));
    }

    /** @param list<float> $exact line widths to scale without keeping them at a hairline */
    private function copy(Fragment $f, array $exact = []): Fragment
    {
        $out = new Fragment($f->width * $this->by, $f->height * $this->by);
        $out->opacity = $f->opacity;
        $out->tag = $f->tag;
        if ($f->clip !== null) {
            [$x, $y, $w, $h] = $f->clip;
            $out->clip = [$x * $this->by, $y * $this->by, $w * $this->by, $h * $this->by];
        }
        if ($f->source !== null) {
            $s = $f->source;
            $place = $s->place === null ? null : new CellPlace($s->place->column * $this->by, $this->style($s->place->row), $s->place->first, $s->place->last);
            $out->source = new Source($s->node, $this->style($s->style), $s->path, $s->resumed, $s->unfinished, $place, $s->scale * $this->by);
        }
        foreach ($f->ops() as $op) {
            $out->addOp($this->op($op, $exact));
        }
        foreach ($f->slots() as $slot) {
            $out->addSlot($this->slot($slot));
        }
        foreach ($f->children() as $child) {
            $out->addChild($child['x'] * $this->by, $child['y'] * $this->by, $this->copy($child['fragment']));
        }

        return $out;
    }

    private function style(ComputedStyle $style): ComputedStyle
    {
        return $this->styles[$style] ??= $style->scaled($this->by);
    }

    /**
     * @param list<Op> $ops
     * @return list<Op>
     */
    private function ops(array $ops): array
    {
        return array_map($this->op(...), $ops);
    }

    /** @param list<float> $exact */
    private function op(Op $op, array $exact = []): Op
    {
        $by = $this->by;
        $line = static fn (float $w): float => in_array($w, $exact, true) ? $w * $by : ComputedStyle::lineWidth($w, $by);

        return match (true) {
            $op instanceof TextRun => new TextRun($op->x * $by, $op->baseline * $by, $op->text, $op->font, $op->size * $by, $op->color, $op->letterSpacing * $by),
            $op instanceof Rect => new Rect($op->x * $by, $op->y * $by, $op->width * $by, $op->height * $by, $op->fill, $op->stroke, $line($op->strokeWidth), $op->radius * $by),
            $op instanceof Line => new Line($op->x1 * $by, $op->y1 * $by, $op->x2 * $by, $op->y2 * $by, $op->color, $line($op->width), $op->dashed),
            $op instanceof DrawImage => new DrawImage($op->x * $by, $op->y * $by, $op->width * $by, $op->height * $by, $op->image),
            $op instanceof DrawSvg => new DrawSvg($op->x * $by, $op->y * $by, $op->width * $by, $op->height * $by, $op->svg, $op->fonts),
            $op instanceof DrawPdfPage => new DrawPdfPage($op->x * $by, $op->y * $by, $op->width * $by, $op->height * $by, $op->page),
            $op instanceof Bookmark => new Bookmark($op->level, $op->title, $op->x * $by, $op->y * $by),
            $op instanceof Anchor => new Anchor($op->name, $op->x * $by, $op->y * $by),
            $op instanceof Link => new Link($op->x * $by, $op->y * $by, $op->width * $by, $op->height * $by, $op->uri, $op->description),
            $op instanceof Clip => new Clip($op->x * $by, $op->y * $by, $op->width * $by, $op->height * $by, $this->ops($op->ops)),
            $op instanceof Opacity => new Opacity($op->alpha, $this->ops($op->ops)),
            $op instanceof Tagged => new Tagged($op->tag, $this->ops($op->ops)),
            default => throw new \LogicException(sprintf('Scaled cannot scale %s.', $op::class)),
        };
    }

    private function slot(PageNumberSlot|TocSlot $s): PageNumberSlot|TocSlot
    {
        $by = $this->by;

        return $s instanceof PageNumberSlot
            ? new PageNumberSlot($s->x * $by, $s->baseline * $by, $s->width * $by, $s->format, $s->font, $s->size * $by, $s->color, $s->align, $s->letterSpacing * $by)
            : new TocSlot($s->destination, $s->x * $by, $s->baseline * $by, $s->width * $by, $s->leaderStart * $by, $s->leaders, $s->font, $s->size * $by, $s->color, $s->letterSpacing * $by, $s->boxWidth * $by, $s->boxHeight * $by, $s->description);
    }
}
