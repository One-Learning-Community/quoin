<?php

declare(strict_types=1);

namespace Quoin\Tests\Feature;

use PHPUnit\Framework\TestCase;
use Quoin\{Column, ColumnBreak, ColumnFlow, Document, Image, Page, PageBreak, PageNumber, Row, Text, View};
use Quoin\Exception\{InvalidStructure, InvalidValue};
use Quoin\Layout\{LayoutContext, LayoutEngine, Paginator};
use Quoin\Paint\{DrawImage, Painter, TextRun};
use Quoin\Style\{Style, Theme};
use Quoin\Tests\Support\FakeBackend;
use Quoin\Text\FontRegistry;
use Quoin\Value\{Length, Percent};

use function Quoin\pt;

/** Page::fitContent() makes a body that is too long for its page smaller, all of it alike, and nothing else. */
final class FitContentTest extends TestCase
{
    /** @var list<string> */
    private array $warnings = [];
    /** @var list<\Quoin\Export\PageResult> */
    private array $results = [];

    /** @return list<\Quoin\Paint\PageDisplayList> */
    private function paint(Page ...$pages): array
    {
        $b = new FakeBackend();
        $ctx = new LayoutContext(FontRegistry::withDefaults($b), Theme::default(), $b, \Quoin\OverflowMode::Throw, function (string $w): void { $this->warnings[] = $w; });
        $paginator = new Paginator(new LayoutEngine($ctx), $ctx);
        $out = Painter::paint($paginator->paginate(Document::make(...$pages)));
        $this->results = $paginator->results;

        return $out;
    }

    /** @return array<string, TextRun> the first run of each text */
    private static function runs(\Quoin\Paint\PageDisplayList $page): array
    {
        $runs = [];
        foreach ($page->ops as $op) {
            if ($op instanceof TextRun) {
                $runs[$op->text] ??= $op;
            }
        }

        return $runs;
    }

    /**
     * @param list<\Quoin\Paint\PageDisplayList> $pages
     * @return list<array{string, float, float, float}>
     */
    private static function facts(array $pages): array
    {
        $facts = [];
        foreach ($pages as $page) {
            foreach (self::runs($page) as $run) {
                $facts[] = [$run->text, $run->x, $run->baseline, $run->size];
            }
        }

        return $facts;
    }

    private static function page(int $lines, float $size = 20): Page
    {
        return Page::size(pt(400), pt(400))->margin(pt(20))->body(...array_map(static fn (int $i): Text => Text::make("line$i")->size(pt($size)), range(1, $lines)));
    }

    public function test_a_page_that_fits_is_unchanged(): void
    {
        self::assertSame(self::facts($this->paint(self::page(5))), self::facts($this->paint(self::page(5)->fitContent())));
        self::assertSame(1.0, $this->results[0]->scale);
        self::assertSame([], $this->warnings);
    }

    public function test_the_body_alone_is_scaled_and_as_little_as_it_takes(): void
    {
        $page = static fn (): Page => self::page(14)->header(Text::make('head')->size(pt(10)))->footer(PageNumber::make());
        self::assertCount(2, $this->paint($page()));
        $plain = self::runs($this->paint($page())[0]);
        $pages = $this->paint($page()->fitContent(0.5));
        self::assertCount(1, $pages);
        $scale = $this->results[0]->scale;
        self::assertGreaterThan(0.5, $scale);
        self::assertLessThan(1.0, $scale);
        self::assertFalse($this->results[0]->minimumReached);
        self::assertSame([], $this->warnings);

        $runs = self::runs($pages[0]);
        self::assertSame([$plain['head']->x, $plain['head']->baseline, $plain['head']->size], [$runs['head']->x, $runs['head']->baseline, $runs['head']->size]);
        self::assertEqualsWithDelta(20 * $scale, $runs['line1']->size, 1e-6);
        self::assertEqualsWithDelta($plain['line1']->x, $runs['line1']->x, 1e-6, 'the margin stays');
        self::assertCount(2, $this->paint($page()->fitContent($scale + 0.02)), 'the next larger scale does not fit');
    }

    public function test_text_breaks_again_at_the_full_width(): void
    {
        $pages = $this->paint(Page::size(pt(400), pt(200))->margin(pt(20))->body(Text::make(str_repeat('word ', 200)))->fitContent(0.3));
        self::assertLessThan(1.0, $this->results[0]->scale);
        $right = 0.0;
        foreach ($pages[0]->ops as $op) {
            $right = $op instanceof TextRun ? max($right, $op->x + $op->font->advance($op->text, $op->size, 0.0)) : $right;
        }
        self::assertGreaterThan(350.0, $right);
        self::assertLessThanOrEqual(380.01, $right);
    }

    public function test_what_does_not_fit_at_the_minimum_goes_on_and_is_reported(): void
    {
        $pages = $this->paint(self::page(2), self::page(40)->fitContent(0.8), self::page(2));
        self::assertGreaterThan(3, count($pages));
        [$a, $b, $c] = $this->results;
        self::assertSame([1, 1, 1], [$a->page, $a->first, $a->count]);
        self::assertSame([2, 2, 0.8, true, true], [$b->page, $b->first, $b->scale, $b->spilled(), $b->minimumReached]);
        self::assertSame([3, 2 + $b->count], [$c->page, $c->first]);
        self::assertSame(["pdf: approximated content taller than its page at the smallest scale Page::fitContent() may use (0.8), which became $b->count pages at page[1]"], $this->warnings);
        foreach (array_slice($pages, 1, $b->count) as $page) {
            foreach (self::runs($page) as $run) {
                self::assertEqualsWithDelta(16.0, $run->size, 1e-6);
            }
        }
        self::assertSame(40, array_sum(array_map(static fn ($p): int => count(self::runs($p)), array_slice($pages, 1, $b->count))));
    }

    public function test_text_stops_at_the_smallest_size_given(): void
    {
        $page = Page::size(pt(400), pt(400))->margin(pt(20))->body(Text::make('fine print')->size(pt(6)), ...self::page(40, 12)->bodyNodes());
        $this->paint($page->fitContent(0.3, pt(9)));
        self::assertEqualsWithDelta(0.75, $this->results[0]->scale, 1e-9);
        self::assertTrue($this->results[0]->minimumReached);
        $this->paint($page->fitContent(0.3));
        self::assertLessThan(0.75, $this->results[0]->scale);
    }

    public function test_pictures_shrink_with_the_rest(): void
    {
        $drawn = function (Page $page): DrawImage {
            foreach ($this->paint($page)[0]->ops as $op) {
                if ($op instanceof DrawImage) {
                    return $op;
                }
            }
            self::fail('no picture');
        };
        // A picture as wide as the page's body leaves no room for the text, however small the text is.
        $wide = Page::size(pt(400), pt(200))->margin(pt(20))->body('title', Image::bytes('x')->width(Percent::of(100)));
        $picture = $drawn($wide->fitContent(0.3));
        self::assertSame(1, $this->results[0]->count);
        self::assertEqualsWithDelta(360 * $this->results[0]->scale, $picture->width, 0.01);

        // One in a box with its own width goes on filling that box.
        $boxed = Page::size(pt(400), pt(400))->margin(pt(20))->body(Column::make(Image::bytes('x')->width(Percent::of(100)))->width(pt(200)), ...self::page(14)->bodyNodes());
        $picture = $drawn($boxed->fitContent(0.3));
        self::assertLessThan(1.0, $this->results[0]->scale);
        self::assertEqualsWithDelta(200 * $this->results[0]->scale, $picture->width, 0.01);
    }

    public function test_a_picture_shrinks_in_a_column_that_takes_its_width_from_the_page(): void
    {
        $columns = [
            'a share' => Column::make(Image::bytes('x')->width(Percent::of(100)))->width(Percent::of(50)),
            'growing from nothing' => Column::make(Image::bytes('x')->width(Percent::of(100)))->basis(pt(0))->grow(),
        ];
        foreach ($columns as $name => $column) {
            $page = Page::size(pt(400), pt(200))->margin(pt(20))->body(Row::make($column, Column::make('text')->basis(pt(0))->grow()), 'below');
            $widths = [];
            foreach ($this->paint($page->fitContent(0.3))[0]->ops as $op) {
                $widths = $op instanceof DrawImage ? [...$widths, $op->width] : $widths;
            }
            self::assertSame([1, false], [$this->results[0]->count, $this->results[0]->minimumReached], $name);
            self::assertEqualsWithDelta(180 * $this->results[0]->scale, $widths[0] ?? 0.0, 0.01, $name);
        }
    }

    public function test_a_picture_in_a_later_pages_header_keeps_its_size(): void
    {
        $page = self::page(40)->header(Image::bytes('x')->width(Percent::of(50))->height(pt(10)))->fitContent(0.8);
        $widths = [];
        foreach ($this->paint($page) as $p) {
            foreach ($p->ops as $op) {
                $widths[] = $op instanceof DrawImage ? $op->width : null;
            }
        }
        self::assertCount(1, array_unique(array_filter($widths)));
    }

    public function test_a_page_break_in_the_body_is_refused(): void
    {
        $this->expectException(InvalidStructure::class);
        $this->expectExceptionMessage("it can't have a break that starts a new page, such as a page break or a column break that moves on to a new page (at page[1] > body)");
        $this->paint(self::page(2), Page::a4()->body('a', PageBreak::make(), 'b')->fitContent());
    }

    public function test_a_column_break_that_moves_a_flow_to_a_new_page_is_refused_and_named(): void
    {
        $this->expectException(InvalidStructure::class);
        $this->expectExceptionMessage('or a column break that moves on to a new page (at page > body)');
        $this->paint(Page::a4()->body('intro', ColumnFlow::make(ColumnBreak::make(), Text::make('b')))->fitContent(0.5));
    }

    public function test_a_page_break_inside_a_box_is_refused_too(): void
    {
        $this->expectException(InvalidStructure::class);
        $this->paint(Page::a4()->body(Column::make('a', Text::make('b')->breakBefore()))->fitContent());
    }

    private const string NAME = 'Maximiliana Featherstonehaugh Cholmondeley de la Fontaine';

    private static function wide(\Quoin\Node|\Quoin\Component ...$nodes): Page
    {
        return Page::size(pt(400), pt(400))->margin(pt(20))->body(...$nodes);
    }

    /** @return list<TextRun> */
    private static function all(\Quoin\Paint\PageDisplayList $page): array
    {
        $runs = [];
        $walk = function (array $ops) use (&$walk, &$runs): void {
            foreach ($ops as $op) {
                if ($op instanceof TextRun) {
                    $runs[] = $op;
                } elseif ($op instanceof \Quoin\Paint\Clip) {
                    $walk($op->ops);
                }
            }
        };
        $walk($page->ops);

        return $runs;
    }

    public function test_a_text_shrinks_to_its_lines_and_nothing_else_does(): void
    {
        $name = Text::make(self::NAME)->size(pt(24))->textAlign('center');
        $page = fn (Text $t): Page => self::wide(Text::make('title')->size(pt(30)), $t, Text::make('below')->size(pt(20)));
        self::assertGreaterThan(1, count(array_unique(array_map(static fn (TextRun $r): float => $r->baseline, array_slice(self::all($this->paint($page($name))[0]), 1, -1)))));

        $runs = self::all($this->paint($page($name->fitContent(0.2)))[0]);
        self::assertSame([], $this->warnings);
        self::assertSame(['title', self::NAME, 'below'], array_map(static fn (TextRun $r): string => $r->text, $runs));
        self::assertSame([30.0, 20.0], [$runs[0]->size, $runs[2]->size]);
        self::assertLessThan(24.0, $runs[1]->size);
        $width = $runs[1]->font->advance($runs[1]->text, $runs[1]->size, 0.0);
        self::assertLessThanOrEqual(360.01, $width);
        self::assertGreaterThan(340.0, $width);
        self::assertEqualsWithDelta(200.0, $runs[1]->x + $width / 2, 0.01, 'still centered');

        $two = self::all($this->paint($page($name->fitContent(0.2, lines: 2)))[0]);
        self::assertGreaterThan($runs[1]->size, $two[1]->size);

        $short = self::all($this->paint(self::wide(Text::make('Al')->size(pt(24))->fitContent()))[0]);
        self::assertSame(24.0, $short[0]->size);
    }

    public function test_a_shrunk_text_in_a_centered_column_is_centered(): void
    {
        $column = Column::make(Text::make(self::NAME)->size(pt(24))->fitContent(0.2), 'x')->align('center');
        $run = self::all($this->paint(self::wide($column))[0])[0];
        self::assertSame(self::NAME, $run->text);
        self::assertEqualsWithDelta(200.0, $run->x + $run->font->advance($run->text, $run->size, 0.0) / 2, 0.02);
    }

    public function test_a_text_too_long_at_its_smallest_scale_wraps_and_is_reported(): void
    {
        $runs = self::all($this->paint(self::wide(Text::make(self::NAME)->size(pt(24))->fitContent(0.9)))[0]);
        self::assertGreaterThan(1, count($runs));
        self::assertEqualsWithDelta(21.6, $runs[0]->size, 1e-6);
        self::assertSame(['pdf: approximated text longer than 1 line at the smallest scale Text::fitContent() may use (0.9), written on more at page > body > text[0]'], $this->warnings);
        $runs = self::all($this->paint(self::wide(Text::make(self::NAME)->size(pt(24))->fitContent(0.2, minText: pt(18))))[0]);
        self::assertEqualsWithDelta(18.0, $runs[0]->size, 1e-6);
    }

    public function test_a_word_too_wide_for_its_line_shrinks_too(): void
    {
        $word = str_repeat('W', 40);
        $runs = self::all($this->paint(self::wide(Text::make($word)->size(pt(24))->fitContent(0.2)))[0]);
        self::assertSame([$word], array_map(static fn (TextRun $r): string => $r->text, $runs));
        self::assertLessThan(24.0, $runs[0]->size);
    }

    public function test_a_boxes_content_shrinks_to_its_height_and_the_box_keeps_its_own(): void
    {
        $box = static fn (): View => Column::make(...array_map(static fn (int $i): Text => Text::make("line$i"), range(1, 10)))
            ->size(pt(20))->gap(pt(6))->padding(pt(10))->border(pt(2))->background('#eeeeee')->height(pt(150));
        $painted = $this->paint(self::wide($box()->fitContent(0.2), Text::make('below')->size(pt(20))))[0];
        self::assertSame([], $this->warnings);
        $runs = self::runs($painted);
        self::assertCount(11, $runs);
        self::assertLessThan(20.0, $runs['line1']->size);
        self::assertSame(20.0, $runs['below']->size);
        self::assertEqualsWithDelta(32.0, $runs['line1']->x, 0.01, 'the padding and border stay');
        self::assertLessThanOrEqual(158.01, $runs['line10']->baseline);
        $rects = array_values(array_filter($painted->ops, static fn (object $op): bool => $op instanceof \Quoin\Paint\Rect));
        self::assertEqualsWithDelta(360.0, $rects[0]->width, 2.01);
        self::assertEqualsWithDelta(150.0, $rects[0]->height, 2.01);

        // With a max-height, a box that is short enough stays as it is.
        $short = self::runs($this->paint(self::wide(Column::make('a')->size(pt(20))->maxHeight(pt(150))->fitContent()))[0]);
        self::assertSame(20.0, $short['a']->size);
    }

    public function test_a_box_too_full_at_its_smallest_scale_follows_the_overflow_mode(): void
    {
        $this->expectException(\Quoin\Exception\LayoutOverflow::class);
        $this->expectExceptionMessage('taller than its height');
        $this->paint(self::wide(Column::make(...array_fill(0, 20, 'line'))->size(pt(20))->height(pt(60))->fitContent(0.9)));
    }

    public function test_a_box_without_a_height_is_refused(): void
    {
        $this->expectException(InvalidStructure::class);
        $this->expectExceptionMessage("fitContent() on a box fits its content to the box's height, and this one has none (at page > body > column[0])");
        $this->paint(self::wide(Column::make('a')->fitContent()));
    }

    public function test_a_picture_shrinks_in_a_box_with_its_own_width(): void
    {
        $box = Column::make('title', Image::bytes('x')->width(Percent::of(100)))->width(pt(200))->height(pt(80))->fitContent(0.1);
        $widths = [];
        foreach ($this->paint(self::wide($box))[0]->ops as $op) {
            $widths = $op instanceof DrawImage ? [...$widths, $op->width] : $widths;
        }
        self::assertCount(1, $widths);
        self::assertLessThan(200.0, $widths[0]);
        self::assertGreaterThan(20.0, $widths[0]);
    }

    public function test_texts_boxes_and_pages_fit_together(): void
    {
        $page = self::wide(
            Text::make(self::NAME)->size(pt(24))->fitContent(0.2),
            Row::make(Column::make(Text::make(self::NAME)->size(pt(24))->fitContent(0.2), 'x')->height(pt(60))->fitContent(0.2)->grow()->basis(pt(0)), Column::make('y')->grow()->basis(pt(0))),
            ...self::page(16)->bodyNodes(),
        )->fitContent(0.3);
        $pages = $this->paint($page);
        self::assertCount(1, $pages);
        self::assertLessThan(1.0, $this->results[0]->scale);
        self::assertSame([], $this->warnings);
        $names = array_values(array_filter(self::all($pages[0]), static fn (TextRun $r): bool => $r->text === self::NAME));
        self::assertCount(2, $names, 'each on one line');
        foreach ([360.01, 180.01] as $i => $most) {
            self::assertLessThanOrEqual($most, $names[$i]->font->advance(self::NAME, $names[$i]->size, 0.0));
        }
    }

    /** @return iterable<string, array{\Closure(\Quoin\Node): \Quoin\Node}> */
    public static function holders(): iterable
    {
        yield 'the page' => [static fn (\Quoin\Node $n): \Quoin\Node => $n];
        yield 'a row' => [static fn (\Quoin\Node $n): \Quoin\Node => Row::make($n, 't')];
        yield 'a centered column' => [static fn (\Quoin\Node $n): \Quoin\Node => Column::make($n)->align('center')];
        yield 'a column in a row' => [static fn (\Quoin\Node $n): \Quoin\Node => Row::make(Column::make($n, 'c'), 't')];
        yield 'an auto table column' => [static fn (\Quoin\Node $n): \Quoin\Node => \Quoin\Table::make()->columns('auto auto')->row($n, 't')];
    }

    /** @param \Closure(\Quoin\Node): \Quoin\Node $in */
    #[\PHPUnit\Framework\Attributes\DataProvider('holders')]
    public function test_a_picture_shrinks_as_much_as_the_rest_wherever_it_is(\Closure $in): void
    {
        $lines = self::page(18)->bodyNodes();
        $this->paint(self::wide($in(Image::bytes('x')->width(pt(200))), ...$lines)->fitContent(0.2));
        $ops = $this->paint(self::wide($in(Image::bytes('x')->width(pt(200))), ...$lines)->fitContent(0.2))[0]->ops;
        $images = array_values(array_filter($ops, static fn (object $op): bool => $op instanceof DrawImage));
        self::assertLessThan(1.0, $this->results[0]->scale);
        self::assertEqualsWithDelta(200.0 * $this->results[0]->scale, $images[0]->width, 0.01);
    }

    public function test_a_picture_filling_a_fixed_table_column_still_fills_it(): void
    {
        $table = \Quoin\Table::make()->columns('200pt 1fr')->row(Image::bytes('x')->width(Percent::of(100)), 't');
        $wide = $this->paint(self::wide($table))[0]->ops;
        $small = $this->paint(self::wide($table, ...self::page(18)->bodyNodes())->fitContent(0.2))[0]->ops;
        [$full, $fit] = array_map(static fn (array $ops): float => array_values(array_filter($ops, static fn (object $op): bool => $op instanceof DrawImage))[0]->width, [$wide, $small]);
        self::assertEqualsWithDelta($full * $this->results[0]->scale, $fit, 0.01);
    }

    public function test_the_pages_smallest_text_holds_in_a_box_that_fits_its_own(): void
    {
        $lines = static fn (int $n): array => array_map(static fn (int $i): Text => Text::make("l$i")->size(pt(20)), range(1, $n));
        $page = self::wide(Column::make(...$lines(10))->height(pt(130))->fitContent(0.3, pt(9)), \Quoin\PageNumber::make()->size(pt(10)), ...$lines(16));
        $pages = $this->paint($page->fitContent(0.3, pt(9)));
        foreach ($pages as $painted) {
            foreach (self::all($painted) as $run) {
                self::assertGreaterThanOrEqual(8.999, $run->size, $run->text);
            }
        }
        self::assertTrue($this->results[0]->minimumReached);
    }

    public function test_a_qr_code_shrinks_with_its_column(): void
    {
        $code = \Quoin\QrCode::make('x')->width(Percent::of(100));
        $width = function (Page $page): float {
            $rects = array_filter($this->paint($page)[0]->ops, static fn (object $op): bool => $op instanceof \Quoin\Paint\Rect);
            [$left, $right] = [\INF, 0.0];
            foreach ($rects as $rect) {
                [$left, $right] = [min($left, $rect->x), max($right, $rect->x + $rect->width)];
            }

            return $right - $left;
        };
        $row = Row::make(Column::make($code)->width(Percent::of(50)), Column::make('t'));
        $full = $width(self::wide($row));
        self::assertEqualsWithDelta($full * 0.5, $width(self::wide($row, ...self::page(40)->bodyNodes())->fitContent(0.5)), 0.5);
    }

    public function test_nothing_is_reported_for_a_header_no_page_has(): void
    {
        $page = self::wide(Text::make('a'))->firstHeader(Text::make('h'))->header(Text::make(self::NAME)->size(pt(24))->fitContent(0.9));
        $this->paint($page);
        self::assertSame([], $this->warnings);
    }

    public function test_a_thin_border_of_a_fitted_box_stays_thin(): void
    {
        $box = Column::make(...array_fill(0, 10, Text::make('a')->size(pt(20))))->border(pt(0.25))->height(pt(130))->fitContent(0.3);
        $rects = array_values(array_filter($this->paint(self::wide($box))[0]->ops, static fn (object $op): bool => $op instanceof \Quoin\Paint\Rect));
        self::assertEqualsWithDelta(0.25, $rects[0]->strokeWidth, 1e-6);
    }

    public function test_a_texts_own_line_breaks_do_not_count_against_it(): void
    {
        $runs = self::all($this->paint(self::wide(Text::spans(\Quoin\Span::text('a'), \Quoin\Span::break(), \Quoin\Span::text('b'))->size(pt(24))->fitContent(0.2)))[0]);
        self::assertSame([24.0, 24.0], array_map(static fn (TextRun $r): float => $r->size, $runs));
        self::assertSame([], $this->warnings);
    }

    public function test_a_column_flow_is_to_be_put_in_a_box(): void
    {
        $this->expectExceptionMessage('Put the column flow in a box with a height');
        $this->paint(self::wide(\Quoin\ColumnFlow::make('a')->fitContent()));
    }

    public function test_bad_minimums_are_refused(): void
    {
        foreach ([[0.0, null], [1.5, null], [NAN, null], [0.5, pt(0)], [0.5, Length::em(1)]] as [$min, $text]) {
            try {
                Page::a4()->fitContent($min, $text);
                self::fail('accepted');
            } catch (InvalidValue $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
    }

    public function test_a_pdf_says_what_became_of_each_page(): void
    {
        $output = Document::make(self::page(3), self::page(14)->fitContent(0.5))->toPdf();
        self::assertSame([1.0, true], [$output->pages()[0]->scale, $output->pages()[1]->scale < 1.0]);
        self::assertSame([], Document::make(self::page(3))->toHtml()->pages());
    }

    public function test_thin_lines_stay_visible(): void
    {
        $style = \Quoin\Style\ComputedStyle::root(Theme::default())->child(Style::make(borderWidth: \Quoin\Value\Edges::of(pt(0.25), pt(0.6), pt(3), pt(0)), fontSize: pt(20), gap: pt(10), width: Percent::of(50)))->scaled(0.5);
        self::assertSame([0.25, 0.5, 1.5, 0.0], [$style->borderWidth->top->points, $style->borderWidth->right->points, $style->borderWidth->bottom->points, $style->borderWidth->left->points]);
        self::assertSame([10.0, 5.0], [$style->fontSize, $style->gap]);
        self::assertEquals(Percent::of(50), $style->width);
    }
}
