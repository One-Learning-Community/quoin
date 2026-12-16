<?php

declare(strict_types=1);

namespace Quoin\Tests\Node;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Quoin\{Equation, Image, QrCode, Span, Svg};
use Quoin\Support\AltText;

/** The one alt-text rule: null is unset, '' is decorative, anything else is the description. */
final class AltTextTest extends TestCase
{
    private const string SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>';

    /** @return array<string, array{\Closure(): (Image|Svg|QrCode|Equation|Span)}> */
    public static function nodes(): array
    {
        return [
            'image' => [static fn () => Image::bytes((string) file_get_contents(__DIR__ . '/../fixtures/images/fill.jpg'))],
            'svg' => [static fn () => Svg::fromString(self::SVG)],
            'qr code' => [static fn () => QrCode::make('https://example.com')],
            'equation' => [static fn () => Equation::of('x')],
            'span' => [static fn () => Span::math('x')],
        ];
    }

    #[DataProvider('nodes')]
    public function test_never_set_is_null_and_not_decorative(\Closure $make): void
    {
        $n = $make();
        self::assertNull($n->altText());
        self::assertFalse($n->isDecorative());
    }

    #[DataProvider('nodes')]
    public function test_blank_marks_decorative(\Closure $make): void
    {
        $n = $make()->alt("  \n ");
        self::assertSame('', $n->altText());
        self::assertTrue($n->isDecorative());
        self::assertSame('', AltText::spoken($n));
    }

    #[DataProvider('nodes')]
    public function test_null_resets(\Closure $make): void
    {
        $n = $make()->alt('x')->alt(null);
        self::assertNull($n->altText());
        self::assertFalse($n->isDecorative());
    }

    #[DataProvider('nodes')]
    public function test_text_is_normalized(\Closure $make): void
    {
        $n = $make()->alt(" a \n b ");
        self::assertSame('a b', $n->altText());
        self::assertSame('a b', AltText::spoken($n));
    }

    public function test_svg_alt_text_does_not_read_the_title(): void
    {
        $svg = Svg::fromString('<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><title>Chart</title><rect width="10" height="10"/></svg>');
        self::assertNull($svg->altText());
        self::assertSame('Chart', AltText::spoken($svg));
        self::assertSame('', AltText::spoken($svg->alt('')));
    }

    public function test_qr_default_spoken_text(): void
    {
        self::assertSame('QR code: https://example.com', AltText::spoken(QrCode::make('https://example.com')));
    }

    public function test_equation_default_spoken_text_is_its_linear_text(): void
    {
        self::assertSame('x', AltText::spoken(Equation::of('x')));
        self::assertSame('x', AltText::spoken(Span::math('x')));
    }

    public function test_alt_on_a_text_span_still_throws(): void
    {
        $this->expectException(\Quoin\Exception\InvalidArgument::class);
        Span::text('x')->alt('y');
    }
}
