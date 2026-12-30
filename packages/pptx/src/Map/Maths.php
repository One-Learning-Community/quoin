<?php

declare(strict_types=1);

namespace Quoin\Pptx\Map;

use Phactorial\Node\Node;
use Phactorial\Render\{OmmlWriter, RunFormat, TextWriter as LinearText};
use Quoin\Pptx\Package\{Slide, Xml};
use Quoin\Style\{ComputedStyle, TextAlign};
use Quoin\Value\Color;

/**
 * Equations as native PowerPoint ones. PowerPoint takes Word's equation markup (OMML) with its own run properties.
 * Text is written with a marker per equation, so one shape can be written twice: with the equations, and with text.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class Maths
{
    /** @var list<array{string, string}> equation and text by marker number */
    private array $items = [];

    public function __construct(private readonly string $lang, private readonly Palette $palette)
    {
    }

    /** @param string $runProps the a:rPr of the text around it, for the text version */
    public function inline(Node $math, ComputedStyle $s, string $runProps, ?string $alt): string
    {
        return $this->mark(OmmlWriter::oMath($math, self::format($s)), $s, $runProps, $math, $alt);
    }

    /** An equation on a line of its own. */
    public function block(Node $math, ComputedStyle $s, string $runProps, ?string $alt): string
    {
        $align = match ($s->textAlign) {
            TextAlign::Center => 'center',
            TextAlign::Right => 'right',
            default => 'left',
        };

        return $this->mark(OmmlWriter::oMathPara($math, $align, self::format($s)), $s, $runProps, $math, $alt);
    }

    /**
     * Adds a shape that may hold equations. A program that doesn't know them reads $fallback, or else the same shape
     * with the equations as text.
     */
    public function add(Slide $slide, string $xml, ?string $fallback = null, bool $groupable = true): void
    {
        $native = $this->swap($xml, 0);
        if ($native === $xml) {
            $slide->add($xml, $groupable);

            return;
        }
        $slide->addEither($native, $fallback ?? $this->swap($xml, 1), $groupable);
    }

    /** The shapes or paragraphs, and the equations in them, faded to $opacity. */
    public function fade(string $xml, float $opacity): string
    {
        preg_match_all('~<quoin-math n="(\d+)"/>~', $xml, $m);
        foreach ($m[1] as $n) {
            [$native, $text] = $this->items[(int) $n];
            $this->items[(int) $n] = [Xml::fade($native, $opacity), Xml::fade($text, $opacity)];
        }

        return Xml::fade($xml, $opacity);
    }

    /** The same with every equation as text. */
    public function asText(string $xml): string
    {
        return $this->swap($xml, 1);
    }

    private function mark(string $omml, ComputedStyle $s, string $runProps, Node $math, ?string $alt): string
    {
        $omml = preg_replace('/^<(m:oMath(?:Para)?)>/', '<$1 xmlns:m="http://schemas.openxmlformats.org/officeDocument/2006/math">', $this->drawing($omml, $s)) ?? '';
        $this->items[] = ['<a14:m>' . $omml . '</a14:m>', '<a:r>' . $runProps . '<a:t>' . Xml::esc($alt ?? LinearText::write($math)) . '</a:t></a:r>'];

        return '<quoin-math n="' . (count($this->items) - 1) . '"/>';
    }

    /** Word's run properties as DrawingML's. A run set upright by its math properties says so in its text properties too. */
    private function drawing(string $omml, ComputedStyle $s): string
    {
        return preg_replace_callback(
            '~(<m:rPr>(?:<m:sty m:val="p"/>|<m:nor/>)</m:rPr>)?<w:rPr>(.*?)</w:rPr>~',
            function (array $m) use ($s): string {
                $color = preg_match('/<w:color w:val="([0-9A-F]{6})"/i', $m[2], $c) === 1 && strtolower('#' . $c[1]) !== (string) $s->color->withAlpha(1.0) ? Color::hex('#' . $c[1])->withAlpha($s->color->alpha) : $s->color;

                return $m[1] . sprintf('<a:rPr lang="%s" sz="%d" b="0" i="%d">', Xml::esc($this->lang), (int) round($s->fontSize * 100), $m[1] === '' ? 1 : 0)
                    . $this->palette->fill($color) . '<a:latin typeface="Cambria Math" panose="02040503050406030204" pitchFamily="18" charset="0"/></a:rPr>';
            },
            $omml,
        ) ?? $omml;
    }

    private static function format(ComputedStyle $s): RunFormat
    {
        return new RunFormat(sprintf('%02X%02X%02X', $s->color->r, $s->color->g, $s->color->b));
    }

    private function swap(string $xml, int $which): string
    {
        return preg_replace_callback('~<quoin-math n="(\d+)"/>~', fn (array $m): string => $this->items[(int) $m[1]][$which], $xml) ?? $xml;
    }
}
