<?php

declare(strict_types=1);

namespace Quoin\Tests\Export;

use Quoin\{Document, Image, OverflowMode, Page, PageBreak, PdfPage, Text};
use Quoin\Exception\{InvalidArgument, LayoutOverflow, UnsupportedFeature};
use Quoin\Export\{ExportOptions, FidelityLevel, FidelityReport, PdfOptions, SvgOptions};
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function Quoin\{mm, pt};

final class SvgExporterTest extends TestCase
{
    private static function twoPages(): Document
    {
        return Document::make(Page::a5()->body(Text::make('One'), PageBreak::make(), Text::make('Two')))->createdAt(new \DateTimeImmutable('2026-01-01T00:00:00Z'));
    }

    public function test_one_output_per_page(): void
    {
        $svgs = self::twoPages()->toSvg();
        self::assertCount(2, $svgs);
        self::assertSame($svgs->all(), iterator_to_array($svgs));
        self::assertSame($svgs->all()[1], $svgs->page(2));
        self::assertNotSame($svgs->page(1)->bytes(), $svgs->page(2)->bytes());
        self::assertCount(1, $svgs->pages());
        foreach ($svgs as $svg) {
            self::assertSame('image/svg+xml', $svg->mime());
            self::assertSame('svg', $svg->extension());
            self::assertTrue((new \DOMDocument())->loadXML($svg->bytes()));
        }
    }

    public function test_page_out_of_range(): void
    {
        $svgs = self::twoPages()->toSvg();
        foreach ([0, 3] as $number) {
            try {
                $svgs->page($number);
                self::fail("page($number) should throw");
            } catch (InvalidArgument $e) {
                self::assertStringContainsString('2 pages', $e->getMessage());
            }
        }
    }

    public function test_title_is_escaped_in_the_label(): void
    {
        $label = static function (Document $doc): string {
            $dom = new \DOMDocument();
            $dom->loadXML($doc->toSvg()->page(2)->bytes());
            return (string) $dom->documentElement?->getAttribute('aria-label');
        };
        self::assertSame('A < B & "C", page 2 of 2', $label(self::twoPages()->title('A < B & "C"')));
        self::assertSame('Page 2 of 2', $label(self::twoPages()));
        self::assertStringStartsWith('A', $label(self::twoPages()->title("A\x01B")));
    }

    /** @return iterable<string, array{Document, non-empty-string}> */
    public static function placed(): iterable
    {
        $pdf = PdfPage::bytes(self::twoPages()->toPdf()->bytes());
        yield 'template' => [Document::make(Page::template($pdf)->body(Text::make('Name'))), 'page'];
        yield 'template on the second page' => [Document::make(Page::a5()->body(Text::make('x')), Page::template($pdf)->body(Text::make('Name'))), 'page[1]'];
        yield 'node' => [Document::make(Page::a5()->body($pdf->width(mm(40)))), 'page'];
    }

    /** @param non-empty-string $path */
    #[DataProvider('placed')]
    public function test_a_placed_pdf_page_is_left_out_with_a_note(Document $doc, string $path): void
    {
        $reports = [];
        $doc->toSvg(new SvgOptions(onWarning: function (string $m, ?FidelityReport $r = null) use (&$reports): void {
            $reports[] = $r;
        }));
        self::assertCount(1, $reports);
        self::assertInstanceOf(FidelityReport::class, $reports[0]);
        self::assertSame(FidelityLevel::Dropped, $reports[0]->level);
        self::assertSame('svg', $reports[0]->format);
        self::assertStringStartsWith($path, $reports[0]->path);

        $this->expectException(UnsupportedFeature::class);
        $doc->toSvg(new SvgOptions(strict: true));
    }

    public function test_a_placed_pdf_page_gives_no_note_in_a_pdf(): void
    {
        $doc = Document::make(Page::template(PdfPage::bytes(self::twoPages()->toPdf()->bytes()))->body(Text::make('Name')));
        $doc->toPdf(new PdfOptions(strict: true, onWarning: static fn (string $m) => self::fail($m)));
        self::addToAssertionCount(1);
    }

    public function test_pdf_and_svg_exports_do_not_affect_each_other(): void
    {
        $bytes = static fn (Document $d): array => array_map(static fn ($o): string => $o->bytes(), $d->toSvg()->all());
        $doc = self::twoPages();
        $pdf = $doc->toPdf()->bytes();
        $svg = $bytes($doc);
        self::assertSame($pdf, $doc->toPdf()->bytes());
        self::assertSame($svg, $bytes($doc));
        self::assertSame($svg, $bytes(self::twoPages()));
    }

    public function test_the_overflow_mode_applies(): void
    {
        $doc = Document::make(Page::a5()->body(Image::bytes((string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true))->width(mm(10))->height(mm(5000))));
        self::assertCount(1, $doc->toSvg(new SvgOptions(overflow: OverflowMode::Clip)));
        $this->expectException(LayoutOverflow::class);
        $doc->toSvg();
    }

    public function test_options_from_plain_ones(): void
    {
        $o = new SvgOptions(overflow: OverflowMode::Clip);
        self::assertSame($o, SvgOptions::from($o));
        self::assertSame(OverflowMode::Throw, SvgOptions::from(new ExportOptions(strict: true))->overflow());
        self::assertTrue(SvgOptions::from(new ExportOptions(strict: true))->strict());
    }

    public function test_the_garbage_collector_setting_survives(): void
    {
        gc_disable();
        try {
            self::twoPages()->toSvg();
            self::assertFalse(gc_enabled());
        } finally {
            gc_enable();
        }
        self::twoPages()->toSvg();
        self::assertTrue(gc_enabled());
    }
}
