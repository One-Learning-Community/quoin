<?php

declare(strict_types=1);

namespace Quoin\Pptx\Map;

use Quoin\Layout\{Fragment, Source};
use Quoin\Paint\{Line, Rect};
use Quoin\Pptx\Package\{Slide, Xml};
use Quoin\Style\{Justify, TextAlign};
use Quoin\TableCell;
use Quoin\Value\Color;

/**
 * A laid-out table as a native one. Columns and rows are read off the placed cells, so a slice of a long table works too.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class TableWriter
{
    private const float SLACK = 1.0;

    /** @var list<array{fragment: Fragment, x: float, y: float, fill: ?Color, top: ?Line, bottom: ?Line}> */
    private array $cells = [];

    /** @param \Closure(Fragment): string $paragraphs */
    public function __construct(private readonly Slide $slide, private readonly \Closure $paragraphs)
    {
    }

    public function write(Fragment $f, Source $table, float $x, float $y): ?string
    {
        foreach ($f->children() as $child) {
            $this->find($child['fragment'], $child['x'], $child['y'], null, null, null);
        }
        if ($this->cells === []) {
            return null;
        }
        $lefts = self::edges(array_column($this->cells, 'x'));
        $tops = self::edges(array_column($this->cells, 'y'));
        $right = max(array_map(static fn (array $c): float => $c['x'] + $c['fragment']->width, $this->cells));
        $bottom = $f->height - $table->style->padding->bottom->points - $table->style->borderWidth->bottom->points;

        /** @var array<int, ?Line> $rules the line under each row */
        $rules = [];
        foreach ($this->cells as $cell) {
            $rules[self::at($tops, $cell['y'])] = $cell['bottom'];
        }

        /** @var array<int, array<int, string>> $grid */
        $grid = [];
        foreach ($this->cells as $cell) {
            $source = $cell['fragment']->source;
            assert($source !== null && $source->node instanceof TableCell);
            $col = self::at($lefts, $cell['x']);
            $row = self::at($tops, $cell['y']);
            $cols = min($source->node->colsSpanned(), count($lefts) - $col);
            $rows = min($source->node->rowsSpanned(), count($tops) - $row);
            $cell['bottom'] = $rules[$row + $rows - 1] ?? $cell['bottom'];
            for ($r = 0; $r < $rows; $r++) {
                for ($c = 0; $c < $cols; $c++) {
                    $grid[$row + $r][$col + $c] = '<a:tc' . ($c > 0 ? ' hMerge="1"' : '') . ($r > 0 ? ' vMerge="1"' : '') . '><a:txBody><a:bodyPr/><a:lstStyle/><a:p/></a:txBody><a:tcPr>'
                        . self::edging($cell, $source, $r === 0, $c === $cols - 1, $r === $rows - 1, $c === 0) . '</a:tcPr></a:tc>';
                }
            }
            $grid[$row][$col] = $this->cell($cell, $source, $cols, $rows);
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

    /** Collects the cells, each with the fill and rules of the row it lies in. */
    private function find(Fragment $f, float $x, float $y, ?Color $fill, ?Line $top, ?Line $bottom): void
    {
        if ($f->source?->node instanceof TableCell) {
            $this->cells[] = ['fragment' => $f, 'x' => $x, 'y' => $y, 'fill' => $fill, 'top' => $top, 'bottom' => $bottom];

            return;
        }
        foreach ($f->ops() as $op) {
            if ($op instanceof Rect && $op->fill !== null) {
                $fill = $op->fill;
            } elseif ($op instanceof Line && $op->y1 === $op->y2) {
                if ($op->y1 < $f->height / 2) {
                    $top = $op;
                } else {
                    $bottom = $op;
                }
            }
        }
        foreach ($f->children() as $child) {
            $this->find($child['fragment'], $x + $child['x'], $y + $child['y'], $fill, $top, $bottom);
        }
    }

    /** @param array{fragment: Fragment, x: float, y: float, fill: ?Color, top: ?Line, bottom: ?Line} $cell */
    private function cell(array $cell, Source $source, int $cols, int $rows): string
    {
        $s = $source->style;
        $body = ($this->paragraphs)($cell['fragment']);
        // Room for PowerPoint's rounding, from the padding away from the text: a column may be just as wide as its text.
        $left = $s->padding->left->points;
        $right = $s->padding->right->points;
        if ($s->textAlign === TextAlign::Right) {
            $left = max(0.0, $left - self::SLACK);
        } else {
            $right = max(0.0, $right - self::SLACK);
        }

        return '<a:tc' . ($cols > 1 ? " gridSpan=\"$cols\"" : '') . ($rows > 1 ? " rowSpan=\"$rows\"" : '') . '><a:txBody><a:bodyPr/><a:lstStyle/>' . ($body === '' ? '<a:p/>' : $body) . '</a:txBody>'
            . sprintf('<a:tcPr marL="%d" marR="%d" marT="%d" marB="%d" anchor="%s">', Xml::emu($left), Xml::emu($right), Xml::emu($s->padding->top->points), Xml::emu($s->padding->bottom->points), match ($s->justify) {
                Justify::Center => 'ctr',
                Justify::End => 'b',
                default => 't',
            })
            . self::edging($cell, $source) . '</a:tcPr></a:tc>';
    }

    /**
     * A cell's lines and fill. Each cell a merged one covers has them too, with only the lines on the outside.
     *
     * @param array{fragment: Fragment, x: float, y: float, fill: ?Color, top: ?Line, bottom: ?Line} $cell
     */
    private static function edging(array $cell, Source $source, bool $top = true, bool $right = true, bool $bottom = true, bool $left = true): string
    {
        $s = $source->style;
        $b = $s->borderWidth;
        $edge = static fn (string $tag, bool $outside, float $own, ?Line $row = null): string => match (true) {
            !$outside => Xml::line(null, 0.0, null, $tag),
            $own > 0.0 => Xml::line($s->borderColor, $own, $s->borderStyle->value === 'dashed' ? 'dash' : null, $tag),
            default => Xml::line($row?->color, $row->width ?? 0.0, $row !== null && $row->dashed ? 'dash' : null, $tag),
        };

        return $edge('a:lnL', $left, $b->left->points) . $edge('a:lnR', $right, $b->right->points)
            . $edge('a:lnT', $top, $b->top->points, $cell['top']) . $edge('a:lnB', $bottom, $b->bottom->points, $cell['bottom'])
            . Xml::fill($s->background ?? $cell['fill']);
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
