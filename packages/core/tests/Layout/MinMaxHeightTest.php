<?php

declare(strict_types=1);

namespace Quoin\Tests\Layout;

use Quoin\{Column, Document, OverflowMode, Page, Row, Table, TableCell, TableRow, Text, View};
use Quoin\Decorator\Field;
use Quoin\Layout\{Fragment, LayoutContext, LayoutEngine, LayoutResult, Paginator, Status};
use Quoin\Paint\{PageDisplayList, Painter, Rect};
use Quoin\Style\Theme;
use Quoin\Tests\Support\FakeBackend;
use Quoin\Text\FontRegistry;
use Quoin\Tests\Support\LayoutHarness;
use PHPUnit\Framework\TestCase;

use function Quoin\{mm, percent, pt};

/** min-height and max-height on boxes that size to their content. */
final class MinMaxHeightTest extends TestCase
{
    public function test_view_grows_to_min_height(): void
    {
        $r = (new LayoutHarness())->layout(View::make(Text::make('One line'))->border(pt(1))->minHeight(pt(80)), 200);
        self::assertEqualsWithDelta(80.0, self::frag($r)->height, 0.001);
    }

    public function test_column_and_row_grow_to_min_height(): void
    {
        $h = new LayoutHarness();
        self::assertEqualsWithDelta(80.0, self::frag($h->layout(Column::make(Text::make('x'))->minHeight(pt(80)), 200))->height, 0.001);
        self::assertEqualsWithDelta(80.0, self::frag($h->layout(Row::make(Text::make('x'), Text::make('y'))->minHeight(pt(80)), 200))->height, 0.001);
    }

    public function test_min_height_inside_a_column_and_a_row(): void
    {
        $h = new LayoutHarness();
        $box = View::make(Text::make('x'))->border(pt(1))->minHeight(pt(80));

        $col = self::frag($h->layout(Column::make($box, Text::make('after')), 200));
        self::assertEqualsWithDelta(80.0, $col->children()[0]['fragment']->height, 0.001);
        self::assertEqualsWithDelta(80.0, $col->children()[1]['y'], 0.001, 'the next sibling sits below the full min-height');

        $row = self::frag($h->layout(Row::make($box, Text::make('beside')), 200));
        self::assertEqualsWithDelta(80.0, $row->height, 0.001);
    }

    public function test_content_taller_than_min_height_keeps_its_height(): void
    {
        $r = (new LayoutHarness())->layout(View::make(...array_map(fn (int $i) => Text::make("line $i"), range(1, 10)))->minHeight(pt(20)), 200);
        self::assertEqualsWithDelta(140.0, self::frag($r)->height, 0.001);
    }

    public function test_text_honors_min_max_and_explicit_height(): void
    {
        $h = new LayoutHarness();
        self::assertEqualsWithDelta(80.0, self::frag($h->layout(Text::make('x')->border(pt(1))->minHeight(pt(80)), 200))->height, 0.001);
        self::assertEqualsWithDelta(80.0, self::frag($h->layout(Text::make('x')->height(pt(80)), 200))->height, 0.001);
        $clip = new LayoutHarness(overflow: OverflowMode::Clip);
        self::assertEqualsWithDelta(20.0, self::frag($clip->layout(Text::markup("a<br>b<br>c<br>d")->maxHeight(pt(20)), 200))->height, 0.001);
    }

    public function test_max_height_caps_a_content_sized_box(): void
    {
        // Too tall for its max-height: in Clip mode the box keeps the height and clips what doesn't fit.
        $h = new LayoutHarness(overflow: OverflowMode::Clip);
        $r = $h->layout(View::make(Text::make('a'), Text::make('b'), Text::make('c'), Text::make('d'))->maxHeight(pt(20)), 200);
        self::assertEqualsWithDelta(20.0, self::frag($r)->height, 0.001);
        self::assertSame([0.0, 0.0, 200.0, 20.0], self::frag($r)->clip);
        self::assertCount(1, $h->warnings);
    }

    public function test_empty_field_with_lines_is_that_tall(): void
    {
        $r = (new LayoutHarness())->layout(Field::make()->lines(4), 200);
        // lines(4) = four 14pt lines inside the field's 5pt padding and 1pt border: 56 + 10 + 2.
        self::assertEqualsWithDelta(68.0, self::frag($r)->height, 0.001);
    }

    public function test_min_height_that_does_not_fit_moves_to_the_next_page(): void
    {
        $h = new LayoutHarness();
        $box = View::make(Text::make('x'))->minHeight(pt(80));

        $notFresh = $h->layout($box, 200, 50.0, null, false);
        self::assertSame(Status::DoesNotFit, $notFresh->status);

        $fresh = $h->layout($box, 200, 50.0, null, true);
        self::assertEqualsWithDelta(50.0, self::frag($fresh)->height, 0.001, 'on a fresh page it is capped to the space');
    }

    public function test_max_height_box_does_not_split_near_a_page_break(): void
    {
        $h = new LayoutHarness(overflow: OverflowMode::Clip);
        $box = View::make(...array_map(fn (int $i) => Text::make("line $i"), range(1, 10)))->maxHeight(pt(20));

        // 50pt left on a page with content: the capped 20pt box fits, so it is placed whole.
        $placed = $h->layout($box, 200, 50.0, null, false);
        self::assertSame(Status::Complete, $placed->status);
        self::assertEqualsWithDelta(20.0, self::frag($placed)->height, 0.001);

        // 10pt left: it moves to the next page rather than splitting.
        self::assertSame(Status::DoesNotFit, $h->layout($box, 200, 10.0, null, false)->status);
    }

    public function test_text_with_height_or_max_height_does_not_split(): void
    {
        $h = new LayoutHarness(overflow: OverflowMode::Clip);
        $lines = Text::markup(implode('<br>', range(1, 10)));
        foreach ([$lines->height(pt(20)), $lines->maxHeight(pt(20))] as $text) {
            $r = $h->layout($text, 200, 50.0, null, false);
            self::assertSame(Status::Complete, $r->status);
            self::assertEqualsWithDelta(20.0, self::frag($r)->height, 0.001);
            self::assertSame(Status::DoesNotFit, $h->layout($text, 200, 10.0, null, false)->status);
        }
    }

    public function test_row_and_text_with_min_height_move_when_it_does_not_fit(): void
    {
        $h = new LayoutHarness();
        self::assertSame(Status::DoesNotFit, $h->layout(Row::make(Text::make('x'))->minHeight(pt(80)), 200, 50.0, null, false)->status);
        self::assertSame(Status::DoesNotFit, $h->layout(Text::make('x')->minHeight(pt(80)), 200, 50.0, null, false)->status);
        self::assertEqualsWithDelta(50.0, self::frag($h->layout(Text::make('x')->minHeight(pt(80)), 200, 50.0, null, true))->height, 0.001);
    }

    public function test_min_height_wins_over_a_smaller_max_height(): void
    {
        $r = (new LayoutHarness())->layout(View::make(Text::make('x'))->minHeight(pt(60))->maxHeight(pt(30)), 200);
        self::assertEqualsWithDelta(60.0, self::frag($r)->height, 0.001);
    }

    public function test_percent_min_height_without_a_definite_height_is_ignored(): void
    {
        $r = (new LayoutHarness())->layout(View::make(Text::make('x'))->minHeight(percent(50)), 200);
        self::assertEqualsWithDelta(14.0, self::frag($r)->height, 0.001);
    }

    public function test_documents_with_tall_min_heights_terminate(): void
    {
        $filler = array_map(fn (int $i) => Text::make("filler $i"), range(1, 30));
        $nested = View::make(View::make(Text::make('inner'))->minHeight(pt(5000)))->minHeight(pt(3000));
        $table = Table::make()->columns('1fr')->row(View::make(Text::make('cell'))->minHeight(pt(5000)));

        foreach ([$nested, $table, View::make(Text::make('x'))->minHeight(pt(5000))->keepTogether()] as $tall) {
            $doc = Document::make(Page::a6()->margin(mm(10))->body(Column::make(...$filler, ...[$tall, Text::make('after')])));
            self::assertStringStartsWith('%PDF', $doc->toPdf()->bytes());
        }
    }

    public function test_cap_taller_than_an_empty_page_splits_instead_of_losing_content(): void
    {
        $h = new LayoutHarness();
        $lines = array_map(fn (int $i) => Text::make("line $i"), range(1, 100));
        foreach ([View::make(...$lines)->maxHeight(pt(5000)), Column::make(...$lines)->maxHeight(pt(5000)), Text::markup(implode('<br>', range(1, 100)))->height(pt(5000)), View::make(...$lines)->minHeight(pt(5000))->maxHeight(pt(100)), Text::markup(implode('<br>', range(1, 100)))->minHeight(pt(5000))->maxHeight(pt(100))] as $box) {
            $r = $h->layout($box, 200, 300.0, null, true);
            self::assertSame(Status::Partial, $r->status, 'splits across pages');
            self::assertLessThanOrEqual(300.0, self::frag($r)->height);
        }
    }

    public function test_table_cell_grows_to_min_height(): void
    {
        $r = (new LayoutHarness())->layout(Table::make()->columns('1fr')->row(View::make(Text::make('cell'))->minHeight(pt(60))), 200);
        self::assertGreaterThanOrEqual(60.0, self::frag($r)->height);
    }

    public function test_min_height_cell_in_a_split_row_stays_within_the_body(): void
    {
        $long = implode(' ', array_map(fn (int $i) => "a$i", range(1, 30)));
        $table = Table::make()->columns('1fr 1fr')->row(TableCell::make($long), TableCell::make('short')->minHeight(pt(150))->background('#eee'));

        $this->assertWithinBody($this->pages($table));
    }

    public function test_min_height_cell_in_a_rowspan_group_stays_within_the_body(): void
    {
        $table = Table::make()->columns('1fr 1fr')
            ->bodyRow(TableRow::make(TableCell::make('span')->rowspan(8)->minHeight(pt(150))->background('#eee'), 'r0'));
        for ($i = 1; $i < 8; $i++) {
            $table = $table->bodyRow(TableRow::make("r$i"));
        }

        $this->assertWithinBody($this->pages($table));
    }

    public function test_min_height_cell_that_fits_still_gets_its_full_height(): void
    {
        $table = Table::make()->columns('1fr 1fr')->row(TableCell::make('x'), TableCell::make('y')->minHeight(pt(60))->background('#eee'));
        $pages = $this->pages($table);

        $rects = array_values(array_filter($pages[0]->ops, fn ($o) => $o instanceof Rect));
        self::assertCount(1, $rects);
        self::assertEqualsWithDelta(60.0, $rects[0]->height, 0.001);
    }

    public function test_row_min_height_is_a_floor_for_the_row(): void
    {
        $table = Table::make()->columns('1fr 1fr')->bodyRow(TableRow::make('a', TableCell::make('b')->background('#ccc'))->minHeight(pt(60))->background('#eee'));

        self::assertSame([60.0, 60.0], self::heights($this->pages($table)[0]), 'the row and its stretched cell');
    }

    public function test_row_height_is_a_floor_not_a_cap(): void
    {
        $short = Table::make()->columns('1fr')->bodyRow(TableRow::make('a')->height(pt(60))->background('#eee'));
        self::assertSame([60.0], self::heights($this->pages($short)[0]));

        $long = Table::make()->columns('1fr')->bodyRow(TableRow::make(Text::markup('1<br>2<br>3<br>4'))->height(pt(5))->background('#eee'));
        $grown = self::heights($this->pages($long)[0]);
        self::assertCount(1, $grown);
        self::assertGreaterThan(30.0, $grown[0], 'content taller than the height grows the row');
    }

    public function test_row_floor_is_its_border_box(): void
    {
        $table = Table::make()->columns('1fr')->bodyRow(TableRow::make('a')->padding(pt(10))->minHeight(pt(60))->background('#eee'));

        self::assertSame([60.0], self::heights($this->pages($table)[0]));
    }

    public function test_the_larger_of_row_and_cell_floors_wins(): void
    {
        $table = Table::make()->columns('1fr 1fr')->bodyRow(TableRow::make('a', TableCell::make('b')->minHeight(pt(80)))->minHeight(pt(40))->background('#eee'));

        self::assertSame([80.0], self::heights($this->pages($table)[0]));
    }

    public function test_row_floor_in_a_rowspan_group(): void
    {
        $table = Table::make()->columns('1fr 1fr')
            ->bodyRow(TableRow::make(TableCell::make('span')->rowspan(2), 'r0')->minHeight(pt(50))->background('#eee'))
            ->bodyRow(TableRow::make('r1')->minHeight(pt(30))->background('#ddd'));

        self::assertSame([50.0, 30.0], self::heights($this->pages($table)[0]));
    }

    public function test_row_floor_that_does_not_fit_moves_to_the_next_page_whole(): void
    {
        $table = Table::make()->columns('1fr')->bodyRow(TableRow::make('first'))->bodyRow(TableRow::make('tall')->minHeight(pt(95))->background('#eee'));
        $pages = $this->pages($table);

        self::assertCount(2, $pages);
        self::assertSame([], self::heights($pages[0]));
        self::assertSame([95.0], self::heights($pages[1]));
    }

    public function test_row_floor_taller_than_the_page_is_capped_to_the_body(): void
    {
        $single = Table::make()->columns('1fr')->bodyRow(TableRow::make('a')->minHeight(pt(5000))->background('#eee'))->bodyRow(TableRow::make('after'));
        $group = Table::make()->columns('1fr 1fr')
            ->bodyRow(TableRow::make(TableCell::make('span')->rowspan(2), 'r0')->minHeight(pt(5000))->background('#eee'))
            ->bodyRow(TableRow::make('r1'));
        $header = Table::make()->columns('1fr')->headerRow(TableRow::make('head'))->bodyRow(TableRow::make('a')->minHeight(pt(5000))->background('#eee'));

        foreach ([$single, $group, $header] as $table) {
            $pages = $this->pages($table);
            $this->assertWithinBody($pages);
            self::assertLessThanOrEqual(3, count($pages));
        }
        self::assertSame([100.0], self::heights($this->pages($single)[0]), 'a fresh page gives it all the room there is');
        self::assertSame([100.0], self::heights($this->pages($group)[0]), 'so does a rowspan group');
    }

    public function test_tall_header_row_floor_is_capped_to_the_body(): void
    {
        $table = Table::make()->columns('1fr')
            ->headerRow(TableRow::make('head')->minHeight(pt(5000))->background('#111'))
            ->bodyRow(TableRow::make('a'));

        $pages = $this->pages($table);
        $this->assertWithinBody($pages);
        self::assertSame([100.0], self::heights($pages[0]));
    }

    public function test_row_floor_holds_only_on_the_first_slice_of_a_split_row(): void
    {
        $row = fn (): TableRow => TableRow::make(Text::markup(implode('<br>', range(1, 10))))->background('#eee');
        $pages = $this->pages(Table::make()->columns('1fr')->bodyRow($row()->minHeight(pt(150))));
        $plain = $this->pages(Table::make()->columns('1fr')->bodyRow($row()));

        self::assertCount(2, $pages);
        self::assertSame([100.0], self::heights($pages[0]));
        self::assertSame(self::heights($plain[1]), self::heights($pages[1]), 'the resumed slice holds only the leftover content');
        self::assertLessThan(100.0, self::heights($pages[1])[0]);
    }

    /** @return list<float> heights of the filled rectangles on the page, rounded to 0.001 */
    private static function heights(PageDisplayList $page): array
    {
        return array_values(array_map(
            static fn (Rect $r): float => round($r->height, 3),
            array_filter($page->ops, static fn ($o): bool => $o instanceof Rect && $o->fill !== null),
        ));
    }

    /** @return list<PageDisplayList> */
    private function pages(Table $table): array
    {
        $b = new FakeBackend();
        $ctx = new LayoutContext(FontRegistry::withDefaults($b), Theme::default(), $b, OverflowMode::Throw, static function (string $w): void {
        });
        return Painter::paint((new Paginator(new LayoutEngine($ctx), $ctx))->paginate(Document::make(Page::size(pt(220), pt(120))->margin(pt(10))->body($table))));
    }

    /** @param list<PageDisplayList> $pages */
    private function assertWithinBody(array $pages): void
    {
        $seen = 0;
        foreach ($pages as $page) {
            foreach ($page->ops as $op) {
                if ($op instanceof Rect) {
                    $seen++;
                    self::assertLessThanOrEqual(110.0 + 0.001, $op->y + $op->height, 'the box ends inside the body (page 120, margin 10)');
                }
            }
        }
        self::assertGreaterThan(0, $seen);
    }

    private static function frag(LayoutResult $r): Fragment
    {
        self::assertNotNull($r->fragment);
        return $r->fragment;
    }
}
