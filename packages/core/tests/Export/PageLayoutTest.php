<?php

declare(strict_types=1);

namespace Quoin\Tests\Export;

use Quoin\{Document, OverflowMode, Page, PageBreak, Text};
use Quoin\Backend\DefaultBackend;
use Quoin\Exception\UnsupportedFeature;
use Quoin\Export\{ExportOptions, PageLayout};
use PHPUnit\Framework\TestCase;

final class PageLayoutTest extends TestCase
{
    public function test_it_lays_out_every_page(): void
    {
        $doc = Document::make(Page::a5()->body(Text::make('One'), PageBreak::make(), Text::make('Two')));
        $layout = PageLayout::of($doc, new ExportOptions(), DefaultBackend::make(), OverflowMode::Throw, 'svg');
        self::assertCount(2, $layout->pages);
        self::assertCount(1, $layout->results);
    }

    public function test_strict_missing_glyphs_name_the_format(): void
    {
        $doc = Document::make(Page::a5()->body(Text::make('中')));
        $this->expectException(UnsupportedFeature::class);
        $this->expectExceptionMessageMatches('/svg.*characters no font has/s');
        PageLayout::of($doc, new ExportOptions(strict: true), DefaultBackend::make(), OverflowMode::Throw, 'svg');
    }

    public function test_missing_glyphs_are_reported_for_svg_too(): void
    {
        $notes = [];
        $options = new ExportOptions(onWarning: function (string $m) use (&$notes): void {
            $notes[] = $m;
        });
        PageLayout::of(Document::make(Page::a5()->body(Text::make('中'))), $options, DefaultBackend::make(), OverflowMode::Throw, 'svg');
        self::assertCount(1, $notes);
        self::assertStringContainsString('中', $notes[0]);
    }
}
