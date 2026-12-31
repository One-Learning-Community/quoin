<?php

declare(strict_types=1);

namespace Quoin\Tests\Vector;

use Quoin\Backend\PhpPdf\PhpPdfBackend;
use Quoin\Paint\{Anchor, Bookmark, Clip, DrawImage, Line, Link, Op, Opacity, PageDisplayList, Rect, Tag, Tagged, TextRun};
use Quoin\Tests\Support\TestImages;
use Quoin\Value\Color;
use Quoin\Vector\SvgPageWriter;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

final class SvgPageWriterTest extends TestCase
{
    private PhpPdfBackend $backend;

    protected function setUp(): void
    {
        $this->backend = (new PhpPdfBackend(false))->keepImageBytes();
    }

    private function write(Op ...$ops): string
    {
        $svg = (new SvgPageWriter($this->backend))->write(new PageDisplayList(200, 100, array_values($ops)), 'Page 1 of 1');
        self::assertNotFalse(simplexml_load_string($svg), 'not well-formed');
        return $svg;
    }

    private function text(string $text, float $spacing = 0.0): TextRun
    {
        $font = $this->backend->loadFont(__DIR__ . '/../../resources/fonts/Inter/Inter-Regular.ttf');
        return new TextRun(10, 20, $text, $font, 12, Color::hex('#ff0000'), $spacing);
    }

    public function test_the_root_has_the_page_size_and_a_label(): void
    {
        $svg = $this->write();
        self::assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg" width="200pt" height="100pt" viewBox="0 0 200 100" role="img" aria-label="Page 1 of 1">', $svg);
        self::assertStringContainsString('<rect width="200" height="100" fill="#fff"/>', $svg);
    }

    public function test_text_is_outlines(): void
    {
        $svg = $this->write($this->text('Hi'));
        self::assertStringContainsString('<use', $svg);
        self::assertStringContainsString('fill="#ff0000"', $svg);
        self::assertStringNotContainsString('<text', $svg);
        self::assertStringNotContainsString('font-family', $svg);
    }

    public function test_a_repeated_glyph_is_stored_once(): void
    {
        $svg = $this->write($this->text('aaa'));
        self::assertSame(1, substr_count($svg, '<path id='));
        self::assertSame(3, substr_count($svg, '<use'));
    }

    public function test_spaces_and_transparent_text_draw_nothing(): void
    {
        $t = $this->text('a');
        self::assertStringNotContainsString('<use', $this->write($this->text('  '), new TextRun(0, 0, 'a', $t->font, 12, Color::transparent())));
    }

    public function test_opacity_lands_on_each_shape(): void
    {
        $svg = $this->write(new Opacity(0.5, [new Rect(0, 0, 10, 10, Color::hex('#00ff00')->withAlpha(0.5))]));
        self::assertStringContainsString('fill="#00ff00" fill-opacity="0.25"', $svg);
        self::assertStringNotContainsString(' opacity=', $svg);
        self::assertStringNotContainsString('#00ff00', $this->write(new Opacity(0.0, [new Rect(0, 0, 10, 10, Color::hex('#00ff00'))])));
    }

    public function test_a_rect_fills_and_strokes_with_a_clamped_radius(): void
    {
        $svg = $this->write(new Rect(1, 2, 30, 10, Color::hex('#00ff00'), Color::hex('#0000ff'), 2, 50));
        self::assertStringContainsString('<rect x="1" y="2" width="30" height="10" rx="5" fill="#00ff00"/>', $svg);
        self::assertStringContainsString('<rect x="1" y="2" width="30" height="10" rx="5" fill="none" stroke-width="2" stroke="#0000ff"/>', $svg);
    }

    public function test_a_dashed_line(): void
    {
        $svg = $this->write(new Line(0, 5, 50, 5, Color::black(), 2, true));
        self::assertStringContainsString('<path d="M0 5L50 5" stroke-width="2" stroke="#000000" stroke-dasharray="6 4"/>', $svg);
    }

    public function test_clips_contain_their_ops_and_tags_draw_through(): void
    {
        $svg = $this->write(new Clip(0, 0, 5, 5, [new Tagged(new Tag('P', 'k'), [new Rect(0, 0, 9, 9, Color::hex('#00ff00'))])]), new Anchor('a', 0, 0), new Bookmark(1, 'B', 0, 0));
        self::assertMatchesRegularExpression('~<clipPath id="(q[0-9a-f]{8}-c0)"><rect x="0" y="0" width="5" height="5"/></clipPath>.*<g clip-path="url\(#\1\)"><rect [^>]*fill="#00ff00"/></g>~', $svg);
    }

    public function test_web_links_are_clickable_and_internal_ones_left_out(): void
    {
        self::assertStringContainsString('<a href="https://example.org/?a=1&amp;b=2">', $this->write(new Link(0, 0, 5, 5, 'https://example.org/?a=1&b=2')));
        self::assertStringNotContainsString('<a', $this->write(new Link(0, 0, 5, 5, '#part')));
    }

    /** Two documents inline in one web page share its ids: a clash would draw one's letters in the other. */
    public function test_ids_differ_between_different_pages(): void
    {
        $ids = static function (string $svg): array {
            preg_match_all('/ id="([^"]+)"/', $svg, $m);
            return $m[1];
        };
        [$a, $b] = [$ids($this->write($this->text('abc'))), $ids($this->write($this->text('abd')))];
        self::assertCount(3, $a);
        self::assertSame([], array_intersect($a, $b));
    }

    public function test_every_reference_has_its_id(): void
    {
        $svg = $this->write(new Clip(0, 0, 50, 50, [$this->text('abc')]));
        preg_match_all('/ id="([^"]+)"/', $svg, $ids);
        preg_match_all('/#(q[^")]+)/', $svg, $refs);
        self::assertCount(4, $refs[1]);
        self::assertSame([], array_diff($refs[1], $ids[1]));
    }

    public function test_same_page_gives_same_bytes(): void
    {
        self::assertSame($this->write($this->text('abc')), $this->write($this->text('abc')));
    }

    #[RequiresPhpExtension('gd')]
    public function test_an_image_is_embedded_unrotated(): void
    {
        $jpeg = TestImages::jpeg();
        $svg = $this->write(new Opacity(0.5, [new DrawImage(1, 2, 30, 40, $this->backend->loadImageBytes($jpeg))]));
        // The PDF ignores the camera's rotation flag, and a browser would follow it.
        self::assertMatchesRegularExpression('~<image id="(q[0-9a-f]{8}-i0)" width="30" height="40" preserveAspectRatio="none" style="image-orientation:none" href="data:image/jpeg;base64,' . preg_quote(base64_encode($jpeg), '~') . '"/>.*<use href="#\1" x="1" y="2" opacity="0.5"/>~', $svg);
    }

    #[RequiresPhpExtension('gd')]
    public function test_a_repeated_image_is_embedded_once(): void
    {
        $image = $this->backend->loadImageBytes(TestImages::jpeg());
        $svg = $this->write(new DrawImage(0, 0, 40, 20, $image), new DrawImage(5, 50, 40, 20, $image), new DrawImage(60, 10, 20, 40, $image));
        self::assertSame(1, substr_count($svg, 'base64,'));
        self::assertStringContainsString('x="5" y="50"/>', $svg);
        self::assertStringContainsString('transform="matrix(0.5 0 0 2 60 10)"/>', $svg);
    }
}
