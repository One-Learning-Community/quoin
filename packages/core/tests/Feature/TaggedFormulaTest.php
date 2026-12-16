<?php

declare(strict_types=1);

namespace Quoin\Tests\Feature;

use Quoin\{Column, Document, Equation, Page, Span, Text};
use Quoin\Export\PdfOptions;
use Quoin\Markup\Markup;
use Quoin\Style\Style;
use Quoin\Tests\Support\{PdfInspector, StructTree};
use PHPUnit\Framework\TestCase;

/** Equations in a tagged PDF: Formula elements with alt text (PDF/UA-1 7.7). */
final class TaggedFormulaTest extends TestCase
{
    public function test_a_block_equation_is_a_formula_with_its_linear_text_as_alt(): void
    {
        $tree = self::tree(Text::h1('Roots'), Equation::of(\Phactorial\Math::tex('x = \frac{-b \pm \sqrt{b^2-4ac}}{2a}')));

        self::assertSame(['H1', 'Formula'], self::roles($tree));
        self::assertSame('x = (−b ± √(b² − 4ac))/(2a)', self::find($tree, 'Formula')[0]['alt']);
    }

    public function test_alt_replaces_the_linear_text_and_null_goes_back_to_it(): void
    {
        $e = Equation::of(\Phactorial\Math::tex('E = mc^2'));

        self::assertSame('Energy equals m c squared', self::find(self::tree($e->alt(' Energy  equals m c squared ')), 'Formula')[0]['alt']);
        self::assertSame('E = mc²', self::find(self::tree($e->alt('Energy')->alt(null)), 'Formula')[0]['alt']);
    }

    public function test_decorative_equation_is_an_artifact(): void
    {
        $tree = self::tree(Text::h1('Roots'), Equation::of('x')->alt(''));

        self::assertSame(['H1'], self::roles($tree));
    }

    public function test_a_decorative_inline_equation_is_an_artifact_between_its_words(): void
    {
        $tree = self::tree(Text::spans(Span::text('Since '), Span::math('x')->alt(''), Span::text(' holds.')));

        self::assertSame(['P', 'Span', 'Span'], self::roles($tree));
        self::assertSame([], self::find($tree, 'Formula'));
    }

    public function test_an_inline_equation_is_a_formula_inside_its_paragraph_in_reading_order(): void
    {
        $tree = self::tree(Text::spans(Span::text('Since '), Span::math(\Phactorial\Math::tex('a^2 + b^2 = c^2')), Span::text(' holds, the triangle is right.')));

        self::assertSame(['P', 'Span', 'Formula', 'Span'], self::roles($tree));
        self::assertSame('a² + b² = c²', self::find($tree, 'Formula')[0]['alt']);
    }

    public function test_an_inline_equation_takes_its_own_alt(): void
    {
        $tree = self::tree(Text::spans(Span::text('So '), Span::math(\Phactorial\Math::tex('x^2'))->alt('x squared'), Span::text('.')));

        self::assertSame('x squared', self::find($tree, 'Formula')[0]['alt']);
    }

    public function test_every_line_of_a_paragraph_with_an_equation_keeps_its_text(): void
    {
        $words = str_repeat('word ', 120);
        $tree = self::tree(Text::spans(Span::text($words), Span::math(\Phactorial\Math::tex('x')), Span::text(' ' . $words)));

        $p = self::find($tree, 'P');
        self::assertCount(1, $p);
        self::assertSame(['Formula'], array_values(array_filter(array_column($p[0]['kids'], 'role'), static fn (string $r): bool => $r !== 'Span')));
        self::assertGreaterThan(2, count($p[0]['kids']), 'the lines without the equation are Span parts too, not artifacts');
    }

    public function test_an_untagged_pdf_is_unchanged_by_an_inline_equation(): void
    {
        $doc = self::doc(Text::spans(Span::text('Since '), Span::math(\Phactorial\Math::tex('a^2')), Span::text(' holds.')));

        self::assertSame([], StructTree::of($doc->toPdf(new PdfOptions())->bytes()));
    }

    public function test_a_heading_with_an_inline_equation_still_counts_for_the_heading_check(): void
    {
        $warnings = [];
        $doc = self::doc(Text::h1('Intro'), Text::spans(Span::text('About '), Span::math(\Phactorial\Math::tex('x')))->asHeading(3));
        $doc->toPdf(new PdfOptions(tagged: true, onWarning: static function (string $m) use (&$warnings): void {
            $warnings[] = $m;
        }));

        self::assertCount(1, $warnings);
        self::assertStringContainsString('is H3 right after an H1', $warnings[0]);
    }

    public function test_markup_math_alttext_is_the_formula_alt(): void
    {
        $tree = self::tree(Markup::html('<p>See <math alttext="x squared"><msup><mi>x</mi><mn>2</mn></msup></math>.</p><math display="block" alttext="y cubed"><msup><mi>y</mi><mn>3</mn></msup></math>'));

        self::assertSame(['x squared', 'y cubed'], array_column(self::find($tree, 'Formula'), 'alt'));
    }

    public function test_html_writes_an_alt_as_mathml_alttext_and_nothing_without_one(): void
    {
        $html = self::doc(
            Equation::of(\Phactorial\Math::tex('x^2'))->alt('x "squared"'),
            Text::spans(Span::text('So '), Span::math(\Phactorial\Math::tex('y'))->alt('why')),
            Equation::of(\Phactorial\Math::tex('z')),
        )->toHtml()->bytes();

        self::assertStringContainsString('<math alttext="x &quot;squared&quot;" xmlns=', $html);
        self::assertStringContainsString('<math alttext="why" xmlns=', $html);
        self::assertSame(2, substr_count($html, 'alttext='));
    }

    public function test_html_hides_a_decorative_formula_without_alttext(): void
    {
        $html = self::doc(
            Equation::of('x')->alt(''),
            Text::spans(Span::text('So '), Span::math('y')->alt('')),
        )->toHtml()->bytes();

        self::assertSame(2, substr_count($html, '<math aria-hidden="true" xmlns='));
        self::assertStringNotContainsString('alttext=', $html);
    }

    public function test_a_list_marker_keeps_its_baseline_beside_an_inline_equation(): void
    {
        $list = \Quoin\ListNode::unordered(Text::spans(Span::text('Since '), Span::math(\Phactorial\Math::tex('\frac{a^2}{b^2}')), Span::text(' holds.')));
        $bullet = static function (PdfOptions $o) use ($list): float {
            $words = PdfInspector::words(self::doc($list)->toPdf($o)->bytes());
            return array_values(array_filter($words, static fn (array $w): bool => $w['text'] === '•'))[0]['yMin'];
        };

        self::assertEqualsWithDelta($bullet(new PdfOptions()), $bullet(new PdfOptions(tagged: true)), 0.01);
    }

    public function test_a_paragraph_over_three_pages_keeps_its_slices_in_order(): void
    {
        $words = str_repeat('word ', 900);
        $tree = self::tree(Text::spans(Span::math(\Phactorial\Math::tex('a')), Span::text(' ' . $words . $words . $words), Span::math(\Phactorial\Math::tex('z'))));

        $p = self::find($tree, 'P');
        self::assertCount(1, $p, 'every page of the paragraph continues one P');
        self::assertSame(['a', 'z'], array_column(self::find($p, 'Formula'), 'alt'));
    }

    public function test_a_link_names_the_formulas_it_covers(): void
    {
        $pdf = self::doc(
            Text::spans(new Span('the ', Style::none(), 'https://f.example'), new Span('', Style::none(), 'https://f.example', math: \Phactorial\Math::tex('x^2'), mathAlt: 'x squared'), new Span(' link', Style::none(), 'https://f.example')),
            \Quoin\Link::to('https://e.example', Equation::of(\Phactorial\Math::tex('E = mc^2'))),
        )->toPdf(new PdfOptions(tagged: true))->bytes();

        self::assertSame(['the x squared link', 'E = mc²'], StructTree::linkContents($pdf));
    }

    public function test_a_link_leaves_out_the_decorative_formulas_it_covers(): void
    {
        $pdf = self::doc(
            Text::spans(new Span('the ', Style::none(), 'https://f.example'), new Span('', Style::none(), 'https://f.example', math: \Phactorial\Math::tex('x^2'), mathAlt: ''), new Span(' link', Style::none(), 'https://f.example')),
            \Quoin\Link::to('https://e.example', Text::p('see'), Equation::of('x')->alt(''), \Quoin\QrCode::make('https://q.example')->alt('')),
        )->toPdf(new PdfOptions(tagged: true))->bytes();

        self::assertSame(['the link', 'see'], StructTree::linkContents($pdf));
    }

    public function test_mathtype_and_wiris_mathml_alttext_is_the_formula_alt(): void
    {
        $mathtype = '<p>So «math xmlns=¨http://www.w3.org/1998/Math/MathML¨ alttext=¨b squared¨»«msup»«mi»b«/mi»«mn»2«/mn»«/msup»«/math».</p>';
        $wiris = '<p><img class="Wirisformula" src="x.png" data-mathml="«math xmlns=¨http://www.w3.org/1998/Math/MathML¨ alttext=¨c cubed¨»«msup»«mi»c«/mi»«mn»3«/mn»«/msup»«/math»"></p>';

        self::assertSame(['b squared', 'c cubed'], array_column(self::find(self::tree(Markup::html($mathtype . $wiris)), 'Formula'), 'alt'));
    }

    public function test_a_heading_check_names_a_formula_by_its_text(): void
    {
        $warnings = [];
        self::doc(Text::spans(Span::text('About '), Span::math(\Phactorial\Math::tex('\frac{a}{b}')))->asHeading(2))
            ->toPdf(new PdfOptions(tagged: true, onWarning: static function (string $m) use (&$warnings): void {
                $warnings[] = $m;
            }));

        self::assertCount(1, $warnings);
        self::assertStringContainsString('"About a/b"', $warnings[0]);
    }

    public function test_alt_on_a_span_that_is_not_an_equation_throws(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Span::text('plain')->alt('nothing');
    }

    private static function doc(\Quoin\Node ...$body): Document
    {
        return Document::make(Page::a4()->body(Column::make(...$body)))->title('Formulas')->lang('en');
    }

    /** @return list<array<string, mixed>> the elements below Document */
    private static function tree(\Quoin\Node ...$body): array
    {
        $root = StructTree::of(self::doc(...$body)->toPdf(new PdfOptions(tagged: true, strict: true))->bytes());
        self::assertSame('Document', $root[0]['role']);
        return $root[0]['kids'];
    }

    /**
     * @param list<array<string, mixed>> $elements
     * @return list<string>
     */
    private static function roles(array $elements): array
    {
        $out = [];
        foreach ($elements as $e) {
            $out[] = $e['role'];
            array_push($out, ...self::roles($e['kids']));
        }
        return $out;
    }

    /**
     * @param list<array<string, mixed>> $elements
     * @return list<array<string, mixed>>
     */
    private static function find(array $elements, string $role): array
    {
        $out = [];
        foreach ($elements as $e) {
            if ($e['role'] === $role) {
                $out[] = $e;
            }
            array_push($out, ...self::find($e['kids'], $role));
        }
        return $out;
    }
}
