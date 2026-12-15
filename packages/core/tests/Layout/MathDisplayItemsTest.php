<?php

declare(strict_types=1);

namespace Quoin\Tests\Layout;

use Phactorial\Font\Font;
use Phactorial\Layout\{Box, DisplayItem, Glyph, Rule};
use Phactorial\Math;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * MathPainter draws two kinds of display item, glyphs and rules, and skips anything else. Phactorial promises that set
 * stays closed for all of 1.x; this guard fails if a formula ever lays out to another kind, which the painter would
 * otherwise drop from the PDF without a word.
 */
final class MathDisplayItemsTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function formulas(): iterable
    {
        yield 'fraction and root' => ['x = \frac{-b \pm \sqrt{b^2-4ac}}{2a} + \sqrt[3]{y}'];
        yield 'scripts and prescripts' => ['{}^{14}_{6}C + x_i^2 + e^{-x^2}'];
        yield 'big operators and limits' => ['\sum_{i=1}^{n} i^2 = \prod_{k} a_k \int_0^\infty f\,dx \lim_{x \to 0} \oint'];
        yield 'stretchy fences' => ['\left( \frac{a}{b} \middle| \left[ \frac{c}{d} \right] \right\}'];
        yield 'matrices and cases' => ['\begin{pmatrix} 1 & 2 \\\\ 3 & 4 \end{pmatrix} \begin{cases} x & x > 0 \\\\ -x & \text{otherwise} \end{cases}'];
        yield 'array with rules' => ['\begin{array}{c|c} a & b \\\\ \hline c & d \end{array}'];
        yield 'accents and braces' => ['\hat{x} \bar{y} \vec{v} \widehat{abc} \overline{AB} \underbrace{a+b}_{n} \overbrace{c+d}^{m}'];
        yield 'arrows' => ['A \xrightarrow[below]{above} B \Longleftrightarrow C \overset{!}{=} D'];
        yield 'color' => ['\color{red} x + \textcolor{blue}{\frac{y}{2}} + \colorbox{yellow}{z}'];
        yield 'text, spaces and phantoms' => ['\text{if } x \quad y \, z \! w \phantom{q} \hphantom{rr} \mathrm{d}x \mathbf{v} \mathbb{R}'];
        yield 'chemistry' => ['\ce{2H2 + O2 -> 2H2O} \ce{SO4^2-} \pu{9.81 m/s^2}'];
        yield 'unsupported commands' => ['\nosuch{x} + \cancel{y} + \boxed{z} + \tag{1}'];
    }

    #[DataProvider('formulas')]
    public function test_every_item_is_a_glyph_or_a_rule(string $tex): void
    {
        foreach ([Math::stixTwoMathPath(), __DIR__ . '/../fixtures/FiraMath-Regular.otf'] as $path) {
            $font = Font::fromFile($path);
            foreach ([true, false] as $display) {
                $kinds = self::kinds(Math::layout(Math::tex($tex), 12.0, $display, $font, false));
                self::assertNotSame([], $kinds, "$tex lays out to nothing");
                self::assertSame([], array_values(array_diff($kinds, [Glyph::class, Rule::class])), sprintf('%s (%s, %s) lays out to an item MathPainter cannot draw', $tex, basename($path), $display ? 'display' : 'inline'));
            }
        }
    }

    public function test_mathml_input_lays_out_to_glyphs_and_rules_too(): void
    {
        $mathml = '<math><menclose notation="box"><mi>x</mi></menclose><mfrac linethickness="2px"><mi>a</mi><mi>b</mi></mfrac>'
            . '<mtable><mtr><mtd><mn>1</mn></mtd></mtr></mtable><mpadded width="+1em"><mi>y</mi></mpadded><msqrt><mi>z</mi></msqrt></math>';
        $kinds = self::kinds(Math::layout(Math::mathml($mathml), 12.0, true, Font::fromFile(Math::stixTwoMathPath()), false));

        self::assertSame([], array_values(array_diff($kinds, [Glyph::class, Rule::class])));
    }

    /** @return list<class-string> the distinct item classes the box draws */
    private static function kinds(Box $box): array
    {
        $kinds = [];
        $box->each(static function (DisplayItem $item) use (&$kinds): void {
            $kinds[$item::class] = true;
        });

        return array_keys($kinds);
    }
}
