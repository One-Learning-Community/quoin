<?php

declare(strict_types=1);

namespace Quoin\Pptx\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Quoin\{Column, Document, Image, ListItem, ListNode, Page, PdfPage, Row, Span, Table, Text};
use Quoin\Exception\UnsupportedFeature;
use Quoin\Export\{ExportOptions, FidelityLevel};
use Quoin\Pptx\PptxExporter;

use function Quoin\{in, pt};

/** The table of differences in the guide's PowerPoint page: each is reported once, and strict mode throws on what's left out. */
final class FidelityTableTest extends TestCase
{
    private const string PNG = __DIR__ . '/../../../art/quoin-mark-256.png';

    /** @return iterable<string, array{\Closure(): Document, FidelityLevel, string, string}> */
    public static function rows(): iterable
    {
        $on = static fn (mixed ...$body): Document => Document::make(Page::size(in(10), in(6))->margin(in(1))->body(...$body));
        $pdf = static fn (): string => Document::make(Page::size(in(10), in(6))->body('t'))->toPdf()->bytes();
        $about = FidelityLevel::Approximated;
        $lost = FidelityLevel::Dropped;
        yield 'overflow' => [static fn () => $on(Text::make(str_repeat('word ', 2000))->size(pt(14))), $about, 'content taller than its slide', 'document'];
        yield 'page sizes' => [static fn () => Document::make(Page::a4()->body('a'), Page::a5()->body('b')), $about, 'page size different from the first', 'slide 2'];
        yield 'huge page' => [static fn () => Document::make(Page::size(in(60), in(5))->body('a')), $about, 'slide size outside', 'document'];
        yield 'font weight' => [static fn () => $on(Text::make('a')->weight(500)), $about, 'font weight 500', 'page > body > text[0]'];
        yield 'badge in a line' => [static fn () => $on(Text::spans(Span::text('a '), Span::badge('b'))), $about, 'badge in a line', 'page > body > text[0]'];
        yield 'list with boxes' => [static fn () => $on(ListNode::unordered(ListItem::make(Column::make('a')->background('#eeeeee')->padding(pt(4))))), $about, 'list holding more than text', 'page > body > list[0]'];
        yield 'boxes in a cell' => [static fn () => $on(Table::make()->row(Row::make('a', 'b'))), $about, 'boxes or columns in a table cell', 'page > body > table[0] > tr[0] > td[0]'];
        yield 'embedded page' => [static fn () => $on(PdfPage::bytes($pdf())), $lost, 'embedded PDF page', 'page > body > pdf-page[0]'];
        yield 'template' => [static fn () => Document::make(Page::template(PdfPage::bytes($pdf()))->body('x')), $lost, 'embedded PDF page', 'page > template'];
    }

    /** @param \Closure(): Document $build */
    #[DataProvider('rows')]
    public function testIsReportedOnceAndStrictModeThrowsOnWhatIsLeftOut(\Closure $build, FidelityLevel $level, string $feature, string $path): void
    {
        $notes = [];
        $build()->export(new PptxExporter(), new ExportOptions(onWarning: static function (string $m) use (&$notes): void {
            $notes[] = $m;
        }));
        self::assertCount(1, $notes, implode("\n", $notes));
        self::assertStringStartsWith('pptx: ' . ($level === FidelityLevel::Dropped ? 'dropped ' : 'approximated ') . $feature, $notes[0]);
        self::assertStringEndsWith(" at $path", $notes[0]);

        if ($level === FidelityLevel::Dropped) {
            $this->expectException(UnsupportedFeature::class);
        }
        $build()->export(new PptxExporter(), new ExportOptions(strict: true));
    }

    public function testAPictureInATableCellIsLeftOut(): void
    {
        $this->expectException(UnsupportedFeature::class);
        $this->expectExceptionMessage('in a table cell');
        Document::make(Page::a4()->body(Table::make()->row(Image::file(self::PNG)->width(in(1)))))->export(new PptxExporter(), new ExportOptions(strict: true));
    }
}
