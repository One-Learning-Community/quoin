<?php

declare(strict_types=1);

namespace Quoin\Pptx\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Quoin\Pptx\PptxExporter;
use Quoin\Pptx\Tests\Support\Documents;

/**
 * The slides of a few documents, canonicalized, against approved copies in tests/golden.
 * Refresh after an intended change: UPDATE_PPTX_GOLDEN=1 vendor/bin/phpunit --filter GoldenSlidesTest
 */
final class GoldenSlidesTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function documents(): iterable
    {
        foreach (Documents::all() as $name => $file) {
            if (in_array($name, ['fixtures-borders-radius-background', 'fixtures-equations', 'fixtures-table-rowspan', 'examples-invoice', 'examples-report'], true)) {
                yield $name => $file;
            }
        }
    }

    #[DataProvider('documents')]
    public function testSlidesMatchTheApprovedCopies(string $file): void
    {
        $dir = __DIR__ . '/golden/' . $this->dataName();
        $path = (string) tempnam(sys_get_temp_dir(), 'pptx');
        file_put_contents($path, Documents::load($file)->export(new PptxExporter())->bytes());
        $zip = new \ZipArchive();
        $zip->open($path);
        $slides = [];
        for ($i = 1; ($xml = $zip->getFromName("ppt/slides/slide$i.xml")) !== false; $i++) {
            $dom = new \DOMDocument();
            self::assertTrue($dom->loadXML($xml));
            $slides["slide$i.xml"] = (string) $dom->C14N();
        }
        $zip->close();
        unlink($path);

        if (getenv('UPDATE_PPTX_GOLDEN') === '1') {
            array_map('unlink', glob("$dir/*") ?: []);
            @mkdir($dir, 0o777, true);
            foreach ($slides as $name => $xml) {
                file_put_contents("$dir/$name", $xml);
            }
        }
        self::assertCount(count($slides), glob("$dir/*") ?: [], 'slides added or removed; run with UPDATE_PPTX_GOLDEN=1 and review');
        foreach ($slides as $name => $xml) {
            self::assertSame((string) file_get_contents("$dir/$name"), $xml, $name);
        }
    }
}
