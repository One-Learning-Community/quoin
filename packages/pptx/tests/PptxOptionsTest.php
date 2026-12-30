<?php

declare(strict_types=1);

namespace Quoin\Pptx\Tests;

use PHPUnit\Framework\TestCase;
use Quoin\Exception\InvalidValue;
use Quoin\{Document, Page};
use Quoin\Export\ExportOptions;
use Quoin\Pptx\{PptxExporter, PptxOptions};

final class PptxOptionsTest extends TestCase
{
    public function testPlainOptionsAreCarriedOver(): void
    {
        $warn = static function (): void {
        };
        $options = PptxOptions::from(new ExportOptions(onWarning: $warn, strict: true));

        self::assertSame($warn, $options->onWarning());
        self::assertTrue($options->strict());
        self::assertNull($options->rsvgConvert());
    }

    public function testItsOwnOptionsAreKept(): void
    {
        $options = new PptxOptions(rsvgConvert: '/usr/bin/rsvg-convert');

        self::assertSame($options, PptxOptions::from($options));
        self::assertSame('/usr/bin/rsvg-convert', $options->rsvgConvert());
        self::assertInstanceOf(PptxOptions::class, (new PptxExporter())->defaultOptions());
    }

    public function testAWrongConverterPathThrows(): void
    {
        $this->expectException(InvalidValue::class);
        Document::make(Page::a4()->body('x'))->export(new PptxExporter(), new PptxOptions(rsvgConvert: '/nowhere/rsvg-convert'));
    }
}
