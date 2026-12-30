<?php

declare(strict_types=1);

// One deck as PowerPoint and as PDF. Run: php examples/pptx/render.php [output directory]
use Phactorial\Math;
use Quoin\{Column, Document, Equation, Image, ListItem, ListNode, Page, PageNumber, QrCode, Row, Span, Svg, Table, TableCell, TableRow, Text};
use Quoin\Pptx\{PptxExporter, PptxOptions};
use Quoin\Value\Edges;

use function Quoin\{in, pt};

require __DIR__ . '/../../packages/pptx/vendor/autoload.php';

$slide = static fn (): Page => Page::size(in(13.333), in(7.5))->margin(in(0.6))->footerGap(pt(12))
    ->footer(Row::make(Text::make('Photosynthesis · Grade 7')->size(pt(12))->color('slate-500'), PageNumber::make('{page}')->size(pt(12))->color('slate-500'))->justify('space-between'));
$title = static fn (string $t): Text => Text::h1($t)->size(pt(36))->color('indigo-700');

ob_start();
imagewebp(imagecreatefrompng(__DIR__ . '/../../art/quoin-mark-256.png'), null, 90);
$webp = (string) ob_get_clean();

$document = Document::make(
    Page::size(in(13.333), in(7.5))->margin(in(0.9))
        ->background(Column::make()->background('indigo-900')->height(in(7.5)))
        ->body(Column::make(
            Text::h1('How plants make food')->size(pt(60))->color('white'),
            Text::make('Lesson 3 · Photosynthesis')->size(pt(26))->color('indigo-200'),
        )->gap(pt(12))->height(in(5.7))->justify('center')),
    $slide()->body(
        $title('What a plant needs'),
        Row::make(
            Column::make(
                ListNode::unordered(
                    'Light, usually from the sun',
                    ListItem::make('Water, taken up by the roots', ListNode::unordered('Moves through the xylem', 'Lost again through the leaves')),
                    ListItem::make(Text::spans(Span::text('Carbon dioxide, which enters through tiny pores called '), Span::text('stomata', new Quoin\Style\Style(fontWeight: 700)), Span::text(' on the underside of the leaf'))),
                    ListItem::make(Text::spans(Span::text('Read more: '), Span::link('the chapter page', 'https://example.org/chapter-3'))),
                )->size(pt(24)),
            )->grow(1)->basis(pt(0)),
            Image::file(__DIR__ . '/../../art/quoin-social.png')->alt('A picture')->fit('cover')->height(in(4))->radius(pt(12))->width(in(5)),
        )->gap(in(0.5)),
    ),
    $slide()->body(
        $title('Inputs and outputs'),
        Table::make()->columns('2fr 2fr 3fr')->size(pt(20))
            ->headerRow(TableRow::make(Text::make('Substance')->bold(), Text::make('Role')->bold(), Text::make('Where it goes')->bold())->background('indigo-100'))
            ->bodyRow(TableRow::make('Water', TableCell::make('Input')->rowspan(2)->apply(new Quoin\Style\Style(justify: Quoin\Style\Justify::Center)), 'Absorbed by the roots and carried up to the leaves, where it is split')->borderWidth(Edges::of(pt(0), pt(0), pt(1), pt(0)))->borderColor('slate-300'))
            ->bodyRow(TableRow::make('Carbon dioxide', 'Enters through the stomata')->borderWidth(Edges::of(pt(0), pt(0), pt(1), pt(0)))->borderColor('slate-300'))
            ->bodyRow(TableRow::make('Glucose', 'Output', 'Stored as starch')->borderWidth(Edges::of(pt(0), pt(0), pt(1), pt(0)))->borderColor('slate-300'))
            ->bodyRow(TableRow::make(TableCell::make(Text::make('Oxygen is released into the air')->italic())->colspan(3)->background('emerald-50'))),
    ),
    $slide()->body(
        $title('By the numbers'),
        Row::make(...array_map(static fn (array $c): Quoin\View => Column::make(
            Text::make($c[0])->size(pt(48))->bold()->color('emerald-700'),
            Text::make($c[1])->size(pt(20))->color('slate-600'),
        )->grow(1)->basis(pt(0))->padding(pt(20))->background('emerald-50')->borderWidth(pt(1))->borderColor('emerald-200')->radius(pt(12)), [['6', 'water molecules go in'], ['6', 'carbon dioxide molecules go in'], ['1', 'glucose molecule comes out, with six of oxygen']]))->gap(pt(20))->margin(Edges::of(pt(0), pt(0), pt(24), pt(0))),
        ListNode::ordered('Light hits the chlorophyll', 'Water is split, which releases oxygen', 'Carbon dioxide is built into glucose')->size(pt(24)),
        Text::make('Centered closing line that is long enough to wrap, so the comparison shows where each program breaks a centered paragraph on the slide.')->size(pt(20))->textAlign('center')->margin(Edges::of(pt(20), pt(0), pt(0), pt(0))),
    ),
    $slide()->notes('Ask who has seen the quadratic formula before.', ListNode::unordered('Work through one example', 'Then try the exercise in pairs'))->body(
        $title('Math'),
        Text::spans(Span::text('The roots of '), Span::math(Math::tex('ax^2 + bx + c = 0')), Span::text(' are where the curve crosses the axis:'))->size(pt(24)),
        Equation::of(Math::tex('x = \\frac{-b \\pm \\sqrt{b^2 - 4ac}}{2a}'))->size(pt(32))->center()->margin(Edges::of(pt(16), pt(0))),
        Table::make()->columns('1fr 1fr')->size(pt(22))
            ->headerRow(TableRow::make(Text::make('Rule')->bold(), Text::make('Example')->bold())->background('indigo-100'))
            ->row('Sum of a series', Equation::of(Math::tex('\\sum_{i=1}^{n} i = \\frac{n(n+1)}{2}')))
            ->row('Photosynthesis', Text::spans(Span::math(Math::tex('\\ce{6CO2 + 6H2O -> C6H12O6 + 6O2}')))),
        ListNode::unordered(ListItem::make(Text::spans(Span::text('Area of a circle: '), Span::math(Math::tex('\\color{red}{\\pi} r^2')))))->size(pt(24))->margin(Edges::of(pt(16), pt(0), pt(0), pt(0))),
    ),
    $slide()->body(
        $title('Drawings and codes'),
        Row::make(
            Svg::file(__DIR__ . '/../assets/survival-chart.svg')->alt('Survival chart')->width(in(6)),
            Column::make(
                Row::make(
                    QrCode::make('https://example.org/lesson-3')->width(in(1.5)),
                    QrCode::make('https://example.org/lesson-3')->shape('rounded')->gradient('indigo-700', 'emerald-600')->width(in(1.5)),
                )->gap(pt(24)),
                Row::make(
                    Image::bytes($webp)->alt('A WebP picture')->width(in(1.5)),
                    Image::bytes($webp)->alt('The same, faded')->width(in(1.5))->opacity(0.35),
                )->gap(pt(24)),
                Svg::file(__DIR__ . '/../../art/quoin-logo.svg')->alt('Quoin')->width(in(3))->padding(pt(10))->background('slate-100')->border(pt(1)),
            )->gap(pt(16)),
        )->gap(in(0.6)),
    ),
)->title('How plants make food');

$out = $argv[1] ?? __DIR__;
$start = hrtime(true);
$document->export(new PptxExporter(), new PptxOptions(onWarning: static function (string $m): void { echo "  note: $m\n"; }, rsvgConvert: trim((string) shell_exec('command -v rsvg-convert')) ?: null))->save("$out/deck.pptx");
printf("deck.pptx in %d ms\n", (hrtime(true) - $start) / 1e6);
$document->toPdf()->save("$out/deck.pdf");
