<?php

declare(strict_types=1);

namespace Quoin\Tests\Feature;

use Quoin\Document;
use Quoin\Export\PdfOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The PDF bytes of the visual fixtures and example documents, as sha256 hashes: a change detector, not a promise (see "Golden files" in
 * CONTRIBUTING.md). Refresh after an intended change: UPDATE_GOLDEN=1 vendor/bin/phpunit --filter GoldenBytesTest
 */
final class GoldenBytesTest extends TestCase
{
    private const string GOLDEN = __DIR__ . '/golden/pdf.json';

    /** @var list<string> */
    private const array EXAMPLES = ['invoice', 'transcript', 'report'];

    /** @return iterable<string, array{string}> */
    public static function cases(): iterable
    {
        $files = glob(__DIR__ . '/../Visual/fixtures/*.php') ?: [];
        sort($files);
        foreach ($files as $file) {
            $name = 'fixture:' . basename($file, '.php');
            yield $name => [$name];
        }
        foreach (self::EXAMPLES as $example) {
            yield "example:$example" => ["example:$example"];
        }
    }

    #[DataProvider('cases')]
    public function test_pdf_bytes_match_the_golden(string $name): void
    {
        $hash = hash('sha256', $this->bytesFor($name));
        $golden = self::golden();
        if (getenv('UPDATE_GOLDEN') === '1' && ($golden[$name] ?? null) !== $hash) {
            self::recordGolden($name, $hash);
            $golden[$name] = $hash;
        }
        self::assertArrayHasKey($name, $golden, "No golden hash for $name; record it with UPDATE_GOLDEN=1");
        self::assertSame($golden[$name], $hash, "PDF bytes for $name changed; if that was intended, refresh with UPDATE_GOLDEN=1 (see CONTRIBUTING.md)");
    }

    private function bytesFor(string $name): string
    {
        [$kind, $id] = explode(':', $name, 2);
        if ($kind === 'fixture') {
            $document = require __DIR__ . "/../Visual/fixtures/$id.php";
            self::assertInstanceOf(Document::class, $document);

            return $this->pdfBytes($document->createdAt(new \DateTimeImmutable('2026-01-01T00:00:00Z')));
        }

        $document = require dirname(__DIR__, 4) . "/examples/core/documents/$id.php";
        self::assertInstanceOf(Document::class, $document);

        return $this->pdfBytes($document);
    }

    /** Bookmarks stay off, as they were when these hashes started; BookmarksTest covers the outline. */
    private function pdfBytes(Document $d): string
    {
        return $d->toPdf(new PdfOptions(bookmarks: false))->bytes();
    }

    public function test_golden_keys_match_the_cases_exactly(): void
    {
        $names = array_keys(iterator_to_array(self::cases()));
        sort($names);
        $keys = array_keys(self::golden());
        sort($keys);
        self::assertSame($names, $keys, 'Golden file keys must equal the test cases exactly');
    }

    /** @return array<string, string> */
    private static function golden(): array
    {
        if (!is_file(self::GOLDEN)) {
            return [];
        }
        /** @var array<string, string> $golden */
        $golden = json_decode((string) file_get_contents(self::GOLDEN), true, flags: JSON_THROW_ON_ERROR);

        return $golden;
    }

    private static function recordGolden(string $name, string $hash): void
    {
        $golden = self::golden();
        $golden[$name] = $hash;
        ksort($golden);
        file_put_contents(self::GOLDEN, json_encode($golden, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
    }
}
