<?php

declare(strict_types=1);

namespace Quoin\Tests\Backend;

use Phactorial\Font\Font;
use Phactorial\Math;
use Quoin\Backend\PhpPdf\{PhpPdfBackend, PhpPdfFont};
use Quoin\Exception\InvalidArgument;
use PHPUnit\Framework\TestCase;

final class GlyphOutlinesTest extends TestCase
{
    private const string INTER = __DIR__ . '/../../resources/fonts/Inter/Inter-Regular.ttf';
    private const string FIRA = __DIR__ . '/../fixtures/FiraMath-Regular.otf';

    private static function font(string $path): PhpPdfFont
    {
        $font = (new PhpPdfBackend(false))->loadFont($path);
        self::assertInstanceOf(PhpPdfFont::class, $font);
        return $font;
    }

    private static function gid(PhpPdfFont $font, string $char): int
    {
        return $font->glyphRun($char, 10)[0]['gid'];
    }

    public function test_outlines_match_phactorials_for_a_truetype_math_font(): void
    {
        $font = self::font(Math::stixTwoMathPath());
        $expected = Font::fromFile(Math::stixTwoMathPath());
        $different = [];
        for ($gid = 0, $n = $font->pdfFont()->ttf()->numGlyphs(); $gid < $n; $gid += 10) { // every one would take 60 MB
            if ($font->outline($gid) !== $expected->outlinePath($gid)) {
                $different[] = $gid;
            }
        }
        self::assertSame([], $different);
    }

    public function test_a_composite_glyph_has_all_its_parts(): void
    {
        $font = self::font(self::INTER);
        self::assertGreaterThan(
            substr_count($font->outline(self::gid($font, 'e')), 'M'),
            substr_count($font->outline(self::gid($font, 'é')), 'M'),
        );
    }

    public function test_a_space_has_no_outline(): void
    {
        $font = self::font(self::INTER);
        self::assertSame('', $font->outline(self::gid($font, ' ')));
    }

    public function test_a_cff_math_font_is_read(): void
    {
        $font = self::font(self::FIRA);
        self::assertStringContainsString('C', $font->outline(self::gid($font, 'O')));
    }

    /** Characters are placed by the glyph's own points instead of an offset; few fonts do it, so the font is made here. */
    public function test_a_component_can_be_placed_by_matching_points(): void
    {
        $data = (string) file_get_contents(self::INTER);
        $font = self::font(self::INTER);
        $ttf = $font->pdfFont()->ttf();
        $glyf = $ttf->tableInfo('glyf');
        $loca = $ttf->tableInfo('loca');
        self::assertNotNull($glyf);
        self::assertNotNull($loca);
        $at = static fn (int $gid): int => $glyf['offset'] + (int) (unpack('N', $data, $loca['offset'] + 4 * $gid) ?: [])[1];
        $i = self::gid($font, 'l');
        // "B" becomes two copies of "l": the second one's point 0 sits on the first one's point 2.
        $composite = pack('n5', 0xFFFF, 0, 0, 0, 0) . pack('n2', 0x0002 | 0x0020, $i) . "\0\0" . pack('n2', 0, $i) . "\2\0";
        $data = substr_replace($data, str_pad($composite, 30, "\0"), $at(self::gid($font, 'B')), 30);
        $file = sys_get_temp_dir() . '/quoin-matched-' . bin2hex(random_bytes(4)) . '.ttf';
        file_put_contents($file, $data);
        try {
            $made = self::font($file);
            $points = static fn (string $d): array => preg_match_all('/[ML](-?[\d.]+) (-?[\d.]+)/', $d, $m, PREG_SET_ORDER) > 0 ? array_map(static fn (array $p): array => [(float) $p[1], (float) $p[2]], $m) : [];
            $l = $points($made->outline($i));
            $both = $points($made->outline(self::gid($font, 'B')));
            self::assertCount(2 * count($l), $both);
            self::assertSame($l, array_slice($both, 0, count($l)));
            self::assertSame($l[2], $both[count($l)]);
        } finally {
            unlink($file);
        }
    }

    public function test_an_ordinary_cff_font_is_refused_by_name(): void
    {
        $data = (string) file_get_contents(self::FIRA);
        $tag = strpos($data, 'MATH');
        self::assertIsInt($tag);
        $file = sys_get_temp_dir() . '/quoin-plain-' . bin2hex(random_bytes(4)) . '.otf';
        file_put_contents($file, substr_replace($data, 'XXXX', $tag, 4));
        try {
            $font = self::font($file);
            $gid = self::gid($font, 'O');
            $this->expectException(InvalidArgument::class);
            $this->expectExceptionMessageMatches('/' . preg_quote(basename($file), '/') . '.*TrueType/');
            $font->outline($gid);
        } finally {
            unlink($file);
        }
    }
}
