<?php

declare(strict_types=1);

namespace Quoin\Pptx\Map;

use Quoin\Layout\{CellPlace, Fragment, Source};
use Quoin\Pptx\Package\{Slide, Xml};
use Quoin\Style\{BorderStyle, ComputedStyle, Justify, TextAlign};
use Quoin\TableCell;

/**
 * A laid-out table as a native one. Columns and rows are read off the placed cells, so a slice of a long table works too.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class TableWriter
{
    private const float SLACK = 1.0;

    /** @var list<array{fragment: Fragment, x: float, y: float, place: CellPlace, opacity: float}> */
    private array $cells = [];

    /** @var array<int, CellPlace> a cell's place in each row, for the row's own look */
    private array $rows = [];
    /** The most border and padding any row has beside its cells. */
    private float $before = 0.0;
    private float $after = 0.0;

    /** @param \Closure(Fragment): string $paragraphs */
    public function __construct(private readonly Slide $slide, private readonly Palette $palette, private readonly Maths $maths, private readonly \Closure $paragraphs)
    {
    }

    public function write(Fragment $f, Source $table, float $x, float $y): ?string
    {
        $start = $table->style->borderWidth->left->points + $table->style->padding->left->points;
        foreach ($f->children() as $child) {
            $this->find($child['fragment'], $child['x'], $child['y']);
        }
        if ($this->cells === []) {
            return null;
        }
        foreach ($this->cells as $i => $cell) {
            $row = $cell['place']->row;
            $this->before = max($this->before, $row->borderWidth->left->points + $row->padding->left->points);
            $this->after = max($this->after, $row->borderWidth->right->points + $row->padding->right->points);
            $this->cells[$i]['x'] = $start + $cell['place']->column;
            $this->cells[$i]['y'] -= self::above($cell['place']);
        }
        // The columns line up in every row; what the rows have beside their cells goes to the outer columns.
        $columns = self::edges(array_column($this->cells, 'x'));
        $lefts = array_map(fn (float $x, int $i): float => $i === 0 ? $x : $x + $this->before, $columns, array_keys($columns));
        $tops = self::edges(array_column($this->cells, 'y'));
        $right = max(array_map(static fn (array $c): float => $c['x'] + $c['fragment']->width, $this->cells)) + $this->before + $this->after;
        // A part that goes on over the next slide ends at its last row.
        $bottom = $f->height - ($table->unfinished ? 0.0 : $table->style->padding->bottom->points + $table->style->borderWidth->bottom->points);
        foreach ($this->cells as $cell) {
            $this->rows[self::at($tops, $cell['y'])] = $cell['place'];
        }

        /** @var array<int, array<int, string>> $grid */
        $grid = [];
        foreach ($this->cells as $cell) {
            $source = $cell['fragment']->source;
            assert($source !== null && $source->node instanceof TableCell);
            $col = self::at($columns, $cell['x']);
            $row = self::at($tops, $cell['y']);
            $cols = min($source->node->colsSpanned(), count($lefts) - $col);
            $rows = min($source->node->rowsSpanned(), count($tops) - $row);
            $end = $this->rows[$row + $rows - 1] ?? $cell['place'];
            $outer = [$col === 0, $col + $cols === count($lefts)];
            for ($r = 0; $r < $rows; $r++) {
                for ($c = 0; $c < $cols; $c++) {
                    $grid[$row + $r][$col + $c] = Xml::fade('<a:tc' . ($c > 0 ? ' hMerge="1"' : '') . ($r > 0 ? ' vMerge="1"' : '') . '><a:txBody><a:bodyPr/><a:lstStyle/><a:p/></a:txBody><a:tcPr>'
                        . $this->edging($cell['place'], $end, $outer, $source, $r === 0, $c === $cols - 1, $r === $rows - 1, $c === 0) . '</a:tcPr></a:tc>', $cell['opacity']);
                }
            }
            $grid[$row][$col] = $this->maths->fade($this->cell($cell, $end, $outer, $source, $cols, $rows), $cell['opacity']);
        }

        $xml = '';
        foreach ($lefts as $i => $left) {
            $xml .= '<a:gridCol w="' . Xml::emu(($lefts[$i + 1] ?? $right) - $left) . '"/>';
        }
        $xml = '<a:tbl><a:tblPr/><a:tblGrid>' . $xml . '</a:tblGrid>';
        foreach ($tops as $r => $top) {
            $xml .= '<a:tr h="' . Xml::emu(($tops[$r + 1] ?? $bottom) - $top) . '">';
            foreach (array_keys($lefts) as $c) {
                $xml .= $grid[$r][$c] ?? '<a:tc><a:txBody><a:bodyPr/><a:lstStyle/><a:p/></a:txBody><a:tcPr/></a:tc>';
            }
            $xml .= '</a:tr>';
        }
        $id = $this->slide->id();

        return '<p:graphicFrame><p:nvGraphicFramePr><p:cNvPr id="' . $id . '" name="Table ' . $id . '"/><p:cNvGraphicFramePr><a:graphicFrameLocks noGrp="1"/></p:cNvGraphicFramePr><p:nvPr/></p:nvGraphicFramePr>'
            . Xml::xfrm($x + $lefts[0], $y + $tops[0], $right - $lefts[0], $bottom - $tops[0], 'p:xfrm')
            . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/table">' . $xml . '</a:tbl></a:graphicData></a:graphic></p:graphicFrame>';
    }

    /** Collects the cells, each with the opacity of the row it lies in. */
    private function find(Fragment $f, float $x, float $y, float $opacity = 1.0): void
    {
        $opacity *= $f->opacity ?? 1.0;
        $place = $f->source?->place;
        if ($place !== null) {
            $this->cells[] = ['fragment' => $f, 'x' => $x, 'y' => $y, 'place' => $place, 'opacity' => $opacity];

            return;
        }
        foreach ($f->children() as $child) {
            $this->find($child['fragment'], $x + $child['x'], $y + $child['y'], $opacity);
        }
    }

    /** What the row has above its cells here. */
    private static function above(CellPlace $place): float
    {
        return $place->first ? $place->row->borderWidth->top->points + $place->row->padding->top->points : 0.0;
    }

    /**
     * @param array{fragment: Fragment, x: float, y: float, place: CellPlace, opacity: float} $cell
     * @param array{bool, bool} $outer whether it is in the first column, and in the last
     */
    private function cell(array $cell, CellPlace $end, array $outer, Source $source, int $cols, int $rows): string
    {
        $s = $source->style;
        $body = $this->palette->on($cell['place']->row->background, fn (): string => $this->palette->on($s->background, fn (): string => ($this->paragraphs)($cell['fragment'])));
        // Room for PowerPoint's rounding, from the padding away from the text: a column may be just as wide as its text.
        [$left, $right] = [$s->padding->left->points, $s->padding->right->points];
        $row = $cell['place']->row;
        if ($outer[0]) {
            // Where the row puts it, and as wide as the row makes it.
            $own = $row->borderWidth->left->points + $row->padding->left->points;
            $left += $own;
            $right += $this->before - $own;
        }
        $right += $outer[1] ? $this->after : 0.0;
        if ($s->textAlign === TextAlign::Right) {
            $left = max(0.0, $left - self::SLACK);
        } else {
            $right = max(0.0, $right - self::SLACK);
        }

        return '<a:tc' . ($cols > 1 ? " gridSpan=\"$cols\"" : '') . ($rows > 1 ? " rowSpan=\"$rows\"" : '') . '><a:txBody><a:bodyPr/><a:lstStyle/>' . ($body === '' ? '<a:p/>' : $body) . '</a:txBody>'
            . sprintf('<a:tcPr marL="%d" marR="%d" marT="%d" marB="%d" anchor="%s">', Xml::emu($left), Xml::emu($right), Xml::emu($s->padding->top->points + self::above($cell['place'])), Xml::emu($s->padding->bottom->points + ($end->last ? $end->row->padding->bottom->points : 0.0)), match ($s->justify) {
                Justify::Center => 'ctr',
                Justify::End => 'b',
                default => 't',
            })
            . $this->edging($cell['place'], $end, $outer, $source) . '</a:tcPr></a:tc>';
    }

    /**
     * A cell's lines and fill. Each cell a merged one covers has them too, with only the lines on the outside.
     *
     * @param CellPlace $end a place in the last row it is in
     * @param array{bool, bool} $outer whether it is in the first column, and in the last
     */
    private function edging(CellPlace $place, CellPlace $end, array $outer, Source $source, bool $top = true, bool $right = true, bool $bottom = true, bool $left = true): string
    {
        $s = $source->style;
        $edge = function (string $tag, bool $outside, float $own, float $rows, ComputedStyle $row) use ($s): string {
            [$width, $of] = $own > 0.0 ? [$own, $s] : [$rows, $row];

            return $outside && $width > 0.0
                ? $this->palette->line($of->borderColor, $width, $of->borderStyle === BorderStyle::Dashed ? 'dash' : null, $tag)
                : $this->palette->line(null, 0.0, null, $tag);
        };
        [$b, $row, $last] = [$s->borderWidth, $place->row, $end->row];

        return $edge('a:lnL', $left, $b->left->points, $outer[0] ? $row->borderWidth->left->points : 0.0, $row)
            . $edge('a:lnR', $right, $b->right->points, $outer[1] ? $row->borderWidth->right->points : 0.0, $row)
            . $edge('a:lnT', $top, $b->top->points, $place->first ? $row->borderWidth->top->points : 0.0, $row)
            . $edge('a:lnB', $bottom, $b->bottom->points, $end->last ? $last->borderWidth->bottom->points : 0.0, $last)
            . $this->palette->fill($s->background ?? $row->background);
    }

    /**
     * @param list<float> $values
     * @return list<float> distinct, ascending
     */
    private static function edges(array $values): array
    {
        sort($values);
        $out = [];
        foreach ($values as $v) {
            if ($out === [] || $v - $out[count($out) - 1] > 0.05) {
                $out[] = $v;
            }
        }

        return $out;
    }

    /** @param list<float> $edges */
    private static function at(array $edges, float $value): int
    {
        foreach ($edges as $i => $edge) {
            if (abs($edge - $value) <= 0.05) {
                return $i;
            }
        }

        return 0;
    }
}
