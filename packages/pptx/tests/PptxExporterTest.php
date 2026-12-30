<?php

declare(strict_types=1);

namespace Quoin\Pptx\Tests;

use PHPUnit\Framework\TestCase;
use Phactorial\Math;
use Quoin\{Column, Document, Equation, Image, Link, ListItem, ListNode, Page, PageNumber, PdfPage, QrCode, Row, Span, Svg, Table, TableCell, Text, Toc};
use Quoin\Exception\UnsupportedFeature;
use Quoin\Export\ExportOptions;
use Quoin\Pptx\PptxExporter;
use Quoin\Style\Style;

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
        self::assertStringContainsString('relationships/slide" Target="slide2.xml"', $this->rels[0]);
        self::assertStringContainsString('relationships/slide" Target="slide3.xml"', $this->rels[0]);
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
        self::assertSame([sprintf('pptx: approximated content taller than its slide: 1 page became %d slides at document', count($slides))], $this->notes);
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
