<?php

declare(strict_types=1);

namespace Quoin\Backend\PhpPdf;

use Dskripchenko\PhpPdf\Font\Ttf\{CompositeGlyph, SimpleGlyph, TtfFile};
use Phactorial\Exception\UnsupportedFont;
use Phactorial\Font\Font;
use Quoin\Exception\InvalidArgument;

/**
 * The shapes of a font's glyphs as SVG path data, for output that draws letters instead of embedding the font.
 * php-pdf parses the TrueType glyphs. A CFF math font goes through the formula engine's reader; no other CFF font can be read.
 *
 * @internal Part of the PDF writer. Custom backends aren't supported, and it may change in any release.
 */
final class GlyphOutlines
{
    private const int MAX_DEPTH = 8;

    /** @var array<int, string> path data by glyph id */
    private array $paths = [];
    private readonly string $bytes;
    private readonly int $loca;
    private readonly int $glyf;
    private readonly bool $longOffsets;
    private readonly int $count;
    private readonly ?Font $cff;

    /** @throws InvalidArgument for a font whose shapes can't be read */
    public function __construct(TtfFile $font, string $path)
    {
        $this->bytes = $font->rawBytes();
        $this->count = $font->numGlyphs();
        if ($font->isCff()) {
            [$this->loca, $this->glyf, $this->longOffsets] = [0, 0, false];
            try {
                $this->cff = Font::fromFile($path);
            } catch (UnsupportedFont $e) {
                throw self::unreadable($path, 'it is an OpenType font with CFF outlines', $e);
            }
            return;
        }
        $this->cff = null;
        [$loca, $glyf, $head] = [$font->tableInfo('loca'), $font->tableInfo('glyf'), $font->tableInfo('head')];
        if ($loca === null || $glyf === null || $head === null) {
            throw self::unreadable($path, 'it has no TrueType outlines');
        }
        $this->loca = $loca['offset'];
        $this->glyf = $glyf['offset'];
        $this->longOffsets = $this->u16($this->bytes, $head['offset'] + 50) === 1;
    }

    private static function unreadable(string $path, string $why, ?\Throwable $previous = null): InvalidArgument
    {
        return new InvalidArgument(sprintf('The letter shapes in the font "%s" cannot be read: %s. SVG output needs a TrueType (.ttf) version of the font.', basename($path), $why), 0, $previous);
    }

    /** M, L, Q, C and Z commands, absolute, in font units with y up; empty for a glyph with no shape. */
    public function path(int $gid): string
    {
        return $this->paths[$gid] ??= $this->cff !== null ? $this->cff->outlinePath($gid) : self::draw($this->contours($gid, 0));
    }

    /** @return list<list<array{float, float, bool}>> each contour's points: x, y and whether it is on the curve */
    private function contours(int $gid, int $depth): array
    {
        if ($gid < 0 || $gid >= $this->count || $depth > self::MAX_DEPTH) {
            return [];
        }
        $start = $this->offset($gid);
        $data = substr($this->bytes, $this->glyf + $start, max(0, $this->offset($gid + 1) - $start));
        $simple = SimpleGlyph::parse($data);
        if ($simple !== null) {
            $contours = [];
            $i = 0;
            foreach ($simple->endPts as $end) {
                $points = [];
                for (; $i <= $end; $i++) {
                    $points[] = [(float) $simple->xCoords[$i], (float) $simple->yCoords[$i], ($simple->flags[$i] & SimpleGlyph::FLAG_ON_CURVE) !== 0];
                }
                $contours[] = $points;
            }
            return $contours;
        }

        $contours = [];
        foreach (CompositeGlyph::parse($data)->components ?? [] as $part) {
            [$xx, $xy, $yx, $yy] = $this->matrix($data, $part['flags'], $part['byteOffset'] + 2 * $part['argSize']);
            $placed = [];
            foreach ($this->contours($part['glyphIndex'], $depth + 1) as $points) {
                $placed[] = array_map(static fn (array $p): array => [$p[0] * $xx + $p[1] * $yx, $p[0] * $xy + $p[1] * $yy, $p[2]], $points);
            }
            [$dx, $dy] = [(float) $part['arg1'], (float) $part['arg2']];
            if (!$part['isXY']) {
                // The arguments are point numbers: this part's point lands on one already placed.
                $mask = $part['argSize'] === 2 ? 0xFFFF : 0xFF;
                $on = array_merge(...$contours)[$part['arg1'] & $mask] ?? [0.0, 0.0];
                $own = array_merge(...$placed)[$part['arg2'] & $mask] ?? [0.0, 0.0];
                [$dx, $dy] = [$on[0] - $own[0], $on[1] - $own[1]];
            }
            foreach ($placed as $points) {
                $contours[] = array_map(static fn (array $p): array => [$p[0] + $dx, $p[1] + $dy, $p[2]], $points);
            }
        }
        return $contours;
    }

    /** @return array{float, float, float, float} */
    private function matrix(string $data, int $flags, int $at): array
    {
        $f = function (int $i) use ($data, $at): float {
            $v = $this->u16($data, $at + 2 * $i);
            return ($v >= 0x8000 ? $v - 0x10000 : $v) / 16384;
        };
        return match (true) {
            ($flags & CompositeGlyph::FLAG_WE_HAVE_A_SCALE) !== 0 => [$f(0), 0.0, 0.0, $f(0)],
            ($flags & CompositeGlyph::FLAG_WE_HAVE_AN_X_AND_Y_SCALE) !== 0 => [$f(0), 0.0, 0.0, $f(1)],
            ($flags & CompositeGlyph::FLAG_WE_HAVE_A_TWO_BY_TWO) !== 0 => [$f(0), $f(1), $f(2), $f(3)],
            default => [1.0, 0.0, 0.0, 1.0],
        };
    }

    /** @param list<list<array{float, float, bool}>> $contours */
    private static function draw(array $contours): string
    {
        $d = '';
        foreach ($contours as $points) {
            if (count($points) < 2) {
                continue;
            }
            $first = array_find_key($points, static fn (array $p): bool => $p[2]);
            if ($first === null) {
                $start = [($points[0][0] + $points[1][0]) / 2, ($points[0][1] + $points[1][1]) / 2];
                $rest = [...array_slice($points, 1), $points[0]];
            } else {
                $start = $points[$first];
                $rest = [...array_slice($points, $first + 1), ...array_slice($points, 0, $first)];
            }
            $d .= 'M' . self::point($start[0], $start[1]);
            $control = null;
            foreach ($rest as [$x, $y, $onCurve]) {
                if ($onCurve) {
                    $d .= ($control === null ? 'L' : 'Q' . $control[2] . ' ') . self::point($x, $y);
                    $control = null;
                    continue;
                }
                if ($control !== null) {
                    // Two control points in a row have a point on the curve halfway between them.
                    $d .= 'Q' . $control[2] . ' ' . self::point(($control[0] + $x) / 2, ($control[1] + $y) / 2);
                }
                $control = [$x, $y, self::point($x, $y)];
            }
            if ($control !== null) {
                $d .= 'Q' . $control[2] . ' ' . self::point($start[0], $start[1]);
            }
            $d .= 'Z';
        }
        return $d;
    }

    private static function point(float $x, float $y): string
    {
        return self::number($x) . ' ' . self::number($y);
    }

    private static function number(float $v): string
    {
        $r = round($v, 2);
        return $r == 0.0 ? '0' : (string) $r;
    }

    private function offset(int $gid): int
    {
        return $this->longOffsets
            ? ($this->u16($this->bytes, $this->loca + 4 * $gid) << 16) | $this->u16($this->bytes, $this->loca + 4 * $gid + 2)
            : 2 * $this->u16($this->bytes, $this->loca + 2 * $gid);
    }

    /** 0 past the end, so a damaged font draws a wrong shape instead of failing here. */
    private function u16(string $data, int $at): int
    {
        return isset($data[$at + 1]) ? (ord($data[$at]) << 8) | ord($data[$at + 1]) : 0;
    }
}
