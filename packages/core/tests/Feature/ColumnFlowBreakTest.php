<?php

declare(strict_types=1);

namespace Quoin\Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Quoin\{Column, ColumnBreak, ColumnFlow, Document, Node, Page, PageBreak, Row, Table, TableCell, Text};
use Quoin\Layout\{LayoutContext, LayoutEngine, Paginator};
use Quoin\Paint\{Painter, TextRun};
use Quoin\Style\Theme;
use Quoin\Tests\Support\FakeBackend;
use Quoin\Text\FontRegistry;
use function Quoin\pt;

/**
 * A break at the start of a nested box acts as the same break would directly in the flow or body at that spot.
 * Each case lays out the nested form and the direct form and compares where every text lands.
 */
final class ColumnFlowBreakTest extends TestCase
{
    /**
     * Ways to write "a break, then b": [nested, direct]. A direct form is a list of siblings.
     *
     * @return iterable<string, array{callable(): list<Node>, callable(): list<Node>, bool}>
     */
    public static function forms(): iterable
    {
        yield 'PageBreak' => [
            static fn (): array => [Column::make(PageBreak::make(), Text::make('b'))],
            static fn (): array => [PageBreak::make(), Text::make('b')],
            false,
        ];
        yield 'ColumnBreak' => [
            static fn (): array => [Column::make(ColumnBreak::make(), Text::make('b'))],
            static fn (): array => [ColumnBreak::make(), Text::make('b')],
            true,
        ];
        yield 'breakBefore()' => [
            static fn (): array => [Column::make(Text::make('b'))->breakBefore()],
            static fn (): array => [PageBreak::make(), Text::make('b')],
            false,
        ];
        yield 'PageBreak in a Row item' => [
            static fn (): array => [Row::make(Column::make(PageBreak::make(), Text::make('b')), Text::make('side'))],
            static fn (): array => [PageBreak::make(), Row::make(Text::make('b'), Text::make('side'))],
            false,
        ];
        yield 'PageBreak in a table cell' => [
            static fn (): array => [Table::make()->columns('1fr 1fr')->row(Column::make(PageBreak::make(), Text::make('b')), 'side')],
            static fn (): array => [PageBreak::make(), Table::make()->columns('1fr 1fr')->row('b', 'side')],
            false,
        ];
        yield 'PageBreak, two boxes deep' => [
            static fn (): array => [Column::make(Column::make(PageBreak::make(), Text::make('b')))],
            static fn (): array => [PageBreak::make(), Text::make('b')],
            false,
        ];
        yield 'ColumnBreak, two boxes deep' => [
            static fn (): array => [Column::make(Column::make(ColumnBreak::make(), Text::make('b')))],
            static fn (): array => [ColumnBreak::make(), Text::make('b')],
            true,
        ];
        yield 'breakBefore(), two boxes deep' => [
            static fn (): array => [Column::make(Column::make(Text::make('b'))->breakBefore())],
            static fn (): array => [PageBreak::make(), Text::make('b')],
            false,
        ];
    }

    /**
     * Where the break sits in the flow: a builder from the break's form to the flow's children.
     *
     * @return array<string, array{\Closure, int}>
     */
    private static function spots(): array
    {
        return [
            'first in column 1' => [static fn (array $x): array => $x, 2],
            'mid column' => [static fn (array $x): array => [Text::make('a'), ...$x, Text::make('c')], 2],
            'top of column 2' => [static fn (array $x): array => [Text::make('a'), ColumnBreak::make(), ...$x, Text::make('c')], 2],
            'top of column 3' => [static fn (array $x): array => [Text::make('a'), ColumnBreak::make(), Text::make('a2'), ColumnBreak::make(), ...$x, Text::make('c')], 3],
            'after a heading kept with it' => [static fn (array $x): array => [Text::make('a'), Text::make('head')->keepWithNext(), ...$x, Text::make('c')], 2],
            'after a heading, 3 columns' => [static fn (array $x): array => [Text::make('a'), Text::make('head')->keepWithNext(), ...$x, Text::make('c')], 3],
        ];
    }

    /** @return iterable<string, array{callable(): list<Node>, callable(): list<Node>, callable(list<Node>): list<Node>, int, bool}> */
    public static function flowCases(): iterable
    {
        foreach (self::forms() as $formName => [$nested, $direct, $isColumn]) {
            foreach (self::spots() as $spotName => [$wrap, $columns]) {
                foreach ([false, true] as $midPage) {
                    yield sprintf('%s, %s, %s', $formName, $spotName, $midPage ? 'flow mid-page' : 'flow at the top of the page') => [
                        $nested, $direct, $wrap, $columns, $midPage,
                    ];
                }
            }
        }
    }

    /**
     * @param callable(): list<Node> $nested
     * @param callable(): list<Node> $direct
     * @param callable(list<Node>): list<Node> $wrap
     */
    #[DataProvider('flowCases')]
    public function test_a_break_at_the_start_of_a_box_in_a_flow_lays_out_as_the_same_break_directly(callable $nested, callable $direct, callable $wrap, int $columns, bool $midPage): void
    {
        $build = static function (callable $form) use ($wrap, $columns, $midPage): array {
            $flow = ColumnFlow::make(...$wrap($form()))->columns($columns);

            return $midPage ? [Text::make('intro'), $flow] : [$flow];
        };
        [$nestedPages, $nestedOverflows] = $this->place(...$build($nested));
        [$directPages, $directOverflows] = $this->place(...$build($direct));

        self::assertSame($directPages, $nestedPages);
        self::assertSame($directOverflows, $nestedOverflows);
        self::assertSame(0, $nestedOverflows, 'a break is not a page that ran out of room');
    }

    /** @return iterable<string, array{callable(): list<Node>, callable(): list<Node>}> */
    public static function pageCases(): iterable
    {
        foreach (self::forms() as $name => [$nested, $direct, $isColumn]) {
            if ($isColumn) {
                continue;
            }
            yield $name => [$nested, $direct];
        }
    }

    /**
     * @param callable(): list<Node> $nested
     * @param callable(): list<Node> $direct
     */
    #[DataProvider('pageCases')]
    public function test_a_break_at_the_start_of_a_box_after_a_kept_heading_lays_out_as_the_same_break_directly(callable $nested, callable $direct): void
    {
        $build = static fn (callable $form): array => [Text::make('intro'), Text::make('head')->keepWithNext(), ...$form()];
        [$nestedPages, $nestedOverflows] = $this->place(...$build($nested));
        [$directPages, $directOverflows] = $this->place(...$build($direct));

        self::assertSame($directPages, $nestedPages);
        self::assertSame($directOverflows, $nestedOverflows);
        self::assertSame(0, $nestedOverflows);
    }

    public function test_a_column_break_at_the_start_of_a_column_in_a_flow_moves_to_the_next_column(): void
    {
        $flow = ColumnFlow::make(Text::make('a'), Column::make(ColumnBreak::make(), Text::make('b')), Text::make('c'))->columns(2);
        [$pages] = $this->place($flow);
        self::assertCount(1, $pages);
        self::assertSame(['a@10', 'b@168', 'c@168'], $pages[0]);
    }

    public function test_a_column_break_at_the_start_of_a_column_in_a_flow_mid_page_moves_to_the_next_column(): void
    {
        $flow = ColumnFlow::make(Text::make('a'), Column::make(ColumnBreak::make(), Text::make('b')), Text::make('c'))->columns(2);
        [$pages, $overflows] = $this->place(Text::make('intro'), $flow);
        self::assertCount(1, $pages);
        self::assertSame(['intro@10', 'a@10', 'b@168', 'c@168'], $pages[0]);
        self::assertSame(0, $overflows);
    }

    public function test_a_page_break_at_the_top_of_a_later_column_starts_a_new_page(): void
    {
        $flow = ColumnFlow::make(Text::make('a'), ColumnBreak::make(), Column::make(PageBreak::make(), Text::make('b')))->columns(2);
        [$pages, $overflows] = $this->place($flow);
        self::assertSame([['a@10'], ['b@10']], $pages);
        self::assertSame(0, $overflows);
    }

    public function test_a_page_break_at_the_top_of_the_third_column_mid_page_starts_a_new_page(): void
    {
        $flow = ColumnFlow::make(Text::make('a'), ColumnBreak::make(), Column::make(PageBreak::make(), Text::make('b')))->columns(3);
        [$pages, $overflows] = $this->place(Text::make('intro'), $flow);
        self::assertSame([['intro@10', 'a@10'], ['b@10']], $pages);
        self::assertSame(0, $overflows);
    }

    public function test_a_flow_that_starts_with_a_column_break_is_not_a_page_that_ran_out_of_room(): void
    {
        foreach ([[ColumnBreak::make(), Text::make('b')], [Column::make(Column::make(ColumnBreak::make(), Text::make('b')))]] as $children) {
            [$pages, $overflows] = $this->place(Text::make('intro'), ColumnFlow::make(...$children)->columns(2));
            self::assertSame(0, $overflows);
            self::assertContains('b@10', array_pop($pages) ?? []);
        }
    }

    public function test_a_flow_that_is_too_tall_still_counts_as_overflow(): void
    {
        [, $overflows] = $this->place(ColumnFlow::make(Text::make(str_repeat('word ', 400)))->columns(2));
        self::assertGreaterThan(0, $overflows);
    }

    public function test_a_box_that_is_too_tall_after_a_break_still_counts_as_overflow(): void
    {
        $tall = Text::make(str_repeat('word ', 400));
        [, $overflows] = $this->place(Text::make('intro'), Text::make('head')->keepWithNext(), Column::make(PageBreak::make(), $tall));
        self::assertGreaterThan(0, $overflows);
        [, $overflows] = $this->place(Text::make('intro'), ColumnFlow::make(Text::make('a'), Column::make(PageBreak::make(), Text::make(str_repeat('word ', 400))))->columns(2));
        self::assertGreaterThan(0, $overflows);
    }

    /** @return iterable<string, array{callable(): list<Node>, callable(): list<Node>}> */
    public static function countCases(): iterable
    {
        $t = static fn (string $s): Text => Text::make($s);
        $fill = static fn (): array => [$t('k1'), $t('k2'), $t('k3'), $t('k4')];

        yield 'a row with a min-height' => [
            static fn (): array => [$t('k1q'), Row::make(Column::make(PageBreak::make(), $t('x')))->minHeight(pt(99))],
            static fn (): array => [$t('k1q'), PageBreak::make(), Row::make(Column::make($t('x')))->minHeight(pt(99))],
        ];
        yield 'a column with a min-height' => [
            static fn (): array => [$t('k1q'), Column::make(PageBreak::make(), $t('x'))->minHeight(pt(99))],
            static fn (): array => [$t('k1q'), PageBreak::make(), Column::make($t('x'))->minHeight(pt(99))],
        ];
        yield 'a column with a min-height, after a kept heading' => [
            static fn (): array => [$t('k1q'), $t('head')->keepWithNext(), Column::make(PageBreak::make(), $t('x'))->minHeight(pt(99))],
            static fn (): array => [$t('k1q'), $t('head')->keepWithNext(), PageBreak::make(), Column::make($t('x'))->minHeight(pt(99))],
        ];
        yield 'a column break in a column with a min-height in a flow' => [
            static fn (): array => [...$fill(), ColumnFlow::make(Column::make(ColumnBreak::make(), $t('x'))->minHeight(pt(53)))->columns(3)],
            static fn (): array => [...$fill(), ColumnFlow::make(ColumnBreak::make(), Column::make($t('x'))->minHeight(pt(53)))->columns(3)],
        ];
        $head = 'Header words that wrap onto several lines of the narrow column here';
        yield 'a table with a header taller than the room left' => [
            static fn (): array => [...$fill(), Table::make()->head($head)->row(TableCell::make(Column::make(PageBreak::make(), $t('x'))))],
            static fn (): array => [...$fill(), PageBreak::make(), Table::make()->head($head)->row('x')],
        ];
    }

    /**
     * @param callable(): list<Node> $nested
     * @param callable(): list<Node> $direct
     */
    #[DataProvider('countCases')]
    public function test_a_box_that_starts_with_a_break_but_does_not_fit_is_not_a_page_that_ran_out_of_room(callable $nested, callable $direct): void
    {
        self::assertSame($this->lay(...$direct()), $this->lay(...$nested()));
        self::assertSame([0], $this->lay(...$nested())['overflows']);
    }

    /** @return iterable<string, array{callable(): list<Node>, callable(): list<Node>}> */
    public static function breakOnly(): iterable
    {
        $t = static fn (string $s): Text => Text::make($s);

        foreach (['at the top of a page' => false, 'mid-page' => true] as $where => $mid) {
            $lead = $mid ? [$t('x')] : [];
            $page = $mid ? [PageBreak::make()] : [];
            yield "a column $where" => [
                static fn (): array => [...$lead, Column::make(PageBreak::make()), $t('after')],
                static fn (): array => [...$lead, ...$page, $t('after')],
            ];
            yield "a column in a column $where" => [
                static fn (): array => [...$lead, Column::make(Column::make(PageBreak::make())), $t('after')],
                static fn (): array => [...$lead, ...$page, $t('after')],
            ];
            yield "a column with two breaks $where" => [
                static fn (): array => [...$lead, Column::make(PageBreak::make(), PageBreak::make()), $t('after')],
                static fn (): array => [...$lead, ...$page, $t('after')],
            ];
            yield "two boxes in a row $where" => [
                static fn (): array => [...$lead, Column::make(PageBreak::make()), Column::make(PageBreak::make(), $t('y')), $t('after')],
                static fn (): array => [...$lead, ...$page, $t('y'), $t('after')],
            ];
            // A row has no page to end: an item that holds only a break is left out, as the bare break in a row is.
            yield "a row item $where" => [
                static fn (): array => [...$lead, Row::make(Column::make(PageBreak::make())), $t('after')],
                static fn (): array => [...$lead, Row::make(PageBreak::make()), $t('after')],
            ];
            yield "a flow with a column break $where" => [
                static fn (): array => [...$lead, ColumnFlow::make(ColumnBreak::make()), $t('after')],
                static fn (): array => [...$lead, ...$page, $t('after')],
            ];
            yield "a table cell $where" => [
                static fn (): array => [...$lead, Table::make()->row(TableCell::make(PageBreak::make()), 'b')->row('c', 'd')],
                static fn (): array => [...$lead, ...$page, Table::make()->row('', 'b')->row('c', 'd')],
            ];
            yield "a column with breakAfter() $where" => [
                static fn (): array => [...$lead, Column::make(PageBreak::make())->breakAfter(), $t('after')],
                static fn (): array => [...$lead, ...$page, $t('after')],
            ];
        }
        yield 'a column last in the body' => [
            static fn (): array => [$t('x'), Column::make(PageBreak::make())],
            static fn (): array => [$t('x')],
        ];
        yield 'a column in a column last in the body' => [
            static fn (): array => [$t('x'), Column::make(Column::make(PageBreak::make()))],
            static fn (): array => [$t('x')],
        ];
        yield 'a column last in a box' => [
            static fn (): array => [$t('x'), Column::make($t('y'), Column::make(PageBreak::make())), $t('after')],
            static fn (): array => [$t('x'), $t('y'), PageBreak::make(), $t('after')],
        ];
    }

    /**
     * @param callable(): list<Node> $nested
     * @param callable(): list<Node> $direct
     */
    #[DataProvider('breakOnly')]
    public function test_a_box_that_holds_only_a_break_lays_out_as_the_same_break_directly(callable $nested, callable $direct): void
    {
        $got = $this->lay(...$nested());
        self::assertSame($this->lay(...$direct()), $got);
        self::assertSame([0], $got['overflows']);
    }

    /** @return array{pages: int, texts: list<string>, overflows: list<int>} */
    private function lay(Node ...$body): array
    {
        $b = new FakeBackend();
        $ctx = new LayoutContext(FontRegistry::withDefaults($b), Theme::default(), $b, \Quoin\OverflowMode::Clip, static function (string $w): void {
        });
        $paginator = new Paginator(new LayoutEngine($ctx), $ctx);
        $pages = Painter::paint($paginator->paginate(Document::make(Page::size(pt(212), pt(140))->margin(pt(19))->body(...$body))));
        $texts = [];
        foreach ($pages as $i => $p) {
            foreach ($p->ops as $op) {
                if ($op instanceof TextRun) {
                    $texts[] = sprintf('%d:%s@%s,%s', $i, $op->text, round($op->x, 2), round($op->baseline, 2));
                }
            }
        }

        return ['pages' => count($pages), 'texts' => $texts, 'overflows' => $paginator->overflows];
    }

    /** @return array{list<list<string>>, int} the texts on each page with their x, and the overflow count of the first page's body */
    private function place(Node ...$body): array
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
