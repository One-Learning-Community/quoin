<?php

declare(strict_types=1);

namespace Quoin\Tests\Visual;

use Quoin\Document;
use Quoin\Tests\Support\{ImageDiff, RsvgConvert};
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

/**
 * The SVG of each page against the same page of the PDF. The two rasterizers round glyphs and edges to pixels in their
 * own ways, so both draw at four times the size compared. Moving the PDF page by half a point gives the measure: the SVG
 * must differ by well under what that does.
 */
#[RequiresPhpExtension('gd')]
final class SvgMatchesPdfTest extends TestCase
{
    private const int DPI = 288;
    private const int SCALE = 4;
    /** The most of the moved page's difference allowed: dense text differs more than a sparse page either way. */
    private const float TOLERANCE = 0.3;
    /** Enlarges a 40-pixel image, which one rasterizer smooths and the other doesn't. SvgPageWriterTest covers where images go. */
    private const array SKIPPED = ['image-fit'];
    /** Enough of a long fixture to compare: its later pages repeat what the first ones have. */
    private const int PAGES = 2;

    private string $dir;

    /** @return iterable<string, array{string}> */
    public static function fixtures(): iterable
    {
        foreach (SnapshotTest::fixtures() as $name => $arguments) {
            if (!in_array($name, self::SKIPPED, true)) {
                yield $name => [__DIR__ . "/fixtures/$arguments[0].php"];
            }
        }
        yield 'embedded SVGs' => [__DIR__ . '/svg/chart.php'];
    }

    protected function setUp(): void
    {
        exec('command -v pdftocairo 2>/dev/null', $out, $code);
        if ($code !== 0) {
            self::markTestSkipped('pdftocairo (poppler) is not installed.');
        }
        $this->dir = sys_get_temp_dir() . '/quoin-svg-pdf-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        if (isset($this->dir)) {
            array_map('unlink', glob($this->dir . '/*') ?: []);
            rmdir($this->dir);
        }
    }

    #[DataProvider('fixtures')]
    public function test_each_page_looks_like_the_pdf(string $file): void
    {
        $rsvg = RsvgConvert::require();
        $document = require $file;
        self::assertInstanceOf(Document::class, $document);
        file_put_contents("$this->dir/doc.pdf", $document->toPdf()->bytes());
        foreach ($document->toSvg() as $i => $svg) {
            if ($i === self::PAGES) {
                break;
            }
            $n = $i + 1;
            $svg->save("$this->dir/page.svg");
            $this->shell(sprintf('pdftocairo -png -r %d -f %d -l %d -singlefile %s %s', self::DPI, $n, $n, escapeshellarg("$this->dir/doc.pdf"), escapeshellarg("$this->dir/pdf")));
            $pdf = self::load("$this->dir/pdf.png");
            $this->shell(sprintf('%s --unlimited -w %d -h %d -o %s %s', escapeshellarg($rsvg), imagesx($pdf), imagesy($pdf), escapeshellarg("$this->dir/svg.png"), escapeshellarg("$this->dir/page.svg")));

            $expected = self::reduced($pdf);
            $difference = ImageDiff::compare($expected, self::reduced(self::load("$this->dir/svg.png")));
            $moved = ImageDiff::compare($expected, self::reduced(self::moved($pdf)));
            $what = sprintf('%s, page %d: %.3f%% of pixels differ, and %.3f%% when moved by half a point', basename($file, '.php'), $n, 100 * $difference, 100 * $moved);
            self::assertLessThan(self::TOLERANCE * $moved, $difference, $what);
        }
    }

    private function shell(string $command): void
    {
        exec($command . ' 2>&1', $out, $code);
        self::assertSame(0, $code, implode("\n", $out));
    }

    private static function load(string $file): \GdImage
    {
        $image = imagecreatefrompng($file);
        self::assertInstanceOf(\GdImage::class, $image);
        imagepalettetotruecolor($image);

        return $image;
    }

    private static function moved(\GdImage $image): \GdImage
    {
        $by = intdiv(self::DPI, 144);
        $moved = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($moved, 0, 0, 0xFFFFFF);
        imagecopy($moved, $image, $by, 0, 0, 0, imagesx($image) - $by, imagesy($image));

        return $moved;
    }

    private static function reduced(\GdImage $image): string
    {
        [$w, $h] = [max(1, intdiv(imagesx($image), self::SCALE)), max(1, intdiv(imagesy($image), self::SCALE))];
        $small = imagecreatetruecolor($w, $h);
        imagecopyresampled($small, $image, 0, 0, 0, 0, $w, $h, $w * self::SCALE, $h * self::SCALE);
        ob_start();
        imagepng($small, null, 1);

        return (string) ob_get_clean();
    }
}
