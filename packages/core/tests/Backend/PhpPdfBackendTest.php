<?php

declare(strict_types=1);

namespace Quoin\Tests\Backend;

use Quoin\{Document, Page, Text};
use Quoin\Backend\PhpPdf\{FontCacheFormat, PhpPdfBackend};
use Quoin\Export\PdfOptions;
use PHPUnit\Framework\TestCase;

final class PhpPdfBackendTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/quoin-test-cache-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
    }

    public function test_cache_dir_stays_the_first_argument(): void
    {
        $doc = Document::make(Page::a4()->body(Text::make('Hello')));
        foreach ([new PhpPdfBackend($this->dir), new PhpPdfBackend(false, FontCacheFormat::Php)] as $backend) {
            self::assertStringStartsWith('%PDF', $doc->toPdf(new PdfOptions(backend: $backend))->bytes());
        }
    }
}
