<?php

declare(strict_types=1);

namespace Quoin\Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Quoin\{Column, ColumnFlow, Document, Node, Page, Row, Table, Text};
use Quoin\Layout\{LayoutContext, LayoutEngine, Paginator};
use Quoin\Paint\{Painter, TextRun};
use Quoin\Style\Theme;
use Quoin\Tests\Support\FakeBackend;
use Quoin\Text\FontRegistry;
use function Quoin\pt;

/**
 * Every column of a flow is a fresh start for its content, so a box that has to stay whole, or is too tall for
 * a column, is treated in column 2 as it is in column 1. No break is involved here.
 */
final class ColumnFlowFreshTest extends TestCase
{
    private static function words(int $n): Text
    {
        return Text::make(implode(' ', array_map(static fn (int $i): string => "w$i", range(1, $n))));
    }

    /** @return iterable<string, array{bool}> */
    public static function positions(): iterable
    {
        yield 'flow at the top of the page' => [false];
        yield 'flow mid-page' => [true];
    }

    /**
     * @param list<Node> $flow
     * @return list<Node>
     */
    private static function body(array $flow, bool $midPage): array
    {
        return $midPage ? [Text::make('intro'), ...$flow] : $flow;
    }

    /** @param list<list<string>> $xs */
    private function assertBothColumnsFilled(array $xs, int $pages, bool $midPage): void
    {
        self::assertCount($pages, $xs);
        foreach ($xs as $i => $page) {
            if ($midPage && $i === 0) {
                self::assertSame(['10'], $page);
                continue;
            }
            if ($i < $pages - 1) {
                self::assertContains('170', $page, "page $i fills column 2");
            }
        }
    }

    #[DataProvider('positions')]
    public function test_a_keep_together_column_taller_than_a_column_uses_both_columns_on_each_page(bool $midPage): void
    {
        $xs = $this->xs(...self::body([ColumnFlow::make(Column::make(self::words(400))->keepTogether())->columns(2)], $midPage));

        $this->assertBothColumnsFilled($xs, $midPage ? 5 : 4, $midPage);
    }

    #[DataProvider('positions')]
    public function test_a_keep_together_table_taller_than_a_column_uses_both_columns_on_each_page(bool $midPage): void
    {
        $table = Table::make()->columns('1fr');
        for ($i = 0; $i < 60; $i++) {
            $table = $table->row("r$i");
        }
        $xs = $this->xs(...self::body([ColumnFlow::make($table->keepTogether())->columns(2)], $midPage));

        $this->assertBothColumnsFilled($xs, $midPage ? 5 : 4, $midPage);
    }

    #[DataProvider('positions')]
    public function test_a_keep_together_row_taller_than_a_column_uses_both_columns_on_each_page(bool $midPage): void
    {
        $xs = $this->xs(...self::body([ColumnFlow::make(Row::make(self::words(120), self::words(120))->keepTogether())->columns(2)], $midPage));

        $this->assertBothColumnsFilled($xs, $midPage ? 3 : 2, $midPage);
    }

    public function test_a_fixed_height_block_too_tall_for_column_3_stays_in_column_3(): void
    {
        $tall = Column::make(Text::make('big'))->height(pt(250));
        [$pages] = $this->place(ColumnFlow::make(
            Column::make(Text::make('a'))->height(pt(170)),
            Column::make(Text::make('b'))->height(pt(170)),
            $tall,
            Text::make('z'),
        )->columns(3));

        self::assertSame(['a@10', 'b@120'], $pages[0]);
        self::assertSame(['z@10'], $pages[1]);
    }

    public function test_a_fixed_height_block_too_tall_for_column_3_mid_page_stays_in_column_3(): void
    {
        [$pages] = $this->place(Text::make('intro'), ColumnFlow::make(
            Column::make(Text::make('a'))->height(pt(170)),
            Column::make(Text::make('b'))->height(pt(170)),
            Column::make(Text::make('big'))->height(pt(250)),
            Text::make('z'),
        )->columns(3));

        self::assertSame(['intro@10'], $pages[0]);
        self::assertSame(['a@10', 'b@120'], $pages[1]);
        self::assertSame(['z@10'], $pages[2]);
    }

    public function test_a_table_row_taller_than_a_column_is_placed_in_column_2(): void
    {
        [$pages] = $this->place(ColumnFlow::make(
            Column::make(Text::make('a'))->height(pt(175)),
            Table::make()->columns('1fr')->row(Column::make(Text::make('cell'))->height(pt(260))),
            Text::make('z'),
        )->columns(2));

        self::assertSame(['a@10'], $pages[0]);
        self::assertSame(['z@10'], $pages[1]);
    }

    public function test_a_row_item_taller_than_a_column_is_placed_in_column_2(): void
    {
        [$pages] = $this->place(ColumnFlow::make(
            Column::make(Text::make('a'))->height(pt(175)),
            Row::make(Column::make(Text::make('r1'))->height(pt(260)), Text::make('r2')),
            Text::make('z'),
        )->columns(2));

        self::assertSame(['a@10', 'r2@180'], $pages[0]);
        self::assertSame(['z@10'], $pages[1]);
    }

    public function test_a_minimum_height_box_taller_than_a_column_is_placed_in_column_2(): void
    {
        [$pages] = $this->place(ColumnFlow::make(
            Text::make('a'),
            Column::make(Text::make('mh'))->minHeight(pt(250)),
            Text::make('z'),
        )->columns(2));

        self::assertSame(['a@10', 'mh@170'], $pages[0]);
        self::assertSame(['z@10'], $pages[1]);
    }

    /** @return list<list<string>> the distinct x of the texts on each page */
    private function xs(Node ...$body): array
    {
        return array_map(
            static fn (array $page): array => array_values(array_unique(array_map(static fn (string $t): string => substr($t, strrpos($t, '@') + 1), $page))),
            $this->place(...$body)[0],
        );
    }

    /** @return array{list<list<string>>, int} */
    private function place(Node ...$body): array
    {
        $b = new FakeBackend();
        $ctx = new LayoutContext(FontRegistry::withDefaults($b), Theme::default(), $b, \Quoin\OverflowMode::Clip, static function (string $w): void {
        });
        $paginator = new Paginator(new LayoutEngine($ctx), $ctx);
        $pages = Painter::paint($paginator->paginate(Document::make(Page::size(pt(300), pt(200))->margin(pt(10))->body(...$body))));

        return [
            array_map(
                static fn ($p): array => array_map(static fn (TextRun $r): string => $r->text . '@' . (int) (round($r->x / 10) * 10), array_values(array_filter($p->ops, static fn (object $op): bool => $op instanceof TextRun))),
                $pages,
            ),
            $paginator->overflows[0] ?? 0,
        ];
    }
}
