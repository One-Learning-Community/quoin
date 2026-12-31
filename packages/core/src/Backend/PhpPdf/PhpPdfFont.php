<?php

declare(strict_types=1);

namespace Quoin\Backend\PhpPdf;

use Dskripchenko\PhpPdf\Pdf\PdfFont;
use Quoin\Backend\{FontHandle, JoinsInPairs};

/** @internal Part of the PDF writer. Custom backends aren't supported, and it may change in any release. */
final class PhpPdfFont implements FontHandle, JoinsInPairs
{
    private ?GlyphOutlines $outlines = null;

    public function __construct(
        private readonly PdfFont $font,
        private readonly string $id,
        private readonly string $path,
    ) {
    }

    /** The font file. */
    public function path(): string
    {
        return $this->path;
    }

    public function unitsPerEm(): int
    {
        return $this->font->ttf()->unitsPerEm();
    }

    /**
     * The glyph's shape as SVG path data in font units, y up; empty for one with no shape.
     *
     * @throws \Quoin\Exception\InvalidArgument for a font whose shapes can't be read
     */
    public function outline(int $gid): string
    {
        return ($this->outlines ??= new GlyphOutlines($this->font->ttf(), $this->path))->path($gid);
    }

    public function pdfFont(): PdfFont
    {
        return $this->font;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function advance(string $text, float $size, float $letterSpacing = 0.0): float
    {
        if ($text === '') {
            return 0.0;
        }
        $units = 0;
        $count = 0;
        $prev = null;
        foreach ($this->font->shapedGlyphs($text) as $glyph) {
            $gid = $glyph['gid'];
            // php-pdf writes no /W or /DW entry for .notdef (gid 0), so viewers draw it 1000 units wide.
            $units += $gid === 0 ? 1000 : $this->font->widthOfGlyphPdfUnits($gid);
            if ($letterSpacing === 0.0 && $prev !== null) {
                $units -= $this->font->kerningPdfUnits($prev, $gid);
            }
            $prev = $gid;
            $count++;
        }
        return $units / 1000 * $size + ($letterSpacing !== 0.0 ? $count * $letterSpacing : 0.0);
    }

    /**
     * The glyphs the PDF draws for $text, and how far each starts from the beginning of the run, in points.
     * Measures the way advance() does; that one stays separate because layout calls it constantly.
     *
     * @return list<array{gid: int, x: float}>
     */
    public function glyphRun(string $text, float $size, float $letterSpacing = 0.0): array
    {
        if ($text === '') {
            return [];
        }
        $run = [];
        $units = 0;
        $prev = null;
        foreach ($this->font->shapedGlyphs($text) as $i => $glyph) {
            $gid = $glyph['gid'];
            if ($letterSpacing === 0.0 && $prev !== null) {
                $units -= $this->font->kerningPdfUnits($prev, $gid);
            }
            $run[] = ['gid' => $gid, 'x' => $units / 1000 * $size + $i * $letterSpacing];
            $units += $gid === 0 ? 1000 : $this->font->widthOfGlyphPdfUnits($gid);
            $prev = $gid;
        }
        return $run;
    }

    /** True without a ligature table: php-pdf kerns shaped glyphs in pairs, and only ligatures substitute. */
    public function joinsInPairs(): bool
    {
        return $this->font->ttf()->ligatures() === null;
    }

    public function ascent(float $size): float
    {
        $ttf = $this->font->ttf();
        return $ttf->ascent() / $ttf->unitsPerEm() * $size;
    }

    public function descent(float $size): float
    {
        $ttf = $this->font->ttf();
        return abs($ttf->descent()) / $ttf->unitsPerEm() * $size;
    }

    public function covers(string $text): bool
    {
        return $this->font->supportsText($text);
    }
}
