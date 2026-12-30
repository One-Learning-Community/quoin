<?php

declare(strict_types=1);

namespace Quoin\Pptx\Tests;

use Phactorial\Math;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Quoin\{Column, Component, Document, Equation, Image, Link, ListNode, Node, Page, PageBreak, QrCode, Row, Span, Table, TableCell, Text, Toc};
use Quoin\Decorator\{Blockquote, Card, Stat};
use Quoin\Exception\{InvalidStructure, InvalidValue, UnsupportedFeature};
use Quoin\Pptx\{PptxExporter, PptxOptions};
use Quoin\Pptx\Tests\Support\OoxmlValidator;
use Quoin\Style\{Style, Theme, ThemeOverride};
use Quoin\Value\Color;

use function Quoin\{in, pt};

final class NotesAndTemplateTest extends TestCase
{
    private const string PNG = __DIR__ . '/../../../art/quoin-mark-256.png';

    /** @var list<string> */
    private array $files = [];
    /** @var list<string> */
    private array $warnings = [];

    protected function tearDown(): void
    {
        array_map('unlink', $this->files);
    }

    public function testNotesAreWrittenInThePagesOwnLook(): void
    {
        $parts = $this->export(self::page(Text::h1('Leaf'))->notes(
            Text::spans(Span::text('Ask '), Span::link('this', 'https://example.org/q'), Span::text(' first.'))->bold()->color('#ff0000')->size(pt(30)),
            ListNode::unordered('one', 'two'),
            Text::spans(Span::text('Then '), Span::math(Math::tex('x^2'))),
        ));
        $notes = $parts['ppt/notesSlides/notesSlide1.xml'];

        self::assertSame(['Ask ', 'this', ' first.', 'one', 'two', 'Then ', 'x²'], self::texts($notes));
        self::assertStringContainsString(' b="1"', $notes);
        self::assertSame(2, substr_count($notes, '<a:buChar'));
        foreach (['sz=', 'FF0000', 'latin', 'a14:m', 'quoin-math'] as $absent) {
            self::assertStringNotContainsString($absent, $notes);
        }
        self::assertStringContainsString('Target="https://example.org/q"', $parts['ppt/notesSlides/_rels/notesSlide1.xml.rels']);
        self::assertStringNotContainsString('example.org', $parts['ppt/slides/_rels/slide1.xml.rels']);
        self::assertStringContainsString('notesSlides/notesSlide1.xml', $parts['ppt/slides/_rels/slide1.xml.rels']);
        self::assertStringNotContainsString('Ask', $parts['ppt/slides/slide1.xml']);
        self::assertSame([], $this->warnings);
    }

    public function testNotesStayWithThePagesFirstSlide(): void
    {
        $parts = $this->export(self::page(Text::make(str_repeat('word ', 1500))->size(pt(20)))->notes('Slowly'), self::page('last'));

        self::assertArrayHasKey('ppt/slides/slide3.xml', $parts);
        self::assertSame(['ppt/notesSlides/notesSlide1.xml'], array_values(preg_grep('~notesSlide\d+\.xml$~', array_keys($parts)) ?: []));
    }

    public function testWithoutNotesThereIsNoNotesMaster(): void
    {
        self::assertSame([], preg_grep('/notes/i', array_keys($this->export(self::page('x')))));
    }

    public function testNoOtherFormatShowsNotes(): void
    {
        $with = Document::make(self::page('Slide')->notes('SecretNote'))->createdAt(new \DateTimeImmutable('2026-01-01'));
        $without = Document::make(self::page('Slide'))->createdAt(new \DateTimeImmutable('2026-01-01'));

        self::assertSame($without->toPdf()->bytes(), $with->toPdf()->bytes());
        self::assertSame($without->toHtml()->bytes(), $with->toHtml()->bytes());
    }

    public function testWhatNotesCannotHoldIsReported(): void
    {
        $this->export(self::page('x')->notes(Row::make('a', 'b')));
        self::assertSame(['pptx: approximated boxes or columns in speaker notes, written as lines of text at page > notes'], $this->warnings);

        foreach ([Image::file(self::PNG)->width(in(1)), Toc::make()] as $node) {
            try {
                Document::make(self::page(Text::h1('x'))->notes($node))->export(new PptxExporter(), new PptxOptions(strict: true));
                self::fail('Expected strict mode to throw.');
            } catch (UnsupportedFeature $e) {
                self::assertStringContainsString('in speaker notes', $e->getMessage());
            }
        }
    }

    public function testSlidesUseTheTemplatesMasterThemeAndLayouts(): void
    {
        $template = $this->template();
        $parts = $this->exportWith($template, self::page(Text::h1('A')), self::page('B'), self::page(Text::h1('C'))->slideLayout('title slide'));

        self::assertStringContainsString('School', $parts['ppt/theme/theme1.xml']);
        self::assertSame('logo', $parts['ppt/media/logo.png']);
        foreach ([1 => 'slideLayout2', 2 => 'slideLayout3', 3 => 'slideLayout1'] as $slide => $layout) {
            self::assertStringContainsString("../slideLayouts/$layout.xml", $parts["ppt/slides/_rels/slide$slide.xml.rels"]);
        }
        self::assertStringContainsString('<p:ph type="title"/>', $parts['ppt/slides/slide1.xml']);
        self::assertStringContainsString('<p:ph type="ctrTitle"/>', $parts['ppt/slides/slide3.xml']);
        self::assertStringNotContainsString('OldSlide', implode($parts));
        self::assertArrayNotHasKey('ppt/slides/old.xml', $parts);
        self::assertArrayNotHasKey('ppt/vbaProject.bin', $parts);
        self::assertStringContainsString('presentation.main+xml', $parts['[Content_Types].xml']);
        self::assertStringNotContainsString('macroEnabled', $parts['[Content_Types].xml']);
        self::assertSame([], $this->warnings);
    }

    public function testAThemeFileWorksLikeATemplate(): void
    {
        $parts = $this->exportWith($this->template('thmx'), self::page(Text::h1('A'))->notes('n'));

        self::assertStringContainsString('School', $parts['ppt/theme/theme1.xml']);
        self::assertStringContainsString('Target="ppt/presentation.xml"', $parts['_rels/.rels']);
        self::assertSame([], preg_grep('~^theme/~', array_keys($parts)));
        self::assertStringContainsString('Target="/ppt/theme/theme1.xml"', $parts['ppt/slideMasters/_rels/slideMaster1.xml.rels']);
    }

    public function testAnUnknownLayoutListsTheOnesThereAre(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('the template has "Title Slide", "Title Only", "Empty"');
        $this->exportWith($this->template(), self::page('x')->slideLayout('Nope'));
    }

    public function testALayoutWithoutATemplateIsReported(): void
    {
        $this->export(self::page('x')->slideLayout('Title Slide'));

        self::assertSame(['pptx: approximated slide layout "Title Slide", which needs a template at slide 1'], $this->warnings);
    }

    public function testPagesMustBeTheTemplatesSize(): void
    {
        $this->expectException(InvalidStructure::class);
        $this->expectExceptionMessage('are 13.333 x 7.5 in; make the pages that size, as in Page::size(in(13.333), in(7.5))');
        $this->exportWith($this->template(), Page::a4()->body('x'));
    }

    /** @return iterable<string, array{\Closure(\ZipArchive): mixed, string}> */
    public static function broken(): iterable
    {
        yield 'not PowerPoint' => [static fn (\ZipArchive $z) => $z->addFromString('_rels/.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"/>'), 'it is not a PowerPoint file'];
        yield 'strict' => [static fn (\ZipArchive $z) => $z->addFromString('ppt/presentation.xml', '<p:presentation xmlns:p="http://purl.oclc.org/ooxml/presentationml/main"/>'), 'Strict Open XML'];
        yield 'missing part' => [static fn (\ZipArchive $z) => $z->deleteName('ppt/theme/theme1.xml'), 'its ppt/theme/theme1.xml is missing'];
        yield 'bad XML' => [static fn (\ZipArchive $z) => $z->addFromString('ppt/presentation.xml', '<p:pres'), 'its ppt/presentation.xml cannot be read'];
    }

    /** @param \Closure(\ZipArchive): mixed $break */
    #[DataProvider('broken')]
    public function testABrokenTemplateSaysWhatIsWrong(\Closure $break, string $message): void
    {
        $path = $this->template();
        $zip = new \ZipArchive();
        $zip->open($path);
        $break($zip);
        $zip->close();

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage($message);
        $this->exportWith($path, self::page('x'));
    }

    public function testATemplateThatIsNotThereOrNotAZip(): void
    {
        foreach (['/nowhere/x.potx' => 'there is no such file', __FILE__ => 'it is not a .pptx'] as $path => $message) {
            try {
                $this->exportWith($path, self::page('x'));
                self::fail('Expected an exception.');
            } catch (InvalidValue $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function testTextTakesTheTemplatesColors(): void
    {
        $parts = $this->exportWith($this->dark(), self::page(
            Text::h1('Title'),
            Text::make('Plain'),
            Text::make('Chosen')->color('#dc2626'),
            Text::make('Accent')->color('accent-2'),
            Card::make('Body')->title('Strip'),
        ));
        $slide = $parts['ppt/slides/slide1.xml'];

        self::assertStringNotContainsString('<a:solidFill>', self::runOf($slide, 'Title'));
        self::assertStringContainsString('<a:schemeClr val="tx1">', self::runOf($slide, 'Plain'));
        self::assertStringContainsString('<a:srgbClr val="DC2626">', self::runOf($slide, 'Chosen'));
        self::assertStringContainsString('<a:schemeClr val="accent2">', self::runOf($slide, 'Accent'));
        self::assertStringContainsString('<a:schemeClr val="tx1"><a:alpha val="8000"/>', $slide);
        self::assertStringNotContainsString('0F172A', $slide);
    }

    public function testTextOnAnAuthorsBackgroundIsTheTemplateColorThatShows(): void
    {
        $slide = $this->exportWith($this->dark(), self::page(
            Column::make('On light')->background('#ffffff'),
            Column::make('On dark')->background('#111827'),
            Table::make()->row(TableCell::make('In cell')->background('#fef9c3'), 'Bare cell'),
        ))['ppt/slides/slide1.xml'];

        foreach (['On light' => 'dk1', 'On dark' => 'lt1', 'In cell' => 'dk1', 'Bare cell' => 'tx1'] as $text => $color) {
            self::assertStringContainsString("<a:schemeClr val=\"$color\">", self::runOf($slide, $text), $text);
        }
    }

    public function testWhatNeedsCareOnADarkTemplate(): void
    {
        $slide = $this->exportWith($this->dark(), self::page(
            Text::h1('Faded')->opacity(0.3),
            Table::make()->row('On white')->background('#ffffff'),
            Table::make()->row('a', Stat::make('42')->label('Score')),
            Column::make('a')->border(pt(2), Color::black()),
            Column::make('b')->border(pt(2)),
            Column::make('c', 'd')->columns(2)->columnRule(pt(5)),
        ))['ppt/slides/slide1.xml'];

        self::assertStringContainsString('<a:ln w="63500"><a:solidFill><a:schemeClr val="tx1">', $slide);

        self::assertStringContainsString('<a:schemeClr val="tx1"><a:alpha val="30000"/>', self::runOf($slide, 'Faded'));
        self::assertStringContainsString('<a:schemeClr val="dk1">', self::runOf($slide, 'On white'));
        self::assertStringNotContainsString('highlight', self::runOf($slide, '42'));
        self::assertStringContainsString('<a:ln w="25400"><a:solidFill><a:srgbClr val="000000">', $slide);
        self::assertStringContainsString('<a:ln w="25400"><a:solidFill><a:schemeClr val="tx1">', $slide);
    }

    public function testALayoutHasTheColorsOfItsOwnMaster(): void
    {
        $path = $this->template(logo: false);
        $zip = new \ZipArchive();
        $zip->open($path);
        // A second, dark master beside the light one, with a layout of its own.
        $copy = static function (string $from, string $to, array $change = []) use ($zip): void {
            $zip->addFromString($to, strtr((string) $zip->getFromName($from), $change));
        };
        $copy('ppt/slideMasters/slideMaster1.xml', 'ppt/slideMasters/slideMaster2.xml', ['bg1="lt1"' => 'bg1="dk1"', 'tx1="dk1"' => 'tx1="lt1"', '2147483649' => '2147483660', '2147483650' => '2147483661', '2147483651' => '2147483662']);
        $copy('ppt/slideMasters/_rels/slideMaster1.xml.rels', 'ppt/slideMasters/_rels/slideMaster2.xml.rels', ['slideLayout3' => 'slideLayout4']);
        $copy('ppt/slideLayouts/slideLayout3.xml', 'ppt/slideLayouts/slideLayout4.xml', ['"Empty"' => '"Dark Empty"']);
        $copy('ppt/slideLayouts/_rels/slideLayout3.xml.rels', 'ppt/slideLayouts/_rels/slideLayout4.xml.rels', ['slideMaster1' => 'slideMaster2']);
        $copy('ppt/presentation.xml', 'ppt/presentation.xml', ['</p:sldMasterIdLst>' => '<p:sldMasterId id="2147483659" r:id="rId99"/></p:sldMasterIdLst>']);
        $copy('ppt/_rels/presentation.xml.rels', 'ppt/_rels/presentation.xml.rels', ['</Relationships>' => '<Relationship Id="rId99" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideMaster" Target="slideMasters/slideMaster2.xml"/></Relationships>']);
        $zip->close();
        $qr = QrCode::make('https://example.org')->width(in(1));
        $parts = $this->exportWith($path, self::page($qr)->slideLayout('Dark Empty'), self::page($qr)->slideLayout('Empty'));

        self::assertStringContainsString('name="Plate', $parts['ppt/slides/slide1.xml']);
        self::assertStringNotContainsString('name="Plate', $parts['ppt/slides/slide2.xml']);
    }

    public function testNotesGoOnAfterAPageBreakAndKeepLinks(): void
    {
        $parts = $this->export(self::page('x')->notes('one', PageBreak::make(), 'two', Link::to('https://example.org/n', Text::make('three'))));

        self::assertSame(['one', 'two', 'three'], self::texts($parts['ppt/notesSlides/notesSlide1.xml']));
        self::assertStringContainsString('https://example.org/n', $parts['ppt/notesSlides/_rels/notesSlide1.xml.rels']);
        self::assertStringContainsString('<a:p/>', $this->export(self::page('x')->notes(Image::file(self::PNG)->width(in(1))))['ppt/notesSlides/notesSlide1.xml']);
    }

    public function testColorsAThemeSetsStay(): void
    {
        $doc = Document::make(self::page('Plain', Blockquote::make('q')->cite('Who')))->theme(new ThemeOverride(color: Color::parse('#123456')));
        $path = $this->temporary();
        $doc->export(new PptxExporter(), new PptxOptions(template: $this->dark()))->save($path);
        self::assertStringContainsString('<a:srgbClr val="123456">', self::runOf(self::parts($path)['ppt/slides/slide1.xml'], 'Plain'));

        $theme = Theme::default()->withStyle('blockquote.cite', Style::make(color: Color::parse('#654321')));
        $doc = Document::make(self::page('Plain', Blockquote::make('q')->cite('Who')));
        $doc->export(new PptxExporter(), new PptxOptions(theme: $theme, template: $this->dark()))->save($path);
        self::assertStringContainsString('<a:srgbClr val="654321">', implode(self::parts($path)));
    }

    public function testAQrCodeStaysDarkOnLight(): void
    {
        $qr = QrCode::make('https://example.org')->width(in(1));

        self::assertStringContainsString('name="Plate', $this->exportWith($this->dark(), self::page($qr))['ppt/slides/slide1.xml']);
        self::assertStringNotContainsString('name="Plate', $this->exportWith($this->template(logo: false), self::page($qr))['ppt/slides/slide1.xml']);
        self::assertStringNotContainsString('name="Plate', $this->export(self::page($qr))['ppt/slides/slide1.xml']);
    }

    public function testASlideFollowsALayoutThatSwapsDarkAndLight(): void
    {
        $path = $this->template(logo: false);
        $zip = new \ZipArchive();
        $zip->open($path);
        $part = 'ppt/slideLayouts/slideLayout1.xml';
        $swap = '<p:clrMapOvr><a:overrideClrMapping bg1="dk1" tx1="lt1" bg2="dk2" tx2="lt2" accent1="accent1" accent2="accent2" accent3="accent3" accent4="accent4" accent5="accent5" accent6="accent6" hlink="hlink" folHlink="folHlink"/></p:clrMapOvr>';
        $zip->addFromString($part, (string) preg_replace('~<p:clrMapOvr>.*?</p:clrMapOvr>~s', $swap, (string) $zip->getFromName($part)));
        $zip->close();
        $qr = QrCode::make('https://example.org')->width(in(1));
        $doc = Document::make(self::page(Text::h1('A'), $qr)->slideLayout('Title Slide'), self::page(Text::h1('B'), $qr));
        $out = $this->temporary();
        $doc->export(new PptxExporter(), new PptxOptions(template: $path))->save($out);
        $parts = self::parts($out);

        self::assertStringContainsString('overrideClrMapping', $parts['ppt/slides/slide1.xml']);
        self::assertStringContainsString('name="Plate', $parts['ppt/slides/slide1.xml']);
        self::assertStringContainsString('masterClrMapping', $parts['ppt/slides/slide2.xml']);
        self::assertStringNotContainsString('name="Plate', $parts['ppt/slides/slide2.xml']);
        OoxmlValidator::assertValid((string) file_get_contents($out));
    }

    /** A template whose master writes light on dark. */
    private function dark(): string
    {
        $path = $this->template(logo: false);
        $zip = new \ZipArchive();
        $zip->open($path);
        $part = 'ppt/slideMasters/slideMaster1.xml';
        $zip->addFromString($part, str_replace(['bg1="lt1"', 'tx1="dk1"'], ['bg1="dk1"', 'tx1="lt1"'], (string) $zip->getFromName($part)));
        $zip->close();

        return $path;
    }

    /** The properties of the run that says $text. */
    private static function runOf(string $xml, string $text): string
    {
        self::assertSame(1, preg_match('~<a:rPr(?:(?!<a:rPr).)*?</a:rPr><a:t>' . $text . '</a:t>~s', $xml, $m), $text);

        return $m[0];
    }

    public function testTheFilesAreValid(): void
    {
        $doc = Document::make(self::page(Text::h1('A'), Column::make('card')->background('#eeeeee'))->notes('Say hello', ListNode::ordered('a', 'b'), Link::to('https://example.org', 'x'), Equation::of(Math::tex('\\frac{1}{2}'))));

        OoxmlValidator::assertValid($doc->export(new PptxExporter())->bytes());
        OoxmlValidator::assertValid($doc->export(new PptxExporter(), new PptxOptions(template: $this->template(logo: false)))->bytes());
    }

    private static function page(Node|Component|string ...$body): Page
    {
        return Page::size(in(13.333), in(7.5))->margin(in(1))->body(...$body);
    }

    /** @return array<string, string> the file's parts by name */
    private function export(Page ...$pages): array
    {
        return $this->exportWith(null, ...$pages);
    }

    /** @return array<string, string> */
    private function exportWith(?string $template, Page ...$pages): array
    {
        $this->warnings = [];
        $path = $this->temporary();
        Document::make(...$pages)->export(new PptxExporter(), new PptxOptions(template: $template, onWarning: function (string $m): void {
            $this->warnings[] = $m;
        }))->save($path);

        return self::parts($path);
    }

    /** @return array<string, string> */
    private static function parts(string $path): array
    {
        $zip = new \ZipArchive();
        $zip->open($path);
        $parts = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $parts[(string) $zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
        }
        $zip->close();

        return $parts;
    }

    private function temporary(): string
    {
        return $this->files[] = (string) tempnam(sys_get_temp_dir(), 'pptx');
    }

    /** A template like PowerPoint's: a slide and macros to leave behind, a logo, and layouts that don't all say their type. */
    private function template(string $kind = 'potx', bool $logo = true): string
    {
        $path = $this->temporary();
        Document::make(self::page('OldSlide'))->export(new PptxExporter())->save($path);
        $parts = self::parts($path);
        $parts['ppt/slides/old.xml'] = $parts['ppt/slides/slide1.xml'];
        $parts['ppt/vbaProject.bin'] = 'macro';
        $parts['ppt/_rels/presentation.xml.rels'] = str_replace('</Relationships>', '<Relationship Id="m" Type="http://schemas.microsoft.com/office/2006/relationships/vbaProject" Target="vbaProject.bin"/></Relationships>', $parts['ppt/_rels/presentation.xml.rels']);
        $parts['[Content_Types].xml'] = str_replace('presentationml.presentation.main+xml', 'ms-powerpoint.template.macroEnabled.main+xml', $parts['[Content_Types].xml']);
        $parts['ppt/theme/theme1.xml'] = str_replace('name="Quoin"', 'name="School"', $parts['ppt/theme/theme1.xml']);
        $layout = $parts['ppt/slideLayouts/slideLayout1.xml'];
        $rels = $parts['ppt/slideLayouts/_rels/slideLayout1.xml.rels'];
        $parts['ppt/slideLayouts/slideLayout3.xml'] = str_replace([' type="blank"', '"Blank"'], ['', '"Empty"'], $parts['ppt/slideLayouts/slideLayout2.xml']);
        $parts['ppt/slideLayouts/slideLayout2.xml'] = str_replace([' type="titleOnly"', '"Title Only"'], ['', '"Title Only "'], $layout);
        $parts['ppt/slideLayouts/slideLayout1.xml'] = str_replace(['type="titleOnly"', '"Title Only"', 'type="title"/>'], ['type="title"', '"Title Slide"', 'type="ctrTitle"/>'], $layout);
        $parts['ppt/slideLayouts/_rels/slideLayout3.xml.rels'] = $rels;
        $parts['[Content_Types].xml'] = str_replace('</Types>', '<Override PartName="/ppt/slideLayouts/slideLayout3.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideLayout+xml"/></Types>', $parts['[Content_Types].xml']);
        $master = 'ppt/slideMasters/slideMaster1.xml';
        $parts[$master] = str_replace('</p:sldLayoutIdLst>', '<p:sldLayoutId id="2147483651" r:id="rId9"/></p:sldLayoutIdLst>', $parts[$master]);
        $relations = 'ppt/slideMasters/_rels/slideMaster1.xml.rels';
        $new = '<Relationship Id="rId9" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideLayout" Target="../slideLayouts/slideLayout3.xml"/>';
        if ($logo) {
            $parts['ppt/media/logo.png'] = 'logo';
            $new .= '<Relationship Id="rId8" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="/ppt/media/logo.png"/>';
        }
        $parts[$relations] = str_replace('</Relationships>', $new . '</Relationships>', $parts[$relations]);
        if ($kind === 'thmx') {
            $moved = [];
            foreach ($parts as $name => $bytes) {
                $moved[(string) preg_replace('~^ppt/~', 'theme/', $name)] = str_replace('"/ppt/', '"/theme/', $bytes);
            }
            $parts = $moved;
            $parts['_rels/.rels'] = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="theme/theme/themeManager.xml"/></Relationships>';
        }
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($parts as $name => $bytes) {
            $zip->addFromString($name, $bytes);
        }
        $zip->close();

        return $path;
    }

    /** @return list<string> */
    private static function texts(string $xml): array
    {
        preg_match_all('~<a:t>([^<]*)</a:t>~', $xml, $m);

        return $m[1];
    }
}
