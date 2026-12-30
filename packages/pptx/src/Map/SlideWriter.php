<?php

declare(strict_types=1);

namespace Quoin\Pptx\Map;

use Quoin\Export\Fidelity;
use Quoin\{Equation, Image, Link, ListNode, PageNumber, PdfPage, QrCode, Svg, Table, TableCell, Text, Toc, View};
use Quoin\Layout\{BoxGeometry, Fragment, MarkedItem, PlacedPage, Source};
use Quoin\Paint\{DrawImage, DrawPdfPage, DrawSvg, Line, Op, Rect, TextRun, TocSlot};
use Quoin\Pptx\Package\{Slide, Xml};
use Quoin\Style\{ComputedStyle, Direction, ListMarker, TextAlign};
use Quoin\Toc\TocLine;
use Quoin\Value\Color;

/**
 * Turns one laid-out page into native shapes, in paint order.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class SlideWriter
{
    /** Extra width for a wrapping text box, so rounding in PowerPoint's own metrics doesn't push a word down. */
    private const float SLACK = 1.0;

    /** The link around what is being written. */
    private ?string $href = null;

    public function __construct(private readonly Slide $slide, private readonly TextWriter $text, private readonly Fidelity $fidelity, private readonly Pictures $pictures)
    {
    }

    public function write(PlacedPage $page): void
    {
        foreach ($page->layers as $layer) {
            $this->fragment($layer['fragment'], $layer['x'], $layer['y']);
        }
    }

    private function fragment(Fragment $f, float $x, float $y): void
    {
        $node = $f->source?->node;
        // What sits in a box of its own moves with it. One shape, such as a text with a background, needs no group.
        $boxed = $node instanceof Toc || array_any($f->ops(), static fn (Op $op): bool => $op instanceof Rect);
        // A picture takes its own opacity itself.
        $opacity = $node instanceof Image || $node instanceof Svg || $node instanceof QrCode ? 1.0 : $f->opacity ?? 1.0;
        if ($boxed || $opacity < 1.0) {
            $this->slide->beginGroup($boxed, $opacity);
        }
        $outer = $this->href;
        if ($node instanceof Link) {
            $this->href = $node->uri();
        }
        $this->content($f, $x, $y);
        $this->href = $outer;
        if ($boxed || $opacity < 1.0) {
            $this->slide->endGroup($x, $y, $f->width, $f->height);
        }
    }

    private function content(Fragment $f, float $x, float $y): void
    {
        $source = $f->source;
        $node = $source?->node;
        $picture = $node instanceof Image || $node instanceof Svg || $node instanceof QrCode;
        if ($source !== null && $node instanceof Text) {
            $this->textBox($f, $source, $x, $y);

            return;
        }
        if ($source !== null && $node instanceof PageNumber) {
            $this->shape($f, $source, $x, $y, $this->text->pageNumber($node, $source->style, $this->slide), false, 'Slide Number');

            return;
        }
        if ($source !== null && $picture) {
            $this->decoration($f, $x, $y, $source->style);
            $xml = $this->pictures->write($node, $f, $source, $this->slide, $x, $y, $this->href);
            if ($xml !== null) {
                $this->slide->add($xml);
            }

            return;
        }
        if ($source !== null && $node instanceof Equation) {
            $this->decoration($f, $x, $y, $source->style);
            $box = $this->box('Equation', $x, $y, $f->width, $f->height, $this->text->equation($node, $source->style, $this->slide), anchor: 'ctr');
            $this->text->maths->add($this->slide, $box, $this->pictures->equation($node, $source, $this->slide, $x, $y, $f->width, $f->height));

            return;
        }
        if ($source !== null && $node instanceof Table) {
            $this->decoration($f, $x, $y);
            $xml = (new TableWriter($this->slide, $this->cellText(...)))->write($f, $source, $x, $y);
            if ($xml !== null) {
                $this->text->maths->add($this->slide, $xml, groupable: false);
            }

            return;
        }
        if ($source !== null && $node instanceof ListNode) {
            $paragraphs = $this->paragraphs($f);
            if ($paragraphs !== null) {
                $this->decoration($f, $x, $y);
                $this->text->maths->add($this->slide, $this->box('Bullets', $x, $y, $f->width + self::SLACK, $f->height, $paragraphs));

                return;
            }
            $this->fidelity->approximated('list holding more than text, written as separate text boxes', $source->path);
        }
        if ($node instanceof TocLine) {
            $this->tocLine($f, $node, $x, $y);

            return;
        }
        foreach ($f->ops() as $op) {
            if ($op instanceof DrawPdfPage) {
                $this->fidelity->dropped('embedded PDF page', $source->path ?? 'page');
            } elseif ($op instanceof TextRun || $op instanceof DrawImage || $op instanceof DrawSvg) {
                $this->fidelity->dropped($node?->debugName() ?? 'content', $source->path ?? 'page');
            }
        }

        $this->decoration($f, $x, $y);
        foreach ($f->children() as $child) {
            $this->fragment($child['fragment'], $x + $child['x'], $y + $child['y']);
        }
    }

    /** An entry of a table of contents: its title, dots, and the heading's slide number, each a link to that slide. */
    private function tocLine(Fragment $f, TocLine $line, float $x, float $y): void
    {
        $outer = $this->href;
        $this->href = '#' . $line->entry->destination;
        $this->decoration($f, $x, $y);
        foreach ($f->children() as $child) {
            $title = $child['fragment'];
            $this->fragment($title, $x + $child['x'], $y + $child['y']);
            foreach ($f->slots() as $slot) {
                if (!$slot instanceof TocSlot || $title->source === null) {
                    continue;
                }
                $s = $title->source->style;
                if ($slot->leaders) {
                    $dots = new Line($slot->leaderStart + 3.0, $slot->baseline, $slot->x - 3.0, $slot->baseline, $slot->color, max(0.5, $slot->size / 16));
                    if ($dots->x2 > $dots->x1) {
                        $this->lineShape($dots, $x, $y, 'sysDot');
                    }
                }
                // Level with the title's last line.
                $height = $s->fontSize * $s->lineHeight;
                $this->slide->add($this->box('Slide Number', $x + $slot->x, $y + $child['y'] + $title->height - $height, $slot->width, $height, $this->text->slideOf($slot->destination, $s, $this->slide), wrap: false));
            }
        }
        $this->href = $outer;
    }

    private function textBox(Fragment $f, Source $source, float $x, float $y): void
    {
        assert($source->node instanceof Text);
        $lines = $this->text->lines($f);
        if (trim(implode('', array_map(static fn ($r): string => $r->text, [...TextWriter::textRuns($f->ops())]))) === '' && $source->style->background === null) {
            return;
        }
        $body = $this->text->textOf($f, $source, $this->slide);
        $title = !$this->slide->hasTitle && $source->node->headingLevel() !== null;
        $this->slide->hasTitle = $this->slide->hasTitle || $title;
        $this->shape($f, $source, $x, $y, $body, $lines > 1, $title ? 'Title' : 'Text');
    }

    /** A text's box, with its fill, border and padding on the one shape. */
    private function shape(Fragment $f, Source $source, float $x, float $y, string $body, bool $wrap, string $name): void
    {
        $s = $source->style;
        $b = $s->borderWidth;
        $uniform = $b->top->points > 0.0 && $b->top->points === $b->right->points && $b->top->points === $b->bottom->points && $b->top->points === $b->left->points;
        if (!$uniform && $b->horizontal() + $b->vertical() > 0.0) {
            // PowerPoint outlines a whole shape or nothing: the single edges are lines of their own.
            foreach ($f->ops() as $op) {
                if ($op instanceof Line && ($op->x1 === 0.0 && $op->x2 === $f->width || $op->y1 === 0.0 && $op->y2 === $f->height)) {
                    $this->lineShape($op, $x, $y);
                }
            }
        }
        $plain = $s->background === null && !$uniform;
        $extra = $wrap && $plain ? self::SLACK : 0.0;
        $this->text->maths->add($this->slide, $this->box(
            $name,
            $x - match ($s->textAlign) {
                TextAlign::Right => $extra,
                TextAlign::Center => $extra / 2,
                default => 0.0,
            },
            $y,
            $f->width + $extra,
            $f->height,
            $body,
            [$b->left->points + $s->padding->left->points, $b->top->points + $s->padding->top->points, $b->right->points + $s->padding->right->points, $b->bottom->points + $s->padding->bottom->points],
            $wrap,
            Xml::geometry($f->width, $f->height, $s->radius) . Xml::fill($s->background) . ($uniform ? Xml::line($s->borderColor, $b->top->points, $s->borderStyle->value === 'dashed' ? 'dash' : null) : Xml::line(null, 0.0)),
        ), groupable: $name !== 'Title');
    }

    /** @param array{float, float, float, float} $insets left, top, right, bottom */
    private function box(string $name, float $x, float $y, float $w, float $h, string $body, array $insets = [0.0, 0.0, 0.0, 0.0], bool $wrap = true, string $look = '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:noFill/>', string $anchor = 't'): string
    {
        $id = $this->slide->id();
        $holder = $name === 'Title' ? '<p:ph type="title"/>' : '';
        // A link around the whole box is the box's own, so its text keeps its color and has no underline.
        $click = $this->href === null || $name === 'Bullets' ? '/>' : '>' . $this->slide->click($this->href) . '</p:cNvPr>';

        return '<p:sp><p:nvSpPr><p:cNvPr id="' . $id . '" name="' . $name . ' ' . $id . '"' . $click . '<p:cNvSpPr' . ($holder === '' ? ' txBox="1"/>' : '><a:spLocks noGrp="1"/></p:cNvSpPr>') . "<p:nvPr>$holder</p:nvPr></p:nvSpPr><p:spPr>" . Xml::xfrm($x, $y, $w, $h) . $look . '</p:spPr>'
            . sprintf('<p:txBody><a:bodyPr wrap="%s" lIns="%d" tIns="%d" rIns="%d" bIns="%d" anchor="%s" rtlCol="0"><a:noAutofit/></a:bodyPr><a:lstStyle/>%s</p:txBody></p:sp>', $wrap ? 'square' : 'none', ...[...array_map(Xml::emu(...), $insets), $anchor, $body]);
    }

    /** The boxes and rules a container paints itself; a fill and an outline of the same box are one shape. */
    private function decoration(Fragment $f, float $x, float $y, ?ComputedStyle $own = null): void
    {
        $ops = $f->ops();
        if ($own !== null) {
            // A picture's or formula's own strokes follow its box's: keep only what BoxGeometry::decorate() paints.
            $box = new Fragment($f->width, $f->height);
            BoxGeometry::decorate($box, $own, true, true);
            $ops = $box->ops();
        }
        $fill = null;
        foreach ($ops as $op) {
            if ($op instanceof Rect && $op->fill !== null && $op->stroke === null) {
                if ($fill !== null) {
                    $this->rect($fill, null, $x, $y);
                }
                $fill = $op;
            } elseif ($op instanceof Rect && $op->stroke !== null) {
                $this->rect($fill, $op, $x, $y);
                $fill = null;
            } elseif ($op instanceof Line) {
                if ($fill !== null) {
                    $this->rect($fill, null, $x, $y);
                    $fill = null;
                }
                $this->lineShape($op, $x, $y);
            }
        }
        if ($fill !== null) {
            $this->rect($fill, null, $x, $y);
        }
    }

    private function rect(?Rect $fill, ?Rect $stroke, float $x, float $y): void
    {
        $r = $stroke ?? $fill;
        if ($r === null) {
            return;
        }
        $id = $this->slide->id();
        $this->slide->add('<p:sp><p:nvSpPr><p:cNvPr id="' . $id . '" name="Box ' . $id . '"/><p:cNvSpPr/><p:nvPr/></p:nvSpPr><p:spPr>'
            . Xml::xfrm($x + $r->x, $y + $r->y, $r->width, $r->height) . Xml::geometry($r->width, $r->height, $r->radius)
            . Xml::fill($fill->fill ?? $stroke?->fill) . Xml::line($stroke?->stroke, $stroke->strokeWidth ?? 0.0)
            . '</p:spPr></p:sp>');
    }

    private function lineShape(Line $l, float $x, float $y, ?string $dash = null): void
    {
        $id = $this->slide->id();
        $this->slide->add('<p:cxnSp><p:nvCxnSpPr><p:cNvPr id="' . $id . '" name="Line ' . $id . '"/><p:cNvCxnSpPr/><p:nvPr/></p:nvCxnSpPr><p:spPr>'
            . Xml::xfrm($x + min($l->x1, $l->x2), $y + min($l->y1, $l->y2), abs($l->x2 - $l->x1), abs($l->y2 - $l->y1))
            . '<a:prstGeom prst="line"><a:avLst/></a:prstGeom>' . Xml::line($l->color, $l->width, $dash ?? ($l->dashed ? 'dash' : null)) . '</p:spPr></p:cxnSp>');
    }

    /**
     * A box holding only text and lists, as paragraphs of one text body; null when it holds anything else.
     * Indents and the space between paragraphs are measured from the layout.
     */
    private function paragraphs(Fragment $f): ?string
    {
        $out = [];
        $bottom = null;
        $marks = $this->text->marks();
        if (!$this->collect($f, 0.0, 0.0, 0, null, $out, $bottom)) {
            $this->text->rewind($marks);

            return null;
        }

        return implode('', $out);
    }

    /** What a table cell holds, as paragraphs: a PowerPoint cell takes text and nothing else. */
    private function cellText(Fragment $f): string
    {
        $body = $this->paragraphs($f);
        if ($body === null) {
            $out = [];
            $bottom = null;
            $this->flatten($f, 0.0, $out, $bottom);
            $this->fidelity->approximated('boxes or columns in a table cell, written as lines of text', $f->source->path ?? 'table');
            $body = implode('', $out);
        }

        return $body;
    }

    /**
     * Every text under $f as a paragraph of its own; anything that isn't text is reported.
     *
     * @param list<string> $out
     */
    private function flatten(Fragment $f, float $y, array &$out, ?float &$bottom, ?Color $behind = null): void
    {
        $source = $f->source;
        $node = $source?->node;
        if ($node !== null && !$node instanceof TableCell) {
            $behind = $source->style->background ?? $behind;
        }
        $space = $bottom === null ? 0.0 : $y - $bottom;
        if ($source !== null && ($node instanceof Text || $node instanceof Equation)) {
            $out[] = $node instanceof Text
                ? $this->text->textOf($f, $source, $this->slide, before: $space, href: $this->href, highlight: $behind)
                : $this->text->equation($node, $source->style, $this->slide, before: $space);
            $bottom = $y + $f->height;

            return;
        }
        if ($source !== null && ($node instanceof Image || $node instanceof Svg || $node instanceof QrCode || $node instanceof PdfPage)) {
            $this->fidelity->dropped($node->debugName() . ' in a table cell', $source->path);
        }
        foreach ($f->children() as $child) {
            $this->flatten($child['fragment'], $y + $child['y'], $out, $bottom, $behind);
        }
    }

    /**
     * @param ?\stdClass $marker the item's marker (x, text, bullet), until its first paragraph takes it
     * @param list<string> $out
     * @param array{int, int} $kinds open bulleted and numbered lists
     */
    private function collect(Fragment $f, float $x, float $y, int $depth, ?\stdClass $marker, array &$out, ?float &$bottom, ?ListNode $list = null, array $kinds = [0, 0]): bool
    {
        $source = $f->source;
        $node = $source?->node;
        if ($source !== null && $node instanceof Text) {
            if ($marker !== null && $marker->text === $node) {
                $marker->x = $x;

                return true;
            }
            $s = $source->style;
            if ($s->background !== null || $s->borderWidth->horizontal() + $s->borderWidth->vertical() > 0.0) {
                return false;
            }
            $attrs = $depth > 0 ? sprintf(' marL="%d" indent="%d" lvl="%d"', Xml::emu($x), Xml::emu(($marker->x ?? $x) - $x), min(8, $depth - 1)) : '';
            $out[] = $this->text->textOf($f, $source, $this->slide, $attrs, $bottom === null ? 0.0 : $y - $bottom, $marker?->x === null ? '<a:buNone/>' : $marker->bullet, $this->href);
            if ($marker !== null) {
                $marker->x = null;
                $marker->text = null;
            }
            $bottom = $y + $f->height;

            return true;
        }
        if ($source !== null && $node instanceof Equation) {
            $attrs = $depth > 0 ? sprintf(' marL="%1$d" indent="0" lvl="%2$d"', Xml::emu($x), min(8, $depth - 1)) : '';
            $out[] = $this->text->equation($node, $source->style, $this->slide, $attrs, $bottom === null ? 0.0 : $y - $bottom);
            $bottom = $y + $f->height;

            return true;
        }
        if ($source !== null && !$node instanceof ListNode && !$node instanceof MarkedItem && !$node instanceof View && !$node instanceof TableCell) {
            return false;
        }
        if (!$node instanceof TableCell && $source !== null && array_filter($f->ops(), static fn ($op): bool => $op instanceof Rect || $op instanceof Line) !== []) {
            return false;
        }
        if ($source !== null && $node instanceof View && $source->style->direction === Direction::Row) {
            return false;
        }
        if ($node instanceof ListNode) {
            // As in the layout, bulleted and numbered lists count their depth separately: that picks the marker.
            $kinds[(int) $node->isOrdered()]++;
            $list = $node;
            $depth++;
        }
        if ($node instanceof MarkedItem) {
            $marker = (object) ['x' => null, 'text' => $node->marker, 'bullet' => self::bullet($node, $list, $kinds[(int) $list?->isOrdered()])];
        }
        foreach ($f->children() as $child) {
            if (!$this->collect($child['fragment'], $x + $child['x'], $y + $child['y'], $depth, $marker, $out, $bottom, $list, $kinds)) {
                return false;
            }
        }

        return true;
    }

    private static function bullet(MarkedItem $item, ?ListNode $list, int $depth): string
    {
        $style = $list?->markerStyle() ?? ListMarker::forDepth($list?->isOrdered() ?? false, $depth);
        $scheme = match ($style) {
            ListMarker::Decimal => 'arabicPeriod',
            ListMarker::LowerAlpha => 'alphaLcPeriod',
            ListMarker::UpperAlpha => 'alphaUcPeriod',
            ListMarker::LowerRoman => 'romanLcPeriod',
            ListMarker::UpperRoman => 'romanUcPeriod',
            default => null,
        };
        if ($scheme !== null) {
            $start = $list?->numbers()[0] ?? 1;

            return '<a:buFont typeface="+mj-lt"/><a:buAutoNum type="' . $scheme . '"' . ($start > 1 ? ' startAt="' . $start . '"' : '') . '/>';
        }

        return $item->label === '' ? '<a:buNone/>' : '<a:buFont typeface="Arial"/><a:buChar char="' . Xml::esc($item->label) . '"/>';
    }
}
