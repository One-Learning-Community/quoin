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
    /** How far what is being written is faded, by its own opacity and that of the boxes around it. */
    private float $opacity = 1.0;
    /** The bottom of the box that cuts off what is being written, if one does. */
    private ?float $cut = null;
    /** The same within a list, table cell or the notes, from the top of its box. */
    private ?float $inner = null;
    /** @var array<int, ?array{scheme: string, start: int, next: int}> the numbering PowerPoint is counting, by level */
    private array $counting = [];

    public function __construct(private readonly Slide $slide, private readonly TextWriter $text, private readonly Fidelity $fidelity, private readonly Pictures $pictures)
    {
    }

    public function write(PlacedPage $page): void
    {
        $this->text->palette->useLayout($page->page?->slideLayoutName(), array_any($page->layers, static fn (array $layer): bool => self::hasHeading($layer['fragment'])));
        $this->text->palette->on(null, function () use ($page): void {
            foreach ($page->layers as $layer) {
                $this->fragment($layer['fragment'], $layer['x'], $layer['y']);
                // What follows a layer that paints the whole page lies on its color.
                $this->text->palette->cover(self::covering($layer['fragment'], $layer['x'], $layer['y'], $page));
            }
        });
    }

    private static function hasHeading(Fragment $f): bool
    {
        $node = $f->source?->node;

        return $node instanceof Text && $node->headingLevel() !== null || array_any($f->children(), static fn (array $child): bool => self::hasHeading($child['fragment']));
    }

    private static function covering(Fragment $f, float $x, float $y, PlacedPage $page): ?Color
    {
        $color = null;
        if ($x > 1.0 || $y > 1.0 || $x + $f->width < $page->width - 1.0 || $y + $f->height < $page->height - 1.0) {
            return null;
        }
        foreach ($f->ops() as $op) {
            if ($op instanceof Rect && $op->fill !== null && $x + $op->x <= 1.0 && $y + $op->y <= 1.0 && $x + $op->x + $op->width >= $page->width - 1.0 && $y + $op->y + $op->height >= $page->height - 1.0) {
                $color = $op->fill;
            }
        }
        foreach ($f->children() as $child) {
            $color = self::covering($child['fragment'], $x + $child['x'], $y + $child['y'], $page) ?? $color;
        }

        return $color;
    }

    private function fragment(Fragment $f, float $x, float $y): void
    {
        $node = $f->source?->node;
        $cut = $this->cut;
        if ($cut !== null && $y >= $cut - 0.01 && $f->height > 0.0) {
            return;
        }
        if ($f->clip !== null) {
            $this->cut = min($cut ?? INF, $y + $f->clip[1] + $f->clip[3]);
        }
        // What sits in a box of its own moves with it. One shape, such as a text with a background, needs no group.
        $boxed = $node instanceof Toc || array_any($f->ops(), static fn (Op $op): bool => $op instanceof Rect);
        $opacity = $f->opacity ?? 1.0;
        $faded = $this->opacity;
        $this->opacity *= $opacity;
        if ($boxed || $opacity < 1.0) {
            $this->slide->beginGroup($boxed, $opacity);
        }
        $outer = $this->href;
        if ($node instanceof Link) {
            $this->href = $node->uri();
        }
        $this->content($f, $x, $y);
        $this->href = $outer;
        $this->opacity = $faded;
        $this->cut = $cut;
        if ($boxed || $opacity < 1.0) {
            $this->slide->endGroup($x, $y, $f->width, $f->height);
        }
    }

    private function content(Fragment $f, float $x, float $y): void
    {
        $source = $f->source;
        $node = $source?->node;
        $picture = $node instanceof Image || $node instanceof Svg || $node instanceof QrCode;
        if ($source !== null && $this->cut !== null && $y + $f->height > $this->cut + 0.5 && ($picture || $node instanceof Equation || $node instanceof Table)) {
            $this->fidelity->approximated($node->debugName() . ' cut off by its box, shown whole', $source->path);
        }
        if ($source !== null && $node instanceof Text) {
            $this->textBox($f, $source, $x, $y);

            return;
        }
        if ($source !== null && $node instanceof PageNumber) {
            $this->shape($f, $source, $x, $y, $this->text->palette->on($source->style->background, fn (): string => $this->text->pageNumber($node, $source->style, $this->slide)), false, 'Slide Number');

            return;
        }
        if ($source !== null && $picture) {
            $this->decoration($f, $x, $y, $source->style);
            $behind = $source->style->background;
            $plate = $node instanceof QrCode ? $this->text->palette->on($behind, fn (): ?Color => $this->text->palette->plate($source->style->color)) : null;
            if ($plate !== null) {
                $behind = $plate;
                $this->slide->add($this->box('Plate', $x, $y, $f->width, $f->height, '<a:p><a:endParaRPr/></a:p>', look: Xml::geometry($f->width, $f->height, $source->style->radius) . Xml::fill($plate)));
            }
            $xml = $this->text->palette->on($behind, fn (): ?string => $this->pictures->write($node, $f, $source, $this->slide, $x, $y, $this->href));
            if ($xml !== null) {
                $this->slide->add($xml);
            }

            return;
        }
        if ($source !== null && $node instanceof Equation) {
            $this->decoration($f, $x, $y, $source->style);
            $insets = self::insets($source->style);
            $box = $this->box('Equation', $x, $y, $f->width, $f->height, $this->text->palette->on($source->style->background, fn (): string => $this->text->equation($node, $source->style, $this->slide)), $insets, anchor: 'ctr');
            $picture = $this->text->palette->on($source->style->background, fn (): ?string => $this->pictures->equation($node, $source, $this->slide, $x + $insets[0], $y + $insets[1], $f->width - $insets[0] - $insets[2], $f->height - $insets[1] - $insets[3]));
            $this->text->maths->add($this->slide, $box, $picture);

            return;
        }
        if ($source !== null && $node instanceof Table) {
            $this->decoration($f, $x, $y);
            $xml = $this->text->palette->on($source->style->background, fn (): ?string => (new TableWriter($this->slide, $this->text->palette, $this->text->maths, $this->cellText(...)))->write($f, $source, $x, $y));
            if ($xml !== null) {
                $this->text->maths->add($this->slide, $xml, groupable: false);
            }

            return;
        }
        if ($source !== null && $node instanceof ListNode) {
            $top = 0.0;
            $paragraphs = $this->text->palette->on($source->style->background, function () use ($f, &$top): ?string {
                return $this->paragraphs($f, $top);
            });
            if ($paragraphs !== null) {
                $this->decoration($f, $x, $y);
                if ($paragraphs !== '') {
                    $this->text->maths->add($this->slide, $this->box('Bullets', $x, $y, $f->width + self::SLACK, $f->height, $paragraphs, [0.0, $top, self::insets($source->style)[2], 0.0]));
                }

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
        $this->text->palette->on($source?->style->background, function () use ($f, $x, $y): void {
            $item = $f->source?->node;
            foreach ($f->children() as $child) {
                $label = $item instanceof MarkedItem && $item->marker !== null && $child['fragment']->source?->node === $item->marker;
                $this->fragment($child['fragment'], $x + $child['x'] - ($label ? ($item->gutter - $item->gap) * $f->source->scale - $child['fragment']->width : 0.0), $y + $child['y']);
            }
        });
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
        if (trim(implode('', array_map(static fn ($r): string => $r->text, [...TextWriter::textRuns($f->ops())]))) === '' && $source->style->background === null && $source->style->borderWidth->horizontal() + $source->style->borderWidth->vertical() <= 0.0) {
            return;
        }
        $title = !$this->slide->hasTitle && $source->node->headingLevel() !== null;
        // A faded title says its color, so that there is one to fade.
        $this->text->title = $title && $this->opacity >= 1.0;
        $body = $this->text->palette->on($source->style->background, fn (): string => $this->text->textOf($f, $source, $this->slide));
        $this->text->title = false;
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
            self::insets($s),
            $wrap,
            Xml::geometry($f->width, $f->height, $s->radius) . $this->text->palette->fill($s->background) . ($uniform ? $this->text->palette->line($s->borderColor, $b->top->points, $s->borderStyle->value === 'dashed' ? 'dash' : null) : $this->text->palette->line(null, 0.0)),
        ), groupable: $name !== 'Title');
    }

    /** @return array{float, float, float, float} from the box's edges to what is in it: left, top, right, bottom */
    private static function insets(ComputedStyle $s): array
    {
        [$b, $p] = [$s->borderWidth, $s->padding];

        return [$b->left->points + $p->left->points, $b->top->points + $p->top->points, $b->right->points + $p->right->points, $b->bottom->points + $p->bottom->points];
    }

    /** @param array{float, float, float, float} $insets left, top, right, bottom */
    private function box(string $name, float $x, float $y, float $w, float $h, string $body, array $insets = [0.0, 0.0, 0.0, 0.0], bool $wrap = true, string $look = '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:noFill/>', string $anchor = 't'): string
    {
        // PowerPoint cuts text off at its own box only. An equation is centered in its box, so it is left whole.
        $cut = $this->cut !== null && $name !== 'Equation';
        $h = $cut ? min($h, $this->cut - $y) : $h;
        $id = $this->slide->id();
        $holder = $name === 'Title' ? '<p:ph type="' . Slide::TITLE . '"/>' : '';
        // A link around the whole box is the box's own, so its text keeps its color and has no underline.
        $click = $this->href === null || $name === 'Bullets' ? '/>' : '>' . $this->slide->click($this->href) . '</p:cNvPr>';

        return '<p:sp><p:nvSpPr><p:cNvPr id="' . $id . '" name="' . $name . ' ' . $id . '"' . $click . '<p:cNvSpPr' . ($holder === '' ? ' txBox="1"/>' : '><a:spLocks noGrp="1"/></p:cNvSpPr>') . "<p:nvPr>$holder</p:nvPr></p:nvSpPr><p:spPr>" . Xml::xfrm($x, $y, $w, $h) . $look . '</p:spPr>'
            . sprintf('<p:txBody><a:bodyPr' . ($cut ? ' vertOverflow="clip"' : '') . ' vert="horz" wrap="%s" lIns="%d" tIns="%d" rIns="%d" bIns="%d" anchor="%s" rtlCol="0"><a:noAutofit/></a:bodyPr><a:lstStyle/>%s</p:txBody></p:sp>', $wrap ? 'square' : 'none', ...[...array_map(Xml::emu(...), $insets), $anchor, $body]);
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
        $height = $this->cut === null ? $r->height : min($r->height, $this->cut - $y - $r->y);
        $id = $this->slide->id();
        $this->slide->add('<p:sp><p:nvSpPr><p:cNvPr id="' . $id . '" name="Box ' . $id . '"/><p:cNvSpPr/><p:nvPr/></p:nvSpPr><p:spPr>'
            . Xml::xfrm($x + $r->x, $y + $r->y, $r->width, $height) . Xml::geometry($r->width, $height, $r->radius)
            . $this->text->palette->fill($fill->fill ?? $stroke?->fill) . $this->text->palette->line($stroke?->stroke, $stroke->strokeWidth ?? 0.0)
            . '</p:spPr></p:sp>');
    }

    private function lineShape(Line $l, float $x, float $y, ?string $dash = null): void
    {
        $from = $y + min($l->y1, $l->y2);
        $height = abs($l->y2 - $l->y1);
        if ($this->cut !== null) {
            if ($from >= $this->cut) {
                return;
            }
            $height = min($height, $this->cut - $from);
        }
        $id = $this->slide->id();
        $this->slide->add('<p:cxnSp><p:nvCxnSpPr><p:cNvPr id="' . $id . '" name="Line ' . $id . '"/><p:cNvCxnSpPr/><p:nvPr/></p:nvCxnSpPr><p:spPr>'
            . Xml::xfrm($x + min($l->x1, $l->x2), $from, abs($l->x2 - $l->x1), $height)
            . '<a:prstGeom prst="line"><a:avLst/></a:prstGeom>' . $this->text->palette->line($l->color, $l->width, $dash ?? ($l->dashed ? 'dash' : null)) . '</p:spPr></p:cxnSp>');
    }

    /**
     * A box holding only text and lists, as paragraphs of one text body; null when it holds anything else.
     * Indents and the space between paragraphs are measured from the layout.
     *
     * @param float $top where the first paragraph starts
     */
    private function paragraphs(Fragment $f, float &$top = 0.0): ?string
    {
        $out = [];
        $bottom = null;
        $first = null;
        $this->counting = [];
        $this->inner = null;
        $marks = $this->text->marks();
        if (!$this->collect($f, 0.0, 0.0, 0, null, $out, $bottom, $first, root: true)) {
            $this->text->rewind($marks);

            return null;
        }
        $top = $first ?? 0.0;

        return implode('', $out);
    }

    /**
     * Speaker notes, laid out in a column: they take paragraphs and lists, and nothing else.
     *
     * @param list<Fragment> $parts
     */
    public function notes(array $parts): void
    {
        $this->text->notes = true;
        try {
            $body = implode('', array_map(fn (Fragment $f): string => $this->plain($f, 'speaker notes', $f->source->path ?? 'notes'), $parts));
            $this->slide->add($this->text->maths->asText($body === '' ? '<a:p/>' : $body));
        } finally {
            $this->text->notes = false;
        }
    }

    /** What a table cell holds, as paragraphs: a PowerPoint cell takes text and nothing else. */
    private function cellText(Fragment $f): string
    {
        return $this->plain($f, 'a table cell', $f->source->path ?? 'table');
    }

    private function plain(Fragment $f, string $where, string $path): string
    {
        $body = $this->paragraphs($f);
        if ($body === null) {
            $out = [];
            $bottom = null;
            $this->inner = null;
            $this->flatten($f, 0.0, $out, $bottom, $where);
            $this->fidelity->approximated("boxes or columns in $where, written as lines of text", $path);
            $body = implode('', $out);
        }

        return $body;
    }

    /**
     * Every text under $f as a paragraph of its own; anything that isn't text is reported.
     *
     * @param list<string> $out
     */
    private function flatten(Fragment $f, float $y, array &$out, ?float &$bottom, string $where, ?Color $behind = null): void
    {
        $source = $f->source;
        $node = $source?->node;
        if ($node !== null && !$node instanceof TableCell) {
            $own = $source->style->background;
            $behind = $this->text->palette->highlights($own) ? $own : $behind;
        }
        [$f, $source] = $this->cutOff($f, $source, $y);
        if ($f === null) {
            return;
        }
        $space = $bottom === null ? 0.0 : $y - $bottom;
        if ($source !== null && $node instanceof PageNumber) {
            $out[] = $this->text->pageNumber($node, $source->style, $this->slide);
            $bottom = $y + $f->height;

            return;
        }
        if ($source !== null && $node instanceof Equation && $this->href !== null) {
            $this->fidelity->dropped("link around an equation in $where", $source->path);
        }
        if ($source !== null && ($node instanceof Text || $node instanceof Equation)) {
            $out[] = $node instanceof Text
                ? $this->text->textOf($f, $source, $this->slide, before: $space, href: $this->href, highlight: $behind)
                : $this->text->equation($node, $source->style, $this->slide, before: $space);
            $bottom = $y + $f->height;

            return;
        }
        if ($source !== null && ($node instanceof Image || $node instanceof Svg || $node instanceof QrCode || $node instanceof PdfPage || $node instanceof Toc)) {
            $this->fidelity->dropped($node->debugName() . ' in ' . $where, $source->path);
        }
        $outer = $this->href;
        $this->href = $node instanceof Link ? $node->uri() : $outer;
        $inner = $this->enter($f, $y);
        foreach ($f->children() as $child) {
            $from = count($out);
            $this->flatten($child['fragment'], $y + $child['y'], $out, $bottom, $where, $behind);
            $this->fade($out, $from, $child['fragment']);
        }
        $this->href = $outer;
        $this->inner = $inner;
    }

    /** Takes on the clip of a box in a list or a cell; what to go back to after it. */
    private function enter(Fragment $f, float $y): ?float
    {
        $outer = $this->inner;
        if ($f->clip !== null) {
            $this->inner = min($outer ?? INF, $y + $f->clip[1] + $f->clip[3]);
        }

        return $outer;
    }

    /**
     * What is left of something in a list or a cell where its box is cut off: null when it lies below that, and the
     * lines above it for a text. Anything else is left whole, and reported.
     *
     * @return array{?Fragment, ?Source}
     */
    private function cutOff(Fragment $f, ?Source $source, float $y): array
    {
        if ($f->clip !== null && $source !== null && $source->node instanceof Text) {
            $room = min($this->inner ?? INF, $y + $f->clip[1] + $f->clip[3]) - $y;
        } elseif ($this->inner !== null) {
            $room = $this->inner - $y;
        } else {
            return [$f, $source];
        }
        if ($room <= 0.01 && $f->height > 0.0) {
            return [null, null];
        }
        if ($source !== null && $source->node instanceof Text) {
            $lines = [...TextWriter::textRuns($f->ops())];
            $shown = array_values(array_filter($lines, static fn (TextRun $run): bool => $run->baseline <= $room + 0.5));
            if (count($shown) < count($lines)) {
                $part = new Fragment($f->width, min($f->height, $room));
                array_map($part->addOp(...), $shown);

                return $shown === [] ? [null, null] : [$part, new Source($source->node, $source->style, $source->path, $source->resumed, true, $source->place, $source->scale)];
            }
        } elseif ($source !== null && $source->node instanceof Equation && $f->height > $room + 0.5) {
            $this->fidelity->approximated($source->node->debugName() . ' cut off by its box, shown whole', $source->path);
        }

        return [$f, $source];
    }

    /**
     * Fades the paragraphs from $from on, which came from $f, by its own opacity.
     *
     * @param list<string> $out
     */
    private function fade(array &$out, int $from, Fragment $f): void
    {
        if ($f->opacity !== null) {
            $faded = array_map(fn (string $p): string => $this->text->maths->fade($p, $f->opacity), array_slice($out, $from));
            $out = [...array_slice($out, 0, $from), ...$faded];
        }
    }

    /**
     * @param ?\stdClass $marker the item's marker (x, room, text, bullet, scheme, number, path), until its first paragraph takes it
     * @param list<string> $out
     * @param ?float $first where the first paragraph starts
     * @param array{int, int} $kinds open bulleted and numbered lists
     * @param bool $root whether $f is the box itself, which the caller draws
     */
    private function collect(Fragment $f, float $x, float $y, int $depth, ?\stdClass $marker, array &$out, ?float &$bottom, ?float &$first, ?ListNode $list = null, array $kinds = [0, 0], bool $root = false): bool
    {
        $source = $f->source;
        $node = $source?->node;
        [$f, $source] = $this->cutOff($f, $source, $y);
        if ($f === null) {
            return true;
        }
        if ($source !== null && $node instanceof Text) {
            if ($marker !== null && $marker->text === $node) {
                // The layout lines labels up on the right, but PowerPoint writes them from the left: all start with the widest.
                $marker->x = $x - ($marker->room - $f->width);

                return true;
            }
            $s = $source->style;
            if ($s->background !== null || $s->borderWidth->horizontal() + $s->borderWidth->vertical() > 0.0) {
                return false;
            }
            $attrs = $depth > 0 ? sprintf(' marL="%d" indent="%d" lvl="%d"', Xml::emu($x), Xml::emu(($marker->x ?? $x) - $x), min(8, $depth - 1)) : '';
            $out[] = $this->text->textOf($f, $source, $this->slide, $attrs, $bottom === null ? 0.0 : $y - $bottom, $this->take($marker, $depth), $this->href);
            $first ??= $y;
            $bottom = $y + $f->height;

            return true;
        }
        if ($source !== null && $node instanceof Equation) {
            if ($this->href !== null) {
                // An equation takes a link only on a box of its own.
                return false;
            }
            $attrs = $depth > 0 ? sprintf(' marL="%d" indent="%d" lvl="%d"', Xml::emu($x), Xml::emu(($marker->x ?? $x) - $x), min(8, $depth - 1)) : '';
            $out[] = $this->text->equation($node, $source->style, $this->slide, $attrs, $bottom === null ? 0.0 : $y - $bottom, $this->take($marker, $depth));
            $first ??= $y;
            $bottom = $y + $f->height;

            return true;
        }
        if ($source !== null && !$node instanceof ListNode && !$node instanceof MarkedItem && !$node instanceof View && !$node instanceof Link && !$node instanceof TableCell) {
            return false;
        }
        if (!$root && !$node instanceof TableCell && $source !== null && array_filter($f->ops(), static fn ($op): bool => $op instanceof Rect || $op instanceof Line) !== []) {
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
            $marker = self::marker($node, $list, $kinds[(int) $list?->isOrdered()], $source->path ?? 'list', $source->scale ?? 1.0);
        }
        $outer = $this->href;
        $this->href = $node instanceof Link ? $node->uri() : $outer;
        $inner = $this->enter($f, $y);
        try {
            foreach ($f->children() as $child) {
                $from = count($out);
                if (!$this->collect($child['fragment'], $x + $child['x'], $y + $child['y'], $depth, $marker, $out, $bottom, $first, $list, $kinds)) {
                    return false;
                }
                $this->fade($out, $from, $child['fragment']);
            }
        } finally {
            $this->href = $outer;
            $this->inner = $inner;
        }

        return true;
    }

    private static function marker(MarkedItem $item, ?ListNode $list, int $depth, string $path, float $scale): \stdClass
    {
        $scheme = match ($list?->markerStyle() ?? ListMarker::forDepth($list?->isOrdered() ?? false, $depth)) {
            ListMarker::Decimal => 'arabicPeriod',
            ListMarker::LowerAlpha => 'alphaLcPeriod',
            ListMarker::UpperAlpha => 'alphaUcPeriod',
            ListMarker::LowerRoman => 'romanLcPeriod',
            ListMarker::UpperRoman => 'romanUcPeriod',
            default => null,
        };
        $bullet = $item->label === '' ? '<a:buNone/>' : '<a:buFont typeface="Arial"/><a:buChar char="' . Xml::esc($item->label) . '"/>';

        return (object) ['x' => null, 'room' => ($item->gutter - $item->gap) * $scale, 'text' => $item->marker, 'bullet' => $bullet, 'scheme' => $scheme, 'number' => $item->number, 'path' => $path];
    }

    /** The bullet for the next paragraph, which uses the marker up; none when the item's first paragraph has it already. */
    private function take(?\stdClass $marker, int $depth): string
    {
        $level = max(0, min(8, $depth - 1));
        $this->counting = array_filter($this->counting, static fn (int $l): bool => $l <= $level, ARRAY_FILTER_USE_KEY);
        $counting = $this->counting[$level] ?? null;
        $this->counting[$level] = null;
        if ($marker?->x === null) {
            return '<a:buNone/>';
        }
        $marker->x = null;
        $marker->text = null;
        if ($marker->scheme === null) {
            return $marker->bullet;
        }
        // PowerPoint counts on through paragraphs that say the same start, and starts again at any other.
        $number = max(1, min(32767, $marker->number));
        $goesOn = $counting !== null && $counting['scheme'] === $marker->scheme && $counting['next'] === $number;
        $start = $goesOn ? $counting['start'] : $number;
        if ($number !== $marker->number || (!$goesOn && $counting !== null && $counting['scheme'] === $marker->scheme && $counting['start'] === $start)) {
            $this->fidelity->approximated("list number {$marker->number}, which PowerPoint counts differently", $marker->path);
        }
        $this->counting[$level] = ['scheme' => $marker->scheme, 'start' => $start, 'next' => $number + 1];

        return '<a:buFont typeface="+mj-lt"/><a:buAutoNum type="' . $marker->scheme . '"' . ($start > 1 ? ' startAt="' . $start . '"' : '') . '/>';
    }
}
