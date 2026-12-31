<?php

declare(strict_types=1);

namespace Quoin\Tests\Vector;

use Quoin\{Document, Page, Svg};
use Quoin\Backend\PhpPdf\PhpPdfBackend;
use Quoin\Export\SvgOptions;
use Quoin\Style\Style;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function Quoin\pt;

/** SVGs drawn into a page's SVG follow the PDF's SVG renderer, also where that differs from a browser. */
final class EmbeddedSvgTest extends TestCase
{
    private static function draw(string $inner, string $root = 'viewBox="0 0 100 100"', ?Style $style = null): string
    {
        $svg = Svg::fromString("<svg xmlns=\"http://www.w3.org/2000/svg\" xmlns:xlink=\"http://www.w3.org/1999/xlink\" $root>$inner</svg>")->width(pt(100))->height(pt(100));
        $page = Page::size(pt(100), pt(100))->margin(pt(0))->body($style === null ? $svg : $svg->apply($style));
        $out = Document::make($page)->toSvg(new SvgOptions(cacheDir: false))->page(1)->bytes();
        self::assertNotFalse(simplexml_load_string($out), 'not well-formed');
        self::assertSame(1, preg_match('~<g clip-path="[^"]+">(.*)</g></svg>$~s', $out, $m));
        return $m[1] ?? '';
    }

    public function test_text_becomes_outlines_in_the_resolved_font(): void
    {
        $out = self::draw('<text x="10" y="20" font-size="10" fill="#123456">a b</text>');
        self::assertStringNotContainsString('<text', $out);
        self::assertSame(2, substr_count($out, '<use'));
        self::assertStringContainsString('fill="#123456"', $out);
        self::assertStringContainsString(' 10 20)"', $out);
    }

    public function test_anchor_middle_centers_the_run(): void
    {
        $width = (new PhpPdfBackend(false))->loadFont(__DIR__ . '/../../resources/fonts/Inter/Inter-Bold.ttf')->advance('Total', 10);
        $out = self::draw('<g style="font-weight:600;text-anchor:middle"><text x="50" y="20" font-size="10">Total</text></g>');
        self::assertSame(1, preg_match('~matrix\(\S+ 0 0 \S+ (\S+) 20\)~', $out, $m));
        self::assertEqualsWithDelta(50 - $width / 2, (float) ($m[1] ?? 0), 0.001);
    }

    public function test_text_with_markup_characters_stays_well_formed(): void
    {
        self::assertSame(5, substr_count(self::draw('<text y="20">R&amp;D &lt;5</text>'), '<use'));
    }

    /** @return iterable<string, array{string}> */
    public static function skipped(): iterable
    {
        yield 'clip path' => ['<clipPath id="c"><rect width="5" height="5"/></clipPath>'];
        yield 'foreign object' => ['<foreignObject><rect width="5" height="5"/></foreignObject>'];
        yield 'nested svg' => ['<svg><rect width="5" height="5"/></svg>'];
        yield 'link' => ['<a href="https://example.org"><rect width="5" height="5"/></a>'];
        yield 'image' => ['<image href="https://example.org/a.png" width="5" height="5"/>'];
        yield 'definitions' => ['<defs><rect width="5" height="5"/></defs>'];
        yield 'text in a tspan' => ['<text><tspan>x</tspan></text>'];
        yield 'an unresolved use' => ['<use href="#nothing"/>'];
        yield 'text with no fill' => ['<text y="20" fill="none">x</text>'];
    }

    #[DataProvider('skipped')]
    public function test_what_the_pdf_skips_is_left_out(string $inner): void
    {
        self::assertDoesNotMatchRegularExpression('~<(rect|use|image|a|svg|path)\b~', self::draw($inner));
    }

    public function test_animation_hiding_and_clipping_are_ignored_as_in_the_pdf(): void
    {
        $out = self::draw('<rect width="5" height="5" display="none" clip-path="url(#x)" onclick="a()"><animate attributeName="x" to="50"/></rect>');
        self::assertStringContainsString('<rect x="0" y="0" width="5" height="5" fill="#000000"/>', $out);
        self::assertStringNotContainsString('animate', $out);
    }

    public function test_only_the_selectors_the_pdf_reads_apply(): void
    {
        $out = self::draw('<style>.a{fill:red} g .a{fill:blue} rect{stroke:lime} #b{fill:navy}</style><g><rect class="a" width="5" height="5"/><rect id="b" fill="white" width="6" height="6"/></g>');
        self::assertStringContainsString('width="5" height="5" fill="#ff0000" stroke="#00ff00" stroke-width="1"/>', $out);
        self::assertStringContainsString('width="6" height="6" fill="#ffffff" stroke="#00ff00" stroke-width="1"/>', $out);
        self::assertStringNotContainsString('<style', $out);
    }

    public function test_colors_read_as_the_pdf_reads_them(): void
    {
        foreach (['#0f0' => '#00ff00', 'Teal' => '#008080', 'rgb(255,0,0)' => '#000000', 'tomato' => '#000000'] as $given => $drawn) {
            self::assertStringContainsString("fill=\"$drawn\"", self::draw("<rect width=\"5\" height=\"5\" fill=\"$given\"/>"));
        }
    }

    public function test_opacity(): void
    {
        $out = self::draw('<g opacity="0.2" fill-opacity="0.5"><rect width="5" height="5" opacity="0.5" stroke="red"/></g>');
        self::assertStringContainsString('fill="#000000" fill-opacity="0.25" stroke="#ff0000" stroke-width="1" stroke-opacity="0.5"/>', $out);
        self::assertStringNotContainsString(' opacity=', $out);

        // A shape's own opacity replaces that of the group around the SVG, and others take the group's.
        $out = self::draw('<rect width="5" height="5" fill-opacity="0.9"/><circle r="4"/><text y="20">x</text>', style: new Style(opacity: 0.5));
        self::assertStringContainsString('fill-opacity="0.9"', $out);
        self::assertSame(2, substr_count($out, 'fill-opacity="0.5"'));
    }

    /** In a browser x and y on a use move the copy; the PDF gives them to the copied element. */
    public function test_a_use_copies_its_target(): void
    {
        $out = self::draw('<defs><rect id="r" x="1" width="5" height="5"/></defs><use xlink:href="#r" x="30" fill="red"/>');
        self::assertStringContainsString('<rect x="30" y="0" width="5" height="5" fill="#ff0000"/>', $out);
    }

    public function test_transforms_are_matrices_and_skew_is_ignored(): void
    {
        $out = self::draw('<g transform="translate(10 20) scale(2)"><rect rx="2" width="5" height="5"/></g><rect transform="skewX(30)" width="6" height="6"/>');
        self::assertStringContainsString('<g transform="matrix(2 0 0 2 10 20)"><rect x="0" y="0" width="5" height="5" fill="#000000"/></g>', $out);
        self::assertStringContainsString('<rect x="0" y="0" width="6" height="6" fill="#000000"/>', $out);
    }

    public function test_gradients_are_copied_with_ids_of_the_page(): void
    {
        $page = static fn (string $color): string => Document::make(Page::size(pt(100), pt(100))->margin(pt(0))->body(Svg::fromString(
            "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 100 100\"><linearGradient id=\"g\" x2=\"0\" y2=\"100%\"><stop offset=\"20%\" stop-color=\"$color\"/><stop offset=\"0.5\" style=\"stop-color:blue\"/><stop offset=\"1\"/></linearGradient><circle r=\"9\" fill=\"url(#g)\"/><circle r=\"8\" fill=\"url(#missing)\"/></svg>",
        )))->toSvg(new SvgOptions(cacheDir: false))->page(1)->bytes();
        $out = $page('red');
        self::assertSame(1, preg_match('~<linearGradient id="(q[0-9a-f]{8}-g0)" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ff0000"/><stop offset="0.5" stop-color="#0000ff"/><stop offset="1" stop-color="#000000"/></linearGradient>~', $out, $m), $out);
        $id = $m[1] ?? '';
        self::assertStringContainsString("r=\"9\" fill=\"url(#$id)\"", $out);
        self::assertStringContainsString('r="8" fill="#000000"', $out);
        self::assertStringNotContainsString($id, $page('lime'));
    }

    public function test_dashes(): void
    {
        self::assertStringContainsString('stroke-dasharray="4 2" stroke-dashoffset="1"', self::draw('<path d="M0 0L9 9" stroke="red" stroke-dasharray="4,2" stroke-dashoffset="1"/>'));
        self::assertStringNotContainsString('dash', self::draw('<path d="M0 0L9 9" stroke="red" stroke-dasharray="4,-2"/>'));
    }

    /** User space starts where the PDF puts it, so what lies outside the view box shows in the free space around it. */
    public function test_the_view_box_places_the_drawing(): void
    {
        self::assertStringStartsWith('<g transform="matrix(0.5 0 0 0.5 25 5)" stroke-miterlimit="10">', self::draw('<rect width="5" height="5"/>', 'viewBox="-50 -10 200 200" preserveAspectRatio="xMinYMin"'));
    }

    /** Common in markup copied out of a web page; a warning here would be an exception in Laravel. */
    public function test_an_undeclared_prefix_gives_no_warning(): void
    {
        $svg = Svg::fromString('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><g inkscape:label="Layer 1"><rect width="7" height="7"/></g></svg>');
        set_error_handler(static fn (int $no, string $message): never => throw new \ErrorException($message));
        try {
            $out = Document::make(Page::a5()->body($svg))->toSvg(new SvgOptions(cacheDir: false))->page(1)->bytes();
        } finally {
            restore_error_handler();
        }
        self::assertStringContainsString('width="7" height="7"', $out);
    }
}
