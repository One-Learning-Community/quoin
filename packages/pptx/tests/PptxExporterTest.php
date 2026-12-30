<?php

declare(strict_types=1);

namespace Quoin\Pptx\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Phactorial\Math;
use Quoin\{Column, ColumnBreak, Document, Equation, Image, Link, ListItem, ListNode, Node, Page, PageBreak, PageNumber, PdfPage, QrCode, OverflowMode, Row, Span, Svg, Table, TableCell, TableRow, Text, Toc};
use Quoin\Exception\{LayoutOverflow, UnsupportedFeature};
use Quoin\Export\ExportOptions;
use Quoin\Pptx\{PptxExporter, PptxOptions};
use Quoin\Style\Style;
use Quoin\Value\{Color, Edges};

use function Quoin\{in, pt};

final class PptxExporterTest extends TestCase
{
    private const string PNG = __DIR__ . '/../../../art/quoin-mark-256.png';

    /** @var list<string> */
    private array $notes = [];
    /** @var list<string> each slide's relationships in the last export */
    private array $rels = [];
    private string $core = '';
    /** @var array<string, string> the last export's media, by extension */
    private array $media = [];

    public function testAParagraphIsOneTextBoxHoweverManyLinesItTakes(): void
    {
        $slide = $this->slides($this->page(Text::make(str_repeat('word ', 200))->size(pt(20))))[0];

        self::assertSame(1, substr_count($slide, '<p:sp>'));
        self::assertSame(1, substr_count($slide, '<a:p>'));
        self::assertStringContainsString('wrap="square"', $slide);
    }

    public function testThePositionComesFromTheLayout(): void
    {
        $slide = $this->slides($this->page(Row::make(
            Column::make('left')->width(in(4)),
            Column::make('right')->width(in(4)),
        )->gap(in(1))))[0];

        self::assertStringContainsString('<a:off x="914400" y="914400"/>', $slide);
        self::assertStringContainsString('<a:off x="5486400" y="914400"/>', $slide);
    }

    public function testTheFirstHeadingIsTheSlidesTitle(): void
    {
        $slide = $this->slides($this->page(Text::h1('Title'), Text::h2('Not the title')))[0];

        self::assertSame(1, substr_count($slide, '<p:ph type="title"/>'));
    }

    public function testAListIsOneTextBoxWithRealBullets(): void
    {
        $slide = $this->slides($this->page(ListNode::unordered('one', ListItem::make('two', ListNode::ordered('nested')))))[0];

        self::assertSame(1, substr_count($slide, '<p:sp>'));
        self::assertSame(2, substr_count($slide, '<a:buChar char="•"/>'));
        self::assertSame(1, substr_count($slide, '<a:buAutoNum type="arabicPeriod"/>'));
        self::assertStringContainsString('lvl="1"', $slide);
    }

    public function testATableIsNativeWithItsSpans(): void
    {
        $slide = $this->slides($this->page(
            Table::make()->row('a', TableCell::make('b')->rowspan(2))->row('c')->row(TableCell::make('d')->colspan(2)),
        ))[0];

        self::assertSame(3, substr_count($slide, '<a:tr '));
        self::assertSame(2, substr_count($slide, '<a:gridCol '));
        self::assertStringContainsString('rowSpan="2"', $slide);
        self::assertStringContainsString('vMerge="1"', $slide);
        self::assertStringContainsString('gridSpan="2"', $slide);
        self::assertStringContainsString('hMerge="1"', $slide);
    }

    public function testACoverImageIsCropped(): void
    {
        $slide = $this->slides($this->page(Image::file(__DIR__ . '/../../../art/quoin-social.png')->fit('cover')->width(in(3))->height(in(3))))[0];

        self::assertMatchesRegularExpression('/<a:srcRect l="[1-9]\d*" t="0" r="[1-9]\d*" b="0"\/>/', $slide);
    }

    public function testAPageNumberIsAField(): void
    {
        self::assertStringContainsString('type="slidenum"', $this->slides($this->page(PageNumber::make()))[0]);
    }

    public function testContentTallerThanASlideGoesOnWithANote(): void
    {
        $slides = $this->slides($this->page(Text::make(str_repeat('word ', 900))->size(pt(20))));

        self::assertGreaterThan(1, count($slides));
        self::assertSame(900, array_sum(array_map(static fn (string $s): int => substr_count(strip_tags($s), 'word'), $slides)));
        self::assertStringContainsString('content taller than its slide', implode("\n", $this->notes));
    }

    /** @param list<Node> $body */
    #[DataProvider('breaks')]
    public function testOnlyContentThatRanOutOfRoomIsReported(array $body, int $slides, ?string $took): void
    {
        self::assertCount($slides, $this->slides($this->page(...$body)));
        self::assertSame($took === null ? [] : ["pptx: approximated content taller than its slide, which took $took at page"], $this->notes);
    }

    /** @return iterable<string, array{list<Node>, int, ?string}> */
    public static function breaks(): iterable
    {
        $tall = static fn (): Text => Text::make(str_repeat('word ', 300))->size(pt(20)); // two slides
        $flow = static fn (Node ...$nodes): Node => Column::make(...$nodes)->columns(2);
        yield 'a page break' => [[Text::make('a'), PageBreak::make(), Text::make('b')], 2, null];
        yield 'breakBefore()' => [[Text::make('a'), Text::make('b')->breakBefore()], 2, null];
        yield 'in a column of a row' => [[Row::make(Column::make('a', PageBreak::make(), 'b'), Column::make('c'))], 2, null];
        yield 'in a table cell' => [[Table::make()->row(Column::make('a', PageBreak::make(), 'b'), 'c')], 2, null];
        yield 'first in a column of a row, below other content' => [[Text::make('intro'), Row::make(Column::make(PageBreak::make(), 'x'), 'y')], 2, null];
        yield 'first in a column, below other content' => [[Text::make('intro'), Column::make(PageBreak::make(), 'x')], 2, null];
        yield 'first in a table cell, below other content' => [[Text::make('intro'), Table::make()->row(TableCell::make(Column::make(PageBreak::make(), 'x')), 'y')], 2, null];
        yield 'a column break in the last column' => [[$flow(Text::make('a'), ColumnBreak::make(), Text::make('b'), ColumnBreak::make(), Text::make('c'))], 2, null];
        yield 'too much' => [[$tall()], 2, '1 more slide'];
        yield 'too much after a break' => [[Text::make('a'), PageBreak::make(), $tall()], 3, '1 more slide'];
        yield 'too much on both sides of a break' => [[$tall(), PageBreak::make(), $tall()], 4, '2 more slides'];
        yield 'too much beside a break' => [[Row::make(Column::make('a', PageBreak::make(), 'b')->width(in(1)), Column::make($tall())->width(in(10)))], 2, '1 more slide'];
        yield 'too tall for the column after a break' => [[Column::make('x')->height(in(4)), $flow(Text::make('a'), ColumnBreak::make(), Column::make('b')->height(in(5)))], 2, '1 more slide'];
    }

    public function testABlockEquationIsNativeWithAPictureFallback(): void
    {
        $slide = $this->slides($this->page(Equation::of(Math::tex('\\frac{1}{2}'))->size(pt(30))->color('#112233')))[0];
        [$native, $fallback] = $this->branches($slide);

        self::assertStringContainsString('<a14:m><m:oMathPara', $native);
        self::assertStringContainsString('<m:f>', $native);
        self::assertStringContainsString('sz="3000"', $native);
        self::assertStringContainsString('112233', $native);
        self::assertStringNotContainsString('<w:', $slide);
        self::assertStringContainsString('<p:pic>', $fallback);
    }

    public function testAnEquationInATextOrATableKeepsItsShapeWithATextFallback(): void
    {
        foreach ([Text::spans(Span::text('so '), Span::math(Math::tex('x^2')), Span::text(' grows')), Table::make()->row('a', Equation::of(Math::tex('x^2')))] as $node) {
            [$native, $fallback] = $this->branches($this->slides($this->page($node))[0]);

            self::assertStringContainsString('<m:sSup>', $native);
            self::assertStringNotContainsString('<m:', $fallback);
            self::assertStringContainsString('x²', $fallback);
            self::assertStringNotContainsString('quoin-math', $native . $fallback);
        }
    }

    public function testAnSvgIsEmbeddedWithNothingExternalAndAPngBesideIt(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 10 10" width="10" height="10"><rect width="10" height="10" fill="red"/><a xlink:href="https://example.org/x"><circle r="2"/></a></svg>';
        $slide = $this->slides($this->page(Svg::fromString($svg)->width(in(2))->opacity(0.5)))[0];

        self::assertStringContainsString('<asvg:svgBlip', $slide);
        self::assertStringContainsString('<a:alphaModFix amt="50000"/>', $slide);
        self::assertSame(['png', 'svg'], array_keys($this->media));
        self::assertStringNotContainsString('example.org', $this->media['svg']);
    }

    public function testAQrCodeIsAPictureWithItsValueAsAltText(): void
    {
        foreach ([QrCode::make('hello'), QrCode::make('hello')->shape('rounded')] as $qr) {
            $slide = $this->slides($this->page($qr->width(in(2))))[0];

            self::assertSame(1, substr_count($slide, '<p:pic>'));
            self::assertStringContainsString('descr="QR code: hello"', $slide);
            self::assertSame(['png'], array_keys($this->media));
        }
    }

    public function testAStyledQrCodeKeepsItsGradient(): void
    {
        $this->slides($this->page(QrCode::make('hello')->gradient('#ff0000', '#0000ff')->width(in(2))));
        $im = imagecreatefromstring($this->media['png']);
        self::assertNotFalse($im);
        $colors = [];
        for ($i = 0; $i < imagesx($im); $i += 5) {
            $c = imagecolorsforindex($im, (int) imagecolorat($im, $i, $i));
            if ($c['alpha'] < 10) {
                $colors["{$c['red']},{$c['green']},{$c['blue']}"] = true;
            }
        }

        self::assertGreaterThan(3, count($colors));
    }

    public function testAWebpImageIsConverted(): void
    {
        ob_start();
        imagewebp(imagecreatetruecolor(8, 8));
        $this->slides($this->page(Image::bytes((string) ob_get_clean())));

        self::assertStringStartsWith("\x89PNG", $this->media['png']);
    }

    public function testABoxAndWhatIsInItMoveTogether(): void
    {
        $card = Column::make(Text::make('Card'), Image::file(self::PNG)->width(in(1)))->padding(pt(12))->background('#eeeeee')->width(in(3));
        $slide = $this->slides($this->page('Before', $card))[0];

        self::assertSame(1, substr_count($slide, '<p:grpSp>'));
        self::assertMatchesRegularExpression('~<p:grpSp>.*name="Box .*Card.*<p:pic>.*</p:grpSp>~s', $slide);
        self::assertStringNotContainsString('Before', (string) strstr($slide, '<p:grpSp>'));
        self::assertMatchesRegularExpression('~<p:grpSpPr><a:xfrm><a:off x="914400" y="(\d+)"/><a:ext cx="2743200" cy="(\d+)"/><a:chOff x="914400" y="\1"/><a:chExt cx="2743200" cy="\2"/>~', $slide);
    }

    public function testATitleOrATableIsNeverInAGroup(): void
    {
        foreach ([Text::h1('Title'), Table::make()->row('a')] as $child) {
            self::assertStringNotContainsString('<p:grpSp>', $this->slides($this->page(Column::make($child, 'more')->background('#eeeeee')))[0]);
        }
    }

    public function testOpacityFadesEveryColorAndPictureInside(): void
    {
        $slide = $this->slides($this->page(Column::make(Text::make('x')->color('rgba(255, 0, 0, 0.5)'), Image::file(self::PNG)->width(in(1)))->background('#00ff00')->opacity(0.5)))[0];

        self::assertStringContainsString('<a:srgbClr val="FF0000"><a:alpha val="25000"/>', $slide);
        self::assertStringContainsString('<a:srgbClr val="00FF00"><a:alpha val="50000"/>', $slide);
        self::assertStringContainsString('<a:alphaModFix amt="50000"/>', $slide);
        self::assertSame([], $this->notes);
    }

    public function testATableOfContentsHasSlideNumbersThatJumpThere(): void
    {
        $slides = $this->slides(Document::make(
            Page::size(in(13.333), in(7.5))->body(Toc::make()),
            Page::size(in(13.333), in(7.5))->body(Text::h1('Alpha')),
            Page::size(in(13.333), in(7.5))->body(Text::h1('Beta')),
        ));

        self::assertSame(['Alpha', '2', 'Beta', '3'], self::texts($slides[0]));
        self::assertSame(4, preg_match_all('~<a:hlinkClick r:id="rId\d+" action="ppaction://hlinksldjump"/></p:cNvPr>~', $slides[0]));
        self::assertStringContainsString('relationships/slide" Target="../slides/slide2.xml"', $this->rels[0]);
        self::assertStringContainsString('relationships/slide" Target="../slides/slide3.xml"', $this->rels[0]);
        self::assertStringContainsString('prstDash val="sysDot"', $slides[0]);
    }

    public function testLinksKeepTheirTextsColor(): void
    {
        $slide = $this->slides($this->page(
            Text::spans(Span::text('see '), Span::link('here', 'https://example.org/a')),
            Link::to('https://example.org/b', Text::make('box'), Image::file(self::PNG)->width(in(1))),
        ))[0];

        self::assertSame(1, substr_count($slide, 'hlinkClr'));
        self::assertSame(2, preg_match_all('~<p:cNvPr [^>]*><a:hlinkClick r:id="rId\d+"/></p:cNvPr>~', $slide));
        self::assertStringContainsString('Target="https://example.org/a" TargetMode="External"', $this->rels[0]);
        self::assertStringContainsString('Target="https://example.org/b" TargetMode="External"', $this->rels[0]);
    }

    public function testALinkToNowhereIsLeftOut(): void
    {
        $slide = $this->slides($this->page(Link::to('#nowhere', 'text')))[0];

        self::assertStringNotContainsString('hlinkClick', $slide);
        self::assertStringNotContainsString("\x01", $slide);
    }

    public function testTextThatGoesOnOverTheNextSlideKeepsItsSpans(): void
    {
        $words = [];
        for ($i = 1; $i <= 900; $i++) {
            $words[] = "word$i";
        }
        $slides = $this->slides($this->page(Text::spans(
            Span::text(implode(' ', array_slice($words, 0, 300)) . ' '),
            Span::text(implode(' ', array_slice($words, 300, 300)), new Style(fontWeight: 700)),
            Span::text(' ' . implode(' ', array_slice($words, 600))),
        )->size(pt(20))));

        self::assertGreaterThan(2, count($slides));
        $parts = array_map(static fn (string $s): string => implode('', self::texts($s)), $slides);
        self::assertSame($words, explode(' ', implode(' ', $parts)));
        foreach ($slides as $slide) {
            preg_match_all('~<a:rPr[^>]* b="(\d)"[^>]*>(?:(?!</a:rPr>).)*</a:rPr><a:t>([^<]*)~s', $slide, $runs, PREG_SET_ORDER);
            foreach ($runs as [, $bold, $text]) {
                preg_match_all('/word(\d+)/', $text, $n);
                foreach ($n[1] as $number) {
                    self::assertSame((int) $number > 300 && (int) $number <= 600, $bold === '1', "word$number");
                }
            }
        }
        self::assertSame([sprintf('pptx: approximated content taller than its slide, which took %d more slides at page', count($slides) - 1)], $this->notes);
    }

    public function testATableCellKeepsTheTextOfABoxInIt(): void
    {
        $slide = $this->slides($this->page(Table::make()->row('a', Row::make(Column::make(Text::make('Paid')->color('#ffffff'))->background('#008000')->padding(pt(2)), 'today'))))[0];

        self::assertSame(['a', 'Paid', 'today'], self::texts($slide));
        self::assertStringContainsString('<a:highlight><a:srgbClr val="008000">', $slide);
        self::assertStringContainsString('approximated boxes or columns in a table cell', implode($this->notes));
    }

    public function testAMergedCellHasTheLineUnderItsLastRow(): void
    {
        $table = Table::make()->row(TableCell::make('a')->rowspan(2)->border(pt(1), '#ff0000'), 'b')->row('c');
        $slide = $this->slides($this->page($table))[0];

        self::assertSame(1, preg_match('~<a:tc vMerge="1">.*?</a:tc>~s', $slide, $m));
        self::assertMatchesRegularExpression('~<a:lnT w="0">.*<a:lnB w="12700"><a:solidFill><a:srgbClr val="FF0000"~s', $m[0] ?? '');
    }

    public function testAListKeepsItsNumbersOverSlidesAndGaps(): void
    {
        $slides = $this->slides($this->page(ListNode::ordered(...array_map(static fn (int $i): Text => Text::make("item $i")->size(pt(20)), range(1, 40)))));
        self::assertGreaterThan(1, count($slides));
        self::assertSame(1, preg_match('/item (\d+)/', self::texts($slides[1])[0], $m));
        self::assertStringContainsString('<a:buAutoNum type="arabicPeriod" startAt="' . ($m[1] ?? '') . '"/>', $slides[1]);

        self::assertSame(['', '10', '10'], self::starts($this->slides($this->page(ListNode::ordered('a', ListItem::make('b')->withValue(10), 'c')))[0]));
        self::assertSame(['', '2', '2'], self::starts($this->slides($this->page(ListNode::ordered(ListItem::make('a', 'more'), 'b', 'c')))[0]));
        self::assertSame(['', '', ''], self::starts($this->slides($this->page(ListNode::ordered('a', ListItem::make('b', ListNode::ordered('nested')))))[0]));
        self::assertSame([], $this->notes = array_values(preg_grep('/list number/', $this->notes) ?: []));
    }

    public function testAListItemThatIsAnEquationKeepsItsNumber(): void
    {
        $slide = $this->slides($this->page(ListNode::ordered(ListItem::make(Equation::of(Math::tex('x^2'))), ListItem::make(Equation::of(Math::tex('y^2'))))))[0];

        self::assertSame(['', ''], self::starts($this->branches($slide)[0]));
    }

    public function testAListWithABoxOfItsOwnKeepsItsBullets(): void
    {
        $slide = $this->slides($this->page(ListNode::unordered('a', 'b')->background('#eeeeee')->padding(pt(10))))[0];

        self::assertSame(2, substr_count($slide, '<a:buChar'));
        self::assertStringContainsString('<a:srgbClr val="EEEEEE"', $slide);
        self::assertStringContainsString('tIns="127000" rIns="127000"', $slide);
        self::assertSame([], $this->notes);
    }

    public function testNothingIsWrittenForAnEmptyList(): void
    {
        self::assertStringNotContainsString('<p:sp>', $this->slides($this->page(ListNode::unordered()))[0]);
    }

    public function testContentTooTallForItsBoxIsCutOffOnlyWhenAsked(): void
    {
        $doc = $this->page(Column::make(Text::make(str_repeat('word ', 900)), Text::make('below'))->height(in(1)), 'after');
        $path = (string) tempnam(sys_get_temp_dir(), 'pptx');
        $doc->export(new PptxExporter(), new PptxOptions(overflow: OverflowMode::Clip, onWarning: function (string $m): void { $this->notes[] = $m; }))->save($path);
        $zip = new \ZipArchive();
        $zip->open($path);
        $slide = (string) $zip->getFromName('ppt/slides/slide1.xml');
        $zip->close();
        unlink($path);

        self::assertStringContainsString('vertOverflow="clip"', $slide);
        self::assertStringContainsString('cy="914400"', $slide);
        self::assertStringNotContainsString('below', $slide);
        self::assertStringContainsString('after', $slide);
        self::assertStringContainsString('Content clipped', implode($this->notes));

        $this->expectException(LayoutOverflow::class);
        $this->slides($doc);
    }

    public function testALinkAroundContentInATableOrListIsKept(): void
    {
        foreach ([Table::make()->row('a', Link::to('https://example.org/z', Text::make('go'))), Table::make()->row(Row::make(Link::to('https://example.org/z', Text::make('go')), 'b'))] as $table) {
            $slide = $this->slides($this->page($table))[0];
            self::assertStringContainsString('<a:hlinkClick', $slide);
            self::assertStringContainsString('https://example.org/z', $this->rels[0]);
        }
    }

    public function testARowsBordersAreOnItsOuterCells(): void
    {
        $slide = $this->slides($this->page(Table::make()->bodyRow(TableRow::make('a', 'b')->border(pt(1), '#ff0000'))))[0];
        preg_match_all('~<a:(ln[LRTB]) w="12700"><a:solidFill><a:srgbClr val="FF0000"~', $slide, $m);

        self::assertSame(['lnL', 'lnT', 'lnB', 'lnR', 'lnT', 'lnB'], $m[1]);
    }

    public function testARowsBorderDoesNotSplitTheColumns(): void
    {
        $table = Table::make()
            ->bodyRow(TableRow::make(TableCell::make('tall')->rowspan(2), 'b')->border(pt(3), '#ff0000')->padding(pt(4)))
            ->row('c')->row('d', 'e');
        $slide = $this->slides($this->page($table))[0];

        self::assertSame(2, substr_count($slide, '<a:gridCol'));
        self::assertSame(6, substr_count($slide, '<a:tc>') + substr_count($slide, '<a:tc '));
        // The row's left line is on the cell that spans rows, and not between the two.
        self::assertSame(1, preg_match('~<a:tc rowSpan="2">.*?</a:tc>~s', $slide, $tall));
        self::assertStringContainsString('<a:lnL w="38100">', implode($tall));
        self::assertStringContainsString('<a:lnT w="38100">', implode($tall));
        self::assertStringContainsString('<a:lnR w="0">', implode($tall));
        self::assertSame(1, preg_match('~<a:t>b</a:t>.*?</a:tc>~s', $slide, $b));
        self::assertStringContainsString('<a:lnL w="0">', implode($b));
        self::assertStringContainsString('<a:lnR w="38100">', implode($b));
    }

    public function testATableThatGoesOnHasFullHeightRows(): void
    {
        $table = Table::make();
        foreach (range(1, 40) as $i) {
            $table = $table->row("row $i", 'x');
        }
        $slides = $this->slides($this->page($table->padding(pt(40))));
        self::assertGreaterThan(1, count($slides));
        foreach ($slides as $slide) {
            preg_match_all('~<a:tr h="(-?\d+)"~', $slide, $m);
            self::assertSame([], array_filter($m[1], static fn (string $h): bool => (int) $h < 200000));
        }
    }

    public function testEveryNumberOfAListStartsAtTheSamePlace(): void
    {
        $items = array_map(static fn (int $i): string => "item $i", range(1, 11));
        preg_match_all('~marL="(\d+)" indent="(-?\d+)"~', $this->slides($this->page(ListNode::ordered(...$items)))[0], $m);
        self::assertCount(11, $m[0]);
        self::assertCount(1, array_unique($m[0]));
        self::assertSame(0, (int) $m[1][0] + (int) $m[2][0]);

        // An item with a background makes the list separate boxes.
        $slide = $this->slides($this->page(ListNode::ordered(ListItem::make(Text::make('a')->background('#eeeeee')), 'b')))[0];
        preg_match_all('~<a:off x="(\d+)" y="\d+"/>(?:(?!<a:off).)*?<a:t>[12]\.</a:t>~s', $slide, $m);
        self::assertCount(2, $m[1]);
        self::assertCount(1, array_unique($m[1]));
    }

    /** The slide of the feature request: nothing in it is too large, but together it is. */
    private function crowded(): Page
    {
        $table = Table::make();
        foreach (range(1, 10) as $i) {
            $table = $table->row(Text::make("row $i")->size(pt(20)), Text::make('what it says')->size(pt(20)));
        }

        return Page::size(in(13.333), in(7.5))->margin(in(1))->body(
            Text::h1('A slide with too much on it'),
            Text::spans(Span::text('One large sentence that '), Span::text('says', Style::make(fontSize: pt(40))), Span::text(' what is in the table.'))->size(pt(30)),
            ListNode::ordered('one', 'two'),
            $table,
        )->footer(Text::make('footer')->size(pt(10)))->notes(Text::make('a note')->size(pt(12)));
    }

    public function testAPageIsScaledToFitItsSlide(): void
    {
        self::assertGreaterThan(1, count($this->slides(Document::make($this->crowded()))));
        $this->notes = [];

        $doc = Document::make(Page::size(in(13.333), in(7.5))->body('short')->fitContent(), $this->crowded()->fitContent(0.3));
        $output = $doc->export(new PptxExporter());
        [$short, $long] = $output->pages();
        self::assertSame([1, 1, 1, 1.0], [$short->page, $short->first, $short->count, $short->scale]);
        self::assertSame([2, 2, 1, false, false], [$long->page, $long->first, $long->count, $long->spilled(), $long->minimumReached]);
        self::assertLessThan(1.0, $long->scale);

        $slide = $this->slides($doc)[1];
        self::assertSame([], $this->notes);
        self::assertSame(10, substr_count($slide, '<a:tr '));
        // Every size is in the file: the sentence, a word in it with a size of its own, and the table's text.
        foreach ([30, 40, 20] as $size) {
            self::assertStringContainsString(' sz="' . (int) round($size * $long->scale * 100) . '"', $slide);
            self::assertStringNotContainsString(' sz="' . $size * 100 . '"', $slide);
        }
        self::assertStringContainsString(' sz="1000"', $slide, 'the footer keeps its size');
        preg_match_all('~marL="(\d+)" indent="(-?\d+)"[^>]*lvl~', $slide, $m);
        self::assertSame([$m[1][0], $m[1][0]], $m[1]);
        self::assertSame(0, (int) $m[1][0] + (int) $m[2][0], 'list numbers start at the edge');
        self::assertEquals($output->pages(), $doc->export(new PptxExporter())->pages());
    }

    public function testATextAndABoxAreScaledToFit(): void
    {
        $name = Text::spans(Span::text('Maximiliana Featherstonehaugh-Cholmondeley '), Span::text('de la Fontaine', Style::make(fontSize: pt(60))))->size(pt(48));
        $box = Column::make(...array_fill(0, 8, 'line'))->size(pt(20))->padding(pt(10))->background('#eeeeee')->height(in(1.5));
        $slide = $this->slides($this->page(Text::h1('Certificate'), $name->fitContent(0.2), $box->fitContent(0.2)))[0];

        self::assertSame([], $this->notes);
        preg_match_all('~<a:rPr[^>]* sz="(\d+)"[^>]*>(?:(?!</a:rPr>).)*</a:rPr><a:t>([^<]*)~s', $slide, $m);
        $sizes = array_combine($m[2], array_map(intval(...), $m[1]));
        self::assertLessThan(4800, $sizes['Maximiliana Featherstonehaugh-Cholmondeley ']);
        self::assertEqualsWithDelta(1.25, $sizes['de la Fontaine'] / $sizes['Maximiliana Featherstonehaugh-Cholmondeley '], 0.001);
        self::assertLessThan(2000, $sizes['line']);
        self::assertStringContainsString('cy="1371600"', $slide, 'the box keeps its height');
    }

    public function testASlideThatCannotBeScaledEnoughIsReportedByPage(): void
    {
        $doc = Document::make(Page::size(in(13.333), in(7.5))->body('short'), $this->crowded()->fitContent(0.95));
        self::assertGreaterThan(2, count($this->slides($doc)));
        self::assertCount(1, $this->notes);
        self::assertStringContainsString('smallest scale Page::fitContent() may use (0.95), which became 2 pages at page[1]', $this->notes[0]);
        $result = $doc->export(new PptxExporter())->pages()[1];
        self::assertSame([2, 0.95, true, true], [$result->count, $result->scale, $result->spilled(), $result->minimumReached]);
    }

    public function testRowPaddingKeepsTheTablesWidthAndItsTextsPlace(): void
    {
        $slide = $this->slides($this->page(Table::make()->bodyRow(TableRow::make('a', 'b')->padding(pt(20)))->row('c', 'd')))[0];

        self::assertSame(1, preg_match('~<p:xfrm><a:off x="914400" y="914400"/><a:ext cx="(\d+)"~', $slide, $m));
        self::assertEqualsWithDelta((13.333 - 2) * 914400, (int) ($m[1] ?? 0), 100);
        preg_match_all('~marL="(\d+)"[^>]*marT="(\d+)"~', substr($slide, (int) strpos($slide, '<a:tbl>')), $m);
        $cells = array_values(array_filter($m[1], static fn (string $l): bool => $l !== '0'));
        // The padded row's first text starts 20pt further in than the plain row's.
        self::assertSame(254000, (int) $cells[0] - (int) $cells[2]);
    }

    public function testWhatIsCutOffIsCutOffInsideListsAndTablesToo(): void
    {
        $box = Column::make(Text::make(str_repeat('word ', 900)), 'below')->height(in(1));
        foreach ([ListNode::unordered(ListItem::make($box), 'next'), Table::make()->row($box, 'next')] as $node) {
            $slide = $this->clipped($node);
            self::assertStringNotContainsString('below', $slide);
            self::assertStringContainsString('next', $slide);
            self::assertLessThan(400, substr_count($slide, 'word'));
            self::assertGreaterThan(50, substr_count($slide, 'word'));
        }
    }

    public function testALineEndsWhereItsBoxIsCutOff(): void
    {
        $slide = $this->clipped(Column::make(Column::make(str_repeat('word ', 900))->apply(Style::make(borderWidth: Edges::of(pt(0), pt(0), pt(0), pt(3)), borderColor: Color::parse('#ff0000'))))->height(in(1)));

        self::assertMatchesRegularExpression('~name="Line \d+".*?cy="914400"~s', $slide);
        self::assertStringNotContainsString('cy="5', $slide);
    }

    public function testAnEquationThatIsCutOffKeepsItsPlace(): void
    {
        $slide = $this->clipped(Column::make('q', Equation::of(Math::tex('\frac{a}{b}'))->size(pt(80)))->height(in(1)));

        self::assertStringNotContainsString('vertOverflow', substr($slide, (int) strpos($slide, 'name="Equation')));
        self::assertStringContainsString('cut off by its box, shown whole', implode($this->notes));
    }

    public function testALinkAroundAnEquationIsKeptOrReported(): void
    {
        $link = Link::to('https://example.org/q', Equation::of(Math::tex('x')));
        self::assertStringContainsString('hlinkClick', $this->slides($this->page(ListNode::unordered(ListItem::make($link))))[0]);
        self::assertSame([], preg_grep('/link around/', $this->notes));
        $this->slides($this->page(Table::make()->row($link)));
        self::assertNotSame([], preg_grep('/dropped link around an equation in a table cell/', $this->notes));
    }

    public function testAVeryLargeEquationStillHasAPicture(): void
    {
        $matrix = '\begin{matrix}' . implode('\\\\', array_fill(0, 7, implode('&', array_fill(0, 12, 'x_{10}')))) . '\end{matrix}';
        $doc = Document::make(Page::size(in(50), in(20))->margin(in(1))->body(Equation::of(Math::tex($matrix))->size(pt(60))));

        self::assertStringContainsString('<p:pic>', $this->slides($doc)[0]);
    }

    public function testABlankTextKeepsItsBorder(): void
    {
        self::assertStringContainsString('FF0000', $this->slides($this->page(Text::make('')->border(pt(2), '#ff0000')))[0]);
    }

    public function testAPictureFadesWithItsBox(): void
    {
        $slide = $this->slides($this->page(Image::file(self::PNG)->width(in(1))->background('#ff0000')->opacity(0.5)))[0];

        self::assertStringContainsString('<a:srgbClr val="FF0000"><a:alpha val="50000"/>', $slide);
        self::assertStringContainsString('amt="50000"', $slide);
    }

    public function testAnEquationsPictureIsFadedOnce(): void
    {
        self::assertStringContainsString('amt="50000"', $this->slides($this->page(Equation::of(Math::tex('x^2'))->opacity(0.5)))[0]);
    }

    public function testAnEquationKeepsItsPadding(): void
    {
        $slide = $this->slides($this->page(Equation::of(Math::tex('x^2'))->padding(pt(30))->background('#eeeeee')))[0];

        self::assertStringContainsString('lIns="381000"', $slide);
        self::assertStringContainsString('<a:off x="1295400"', $this->branches($slide)[1]);
    }

    public function testOpacityReachesListsAndTables(): void
    {
        foreach ([
            ListNode::unordered(Text::make('li')->opacity(0.3), 'full'),
            Table::make()->row(Text::make('tc')->opacity(0.3), 'full'),
            Table::make()->bodyRow(TableRow::make('a')->opacity(0.3))->row('full'),
            ListNode::unordered(ListItem::make(Equation::of(Math::tex('x'))->opacity(0.3)), 'full'),
        ] as $node) {
            $slide = $this->slides($this->page($node))[0];
            self::assertStringContainsString('<a:alpha val="30000"/>', $slide);
            self::assertStringNotContainsString('<a:alpha', substr($slide, (int) strrpos($slide, '<a:pPr')));
        }
    }

    public function testTheSlideCountIsWritten(): void
    {
        $page = Page::size(in(10), in(5))->footer(PageNumber::make('{page} of {total}'))->body('x');
        $slides = $this->slides(Document::make($page, $page));

        self::assertSame(['x', '‹#›', ' of ', '2'], self::texts($slides[1]));
    }

    public function testWhatPowerPointCannotTakeIsReportedAndStrictModeThrows(): void
    {
        $pdf = Document::make(Page::a4()->body('t'))->toPdf()->bytes();
        $doc = $this->page(PdfPage::bytes($pdf));
        $this->slides($doc);
        self::assertSame(['pptx: dropped embedded PDF page at page > body > pdf-page[0]'], $this->notes);

        $this->expectException(UnsupportedFeature::class);
        $doc->export(new PptxExporter(), new ExportOptions(strict: true));
    }

    public function testTheLanguageAndPropertiesAreTheDocuments(): void
    {
        $slide = $this->slides($this->page('Bonjour')->lang('fr-FR')->title('Un & deux')->author('A'))[0];

        self::assertStringContainsString('lang="fr-FR"', $slide);
        self::assertStringNotContainsString('en-US', $slide);
        self::assertStringContainsString('<dc:title>Un &amp; deux</dc:title>', $this->core);
    }

    public function testTheSameDocumentGivesTheSameBytes(): void
    {
        $doc = fn (): string => $this->page(Text::h1('x'), QrCode::make('y')->shape('rounded'))->export(new PptxExporter())->bytes();

        self::assertSame($doc(), $doc());
    }

    public function testASlideSizePowerPointRefusesIsClamped(): void
    {
        $this->slides(Document::make(Page::size(in(60), in(5))->body('x')));

        self::assertSame(['pptx: approximated slide size outside what PowerPoint allows (1 to 56 in), clamped at document'], $this->notes);
    }

    /** @return list<string> the text runs, in order */
    private static function texts(string $slide): array
    {
        preg_match_all('~<a:t>([^<]*)</a:t>~', $slide, $m);

        return $m[1];
    }

    /** @return array{string, string} what PowerPoint reads, and what others do */
    private function branches(string $slide): array
    {
        if (preg_match('~<mc:Choice[^>]*Requires="a14">(.*)</mc:Choice><mc:Fallback>(.*)</mc:Fallback>~s', $slide, $m) !== 1) {
            self::fail('No shape in two versions.');
        }

        return [$m[1], $m[2]];
    }

    private function page(\Quoin\Node|\Quoin\Component|string ...$body): Document
    {
        return Document::make(Page::size(in(13.333), in(7.5))->margin(in(1))->body(...$body));
    }

    /** The first slide, with what is too tall cut off. */
    private function clipped(\Quoin\Node $node): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'pptx');
        $this->page($node)->export(new PptxExporter(), new PptxOptions(overflow: OverflowMode::Clip, onWarning: function (string $m): void { $this->notes[] = $m; }))->save($path);
        $zip = new \ZipArchive();
        $zip->open($path);
        $slide = (string) $zip->getFromName('ppt/slides/slide1.xml');
        $zip->close();
        unlink($path);

        return $slide;
    }

    /** @return list<string> each numbered paragraph's startAt */
    private static function starts(string $slide): array
    {
        preg_match_all('~<a:buAutoNum type="\w+"(?: startAt="(\d+)")?/>~', $slide, $m);

        return $m[1];
    }

    /** @return list<string> */
    private function slides(Document $doc): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'pptx');
        $doc->export(new PptxExporter(), new ExportOptions(onWarning: function (string $m): void { $this->notes[] = $m; }))->save($path);
        $zip = new \ZipArchive();
        $zip->open($path);
        $out = [];
        for ($i = 1; ($xml = $zip->getFromName("ppt/slides/slide$i.xml")) !== false; $i++) {
            self::assertNotFalse(simplexml_load_string($xml));
            $out[] = $xml;
        }
        $this->rels = [];
        foreach (array_keys($out) as $i) {
            $this->rels[] = (string) $zip->getFromName('ppt/slides/_rels/slide' . ($i + 1) . '.xml.rels');
        }
        $this->core = (string) $zip->getFromName('docProps/core.xml');
        $this->media = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (str_starts_with($name, 'ppt/media/')) {
                $this->media[pathinfo($name, PATHINFO_EXTENSION)] = (string) $zip->getFromIndex($i);
            }
        }
        ksort($this->media);
        $zip->close();
        unlink($path);

        return $out;
    }
}
