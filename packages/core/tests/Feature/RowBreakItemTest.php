<?php

declare(strict_types=1);

namespace Quoin\Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Quoin\{Column, ColumnBreak, Component, Document, Node, Page, PageBreak, Row, Text, View};
use Quoin\Decorator\Card;
use Quoin\Exception\InvalidStructure;
use Quoin\Layout\{LayoutContext, LayoutEngine, Paginator};
use Quoin\Paint\{Painter, TextRun};
use Quoin\Style\Theme;
use Quoin\Tests\Support\FakeBackend;
use Quoin\Text\FontRegistry;
use function Quoin\pt;

/**
 * A row has no page to end, so it leaves out a bare PageBreak among its items. A row item that holds only
 * page breaks is that same break, and is left out the same way: the row stays on its page with its other items.
 */
final class RowBreakItemTest extends TestCase
{
    /** @return iterable<string, array{callable(): (Node|Component)}> items that hold only a page break, however it is written */
    public static function items(): iterable
    {
        $bare = new class implements Component {
            public function render(): Node
            {
                return PageBreak::make();
            }
        };
        $wrapped = new class implements Component {
            public function render(): Node
            {
                return View::make(PageBreak::make());
            }
        };

        yield 'a View' => [static fn (): Node => View::make(PageBreak::make())];
        yield 'a Column' => [static fn (): Node => Column::make(PageBreak::make())];
        yield 'a View in a View' => [static fn (): Node => View::make(View::make(PageBreak::make()))];
        yield 'a View holding two breaks' => [static fn (): Node => View::make(PageBreak::make(), PageBreak::make())];
        yield 'a View holding a component that renders a bare break' => [static fn (): Node => View::make($bare)];
        yield 'a component that renders a View with a break' => [static fn (): Component => $wrapped];
    }

    /** @param callable(): (Node|Component) $item */
    #[DataProvider('items')]
    public function test_an_item_that_holds_only_a_break_is_left_out_like_the_bare_break_mid_page(callable $item): void
    {
        $bare = $this->place(Text::make('A'), Row::make(Text::make('x'), PageBreak::make()), Text::make('B'));

        self::assertSame([['A@10', 'x@10', 'B@10']], $bare[0]);
        self::assertSame($bare, $this->place(Text::make('A'), Row::make(Text::make('x'), $item()), Text::make('B')));
        self::assertSame(
            $this->place(Text::make('A'), Row::make(PageBreak::make(), Text::make('x')), Text::make('B')),
            $this->place(Text::make('A'), Row::make($item(), Text::make('x')), Text::make('B')),
        );
    }

    /** @param callable(): (Node|Component) $item */
    #[DataProvider('items')]
    public function test_an_item_that_holds_only_a_break_is_left_out_like_the_bare_break_at_the_top_of_a_page(callable $item): void
    {
        $bare = $this->place(Row::make(Text::make('x'), PageBreak::make()), Text::make('B'));

        self::assertSame([['x@10', 'B@10']], $bare[0]);
        self::assertSame($bare, $this->place(Row::make(Text::make('x'), $item()), Text::make('B')));
    }

    /** A box with room of its own is not that break and stays an item, as it did. */
    public function test_a_padded_item_that_holds_only_a_break_stays_where_it_was(): void
    {
        $bare = $this->place(Text::make('A'), Row::make(Text::make('x'), PageBreak::make()), Text::make('B'));

        foreach ([View::make(PageBreak::make())->padding(pt(5)), Card::make(PageBreak::make())] as $item) {
            self::assertSame($bare[0], $this->place(Text::make('A'), Row::make(Text::make('x'), $item), Text::make('B'))[0]);
        }
    }

    /** An item that starts with a break and then has content is not that break: the row moves on to the next page. */
    public function test_an_item_that_starts_with_a_break_and_has_content_still_moves_the_row(): void
    {
        self::assertSame(
            [['A@10'], ['x@10', 't@15', 'B@10']],
            $this->place(Text::make('A'), Row::make(Text::make('x'), Column::make(PageBreak::make(), Text::make('t'))), Text::make('B'))[0],
        );
    }

    public function test_an_item_that_holds_only_a_column_break_is_still_reported(): void
    {
        $this->expectException(InvalidStructure::class);

        $this->place(Text::make('A'), Row::make(Text::make('x'), View::make(ColumnBreak::make())));
    }

    /** @return array{list<list<string>>, int} */
    private function place(Node|Component ...$body): array
    {
        $b = new FakeBackend();
        $ctx = new LayoutContext(FontRegistry::withDefaults($b), Theme::default(), $b, \Quoin\OverflowMode::Clip, static function (string $w): void {
        });
        $paginator = new Paginator(new LayoutEngine($ctx), $ctx);
        $pages = Painter::paint($paginator->paginate(Document::make(Page::size(pt(300), pt(200))->margin(pt(10))->body(...$body))));

        return [
            array_map(
                static fn ($p): array => array_map(static fn (TextRun $r): string => $r->text . '@' . round($r->x), array_values(array_filter($p->ops, static fn (object $op): bool => $op instanceof TextRun))),
                $pages,
            ),
            $paginator->overflows[0] ?? 0,
        ];
    }
}
