<?php

declare(strict_types=1);

namespace Quoin\Vector;

use Quoin\Backend\FontHandle;
use Quoin\Backend\PhpPdf\PhpPdfFont;
use Quoin\Text\CachedFont;

/**
 * Text as shapes in an SVG: each glyph is defined once and reused, and placed where the PDF draws it.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class OutlinedText
{
    private string $defs = '';
    /** @var array<string, bool> glyphs met so far by id, and whether each has a shape */
    private array $glyphs = [];
    /** @var array<string, int> font id => its number in the glyph ids */
    private array $fonts = [];

    public function __construct(private readonly string $idPrefix)
    {
    }

    /** The glyph definitions that go with every run() so far. */
    public function defs(): string
    {
        return $this->defs;
    }

    /**
     * A `<g>` with the run's glyphs, or '' when none has a shape.
     *
     * @param string $attributes more attributes for the group, with a leading space
     */
    public function run(string $text, FontHandle $font, float $x, float $baseline, float $size, float $letterSpacing, string $attributes = ''): string
    {
        $font = self::font($font);
        if ($size <= 0.0) {
            return '';
        }
        $scale = $size / $font->unitsPerEm();
        $number = $this->fonts[$font->id()] ??= count($this->fonts);
        $uses = '';
        foreach ($font->glyphRun($text, $size, $letterSpacing) as ['gid' => $gid, 'x' => $at]) {
            $id = "{$this->idPrefix}-$number-$gid";
            if (!isset($this->glyphs[$id])) {
                $path = $font->outline($gid);
                $this->glyphs[$id] = $path !== '';
                $this->defs .= $path === '' ? '' : "<path id=\"$id\" d=\"$path\"/>";
            }
            if ($this->glyphs[$id]) {
                $uses .= "<use href=\"#$id\" x=\"" . self::number($at / $scale, 1) . '"/>';
            }
        }
        if ($uses === '') {
            return '';
        }
        $s = self::number($scale, 9);

        return sprintf('<g transform="matrix(%s 0 0 -%s %s %s)"%s>%s</g>', $s, $s, self::number($x), self::number($baseline), $attributes, $uses);
    }

    private static function font(FontHandle $font): PhpPdfFont
    {
        $inner = $font instanceof CachedFont ? $font->inner() : $font;

        return $inner instanceof PhpPdfFont ? $inner : throw new \LogicException('SVG output can only draw fonts the PDF writer loaded; got ' . $inner::class);
    }

    public static function number(float $v, int $decimals = 3): string
    {
        $s = rtrim(rtrim(sprintf("%.{$decimals}F", $v), '0'), '.');

        return $s === '-0' ? '0' : $s;
    }
}
