<?php

declare(strict_types=1);

namespace Quoin\Tests\Backend;

use Quoin\{Document, Page, Text};
use Quoin\Backend\ImageFormat;
use Quoin\Backend\PhpPdf\{FontCacheFormat, PhpPdfBackend};
use Quoin\Export\PdfOptions;
use Quoin\Tests\Support\TestImages;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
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

    public function test_image_bytes_are_the_original(): void
    {
        $backend = (new PhpPdfBackend(false))->keepImageBytes();
        $file = __DIR__ . '/../fixtures/images/trail.jpg';
        $jpeg = (string) file_get_contents($file);
        self::assertSame($jpeg, $backend->imageBytes($backend->loadImageBytes($jpeg)));
        self::assertSame($jpeg, $backend->imageBytes($backend->loadImageFile($file)));
    }

    #[RequiresPhpExtension('gd')]
    public function test_image_bytes_of_a_converted_format_are_the_original(): void
    {
        $backend = (new PhpPdfBackend(false))->keepImageBytes();
        $webp = TestImages::webp(4, 4);
        self::assertSame($webp, $backend->imageBytes($backend->loadImageBytes($webp)));
    }

    public function test_image_bytes_are_kept_only_when_asked_for(): void
    {
        $backend = new PhpPdfBackend(false);
        $image = $backend->loadImageBytes((string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true));
        $this->expectException(\LogicException::class);
        $backend->imageBytes($image);
    }

    /** A browser would play them, and the PDF shows one frame. */
    #[RequiresPhpExtension('gd')]
    public function test_image_bytes_of_an_animated_format_are_one_still_frame(): void
    {
        $backend = (new PhpPdfBackend(false))->keepImageBytes();
        self::assertStringStartsWith("\x89PNG", $backend->imageBytes($backend->loadImageBytes(TestImages::gif(4, 4))));
        self::assertTrue(ImageFormat::mayAnimate((string) file_get_contents(__DIR__ . '/../fixtures/images/anim.webp'), 'image/webp'));
        self::assertFalse(ImageFormat::mayAnimate((string) file_get_contents(__DIR__ . '/../fixtures/images/vp8x.webp'), 'image/webp'));
    }
}
