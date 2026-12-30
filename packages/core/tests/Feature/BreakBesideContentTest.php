<?php

declare(strict_types=1);

namespace Quoin\Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Quoin\{Column, ColumnBreak, ColumnFlow, Document, ListNode, Node, Page, PageBreak, Row, Table, TableCell, Text, View};
use Quoin\Exception\InvalidStructure;
use Quoin\Layout\{LayoutContext, LayoutEngine, Paginator};
use Quoin\Paint\{PageDisplayList, Painter, TextRun};
use Quoin\Style\Theme;
use Quoin\Tests\Support\{FakeBackend, LayoutHarness};
use Quoin\Text\FontRegistry;
use function Quoin\pt;

/** A page break in a column beside other content: in a row or a table cell. What follows it is never lost. */
final class BreakBesideContentTest extends TestCase
{
    /** @var list<string> */
    private array $warnings = [];

    /** @return iterable<string, array{list<Node>, list<list<string>>}> */
    public static function breaks(): iterable
    {
        $two = static fn (): View => Column::make(Text::make('before'), PageBreak::make(), Text::make('after'));
        $tail = static fn (): Text => Text::make('tail');
        $split = [['before', 'side'], ['after', 'tail']];

        yield 'in a row' => [[Row::make($two(), 'side'), $tail()], $split];
        yield 'in a row in a row' => [[Row::make(Column::make(Row::make($two())), 'side'), $tail()], $split];
        yield 'in both columns' => [[Row::make($two(), $two()), $tail()], [['before', 'before'], ['after', 'after', 'tail']]];
        yield 'twice' => [
            [Row::make(Column::make(Text::make('one'), PageBreak::make(), Text::make('two'), PageBreak::make(), Text::make('three')), 'side'), $tail()],
            [['one', 'side'], ['two'], ['three', 'tail']],
        ];
        yield 'breakBefore()' => [[Row::make(Column::make(Text::make('before'), Text::make('after')->breakBefore()), 'side'), $tail()], $split];
        yield 'breakAfter()' => [[Row::make(Column::make(Text::make('before')->breakAfter(), Text::make('after')), 'side'), $tail()], $split];
        yield 'in a list in a row' => [[Row::make(ListNode::unordered($two()), 'side'), $tail()], [['•', 'before', 'side'], ['after', 'tail']]];
        yield 'last in its column' => [[Row::make(Column::make(Text::make('before'), PageBreak::make()), 'side'), $tail()], [['before', 'side', 'tail']]];
        yield 'first in its column' => [
            [Text::make('intro'), Row::make(Column::make(PageBreak::make(), Text::make('after')), 'side'), $tail()],
            [['intro'], ['after', 'side', 'tail']],
        ];
        yield 'first in its column, at the top of a page' => [[Row::make(Column::make(PageBreak::make(), Text::make('after')), 'side')], [['after', 'side']]];
        yield 'in the first line of a wrapping row' => [
            [Row::make($two()->width(pt(100)), Text::make('side')->width(pt(100)), Text::make('line2')->width(pt(100)))->wrap()],
            [['before', 'side'], ['after', 'line2']],
        ];
        yield 'in a second line, first in its column' => [
            [Row::make(Text::make('one')->width(pt(150)), Column::make(PageBreak::make(), Text::make('two'))->width(pt(150)))->wrap()],
            [['one'], ['two']],
        ];
        yield 'in a row kept together' => [[Text::make('intro'), Row::make($two(), 'side')->keepTogether()], [['intro'], ['before', 'side'], ['after']]];
        yield 'in a row with a min-height' => [[Row::make($two(), 'side')->minHeight(pt(60)), $tail()], $split];

        yield 'in a cell' => [[Table::make()->row(TableCell::make($two()), 'side')->row('r2', 'r2b')], [['before', 'side'], ['after', 'r2', 'r2b']]];
        yield 'in a cell, under a header' => [
            [Table::make()->head('H1', 'H2')->row(TableCell::make($two()), 'side')],
            [['H1', 'H2', 'before', 'side'], ['H1', 'H2', 'after']],
        ];
        yield 'first in a cell, under a header' => [
            [Table::make()->head('H1', 'H2')->row('r1', 'r1b')->row(TableCell::make(Column::make(PageBreak::make(), Text::make('after'))), 'side')],
            [['H1', 'H2', 'r1', 'r1b'], ['H1', 'H2', 'after', 'side']],
        ];
        yield 'in a row in a cell' => [[Table::make()->row(TableCell::make(Row::make($two())), 'side')], [['before', 'side'], ['after']]];

        // Where the content has to stay on one page, the break is left out and its content is not.
        yield 'in a row with a height' => [[Row::make($two(), 'side')->height(pt(80)), $tail()], [['before', 'after', 'side', 'tail']]];
        yield 'in a row with a max-height' => [[Row::make($two(), 'side')->maxHeight(pt(80)), $tail()], [['before', 'after', 'side', 'tail']]];
        yield 'in a row in a box with a height' => [[Column::make(Row::make($two(), 'side'))->height(pt(80)), $tail()], [['before', 'side', 'after', 'tail']]];
        yield 'in a header cell' => [[Table::make()->head(TableCell::make($two()), 'H')->row('r1', 'r1b')], [['before', 'after', 'H', 'r1', 'r1b']]];
        yield 'in a cell that spans rows' => [
            [Table::make()->row(TableCell::make($two())->rowspan(2), 'side')->row('r2')->row('r3', 'r3b')],
            [['side', 'r2', 'r3', 'r3b', 'before', 'after']],
        ];
        yield 'beside a cell that spans rows' => [
            [Table::make()->row(TableCell::make('span')->rowspan(2), TableCell::make($two()))->row('r2')],
            [['before', 'after', 'r2', 'span']],
        ];
    }

    /**
     * @param list<Node> $body
     * @param list<list<string>> $pages
     */
    #[DataProvider('breaks')]
    public function test_nothing_after_the_break_is_lost(array $body, array $pages): void
    {
        $sorted = static function (array $page): array {
            sort($page);
            return $page;
        };
        self::assertSame(array_map($sorted, $pages), array_map($sorted, $this->pages(self::page()->body(...$body))));
    }

    public function test_the_boxes_beside_a_break_are_as_tall_as_each_other(): void
    {
        $row = Row::make(
            Column::make(Text::make('a'), PageBreak::make(), Text::make('b'))->background('#eeeeee'),
            Column::make(Text::make('c'), Text::make('d'), Text::make('e'))->background('#dddddd'),
        );
        $f = (new LayoutHarness())->layout($row, 200, 300)->fragment;
        self::assertNotNull($f);
        [$left, $right] = $f->children();
        self::assertGreaterThan(0.0, $right['fragment']->height);
        self::assertEqualsWithDelta($right['fragment']->height, $left['fragment']->height, 0.001);
    }

    public function test_a_break_that_is_left_out_is_reported(): void
    {
        $two = Column::make(Text::make('before'), PageBreak::make(), Text::make('after'));
        $this->pages(self::page()->body(Row::make($two, 'side')->height(pt(80))));
        self::assertCount(1, $this->warnings);
        self::assertStringContainsString('page break in content that stays on one page', $this->warnings[0]);

        $this->pages(self::page()->body(Row::make($two, 'side')));
        self::assertSame([], $this->warnings);
    }

    /** @return iterable<string, array{list<Node>, bool}> */
    public static function startsWithBreak(): iterable
    {
        $tall = static fn (): Text => Text::make(str_repeat('word ', 400));
        yield 'a column in a row' => [[Text::make('intro'), Row::make(Column::make(PageBreak::make(), Text::make('x')), 'y')], false];
        yield 'a column' => [[Text::make('intro'), Column::make(PageBreak::make(), Text::make('x'))], false];
        yield 'a column in a column' => [[Text::make('intro'), Column::make(Column::make(PageBreak::make(), Text::make('x')))], false];
        yield 'a cell' => [[Text::make('intro'), Table::make()->row(TableCell::make(Column::make(PageBreak::make(), Text::make('x'))), 'y')], false];
        yield 'breakBefore() in a column' => [[Text::make('intro'), Column::make(Text::make('x')->breakBefore())], false];
        yield 'a column flow' => [[Text::make('intro'), ColumnFlow::make(PageBreak::make(), Text::make('b'))], false];
        yield 'too tall after a break' => [[Text::make('intro'), Column::make(PageBreak::make(), $tall())], true];
        yield 'too tall beside a break' => [[Text::make('intro'), Row::make(Column::make(PageBreak::make(), $tall()), 'y')], true];
    }

    /** @param list<Node> $body */
    #[DataProvider('startsWithBreak')]
    public function test_a_break_at_the_start_of_a_box_is_not_a_page_that_ran_out_of_room(array $body, bool $ranOut): void
    {
        $b = new FakeBackend();
        $ctx = new LayoutContext(FontRegistry::withDefaults($b), Theme::default(), $b, \Quoin\OverflowMode::Throw, static function (string $w): void {
        });
        $paginator = new Paginator(new LayoutEngine($ctx), $ctx);
        $pages = Painter::paint($paginator->paginate(Document::make(self::page()->body(...$body))));
        self::assertSame($ranOut, $paginator->overflows[0] > 0);
        self::assertGreaterThanOrEqual(2, count($pages));
        self::assertSame(['intro'], array_map(static fn (TextRun $r): string => $r->text, array_values(array_filter($pages[0]->ops, static fn (object $op): bool => $op instanceof TextRun))));
    }

    public function test_a_break_that_keeps_a_heading_from_its_follower_is_not_a_page_that_ran_out_of_room(): void
    {
        $b = new FakeBackend();
        $ctx = new LayoutContext(FontRegistry::withDefaults($b), Theme::default(), $b, \Quoin\OverflowMode::Throw, static function (string $w): void {
        });
        $paginator = new Paginator(new LayoutEngine($ctx), $ctx);
        $pages = Painter::paint($paginator->paginate(Document::make(self::page()->body(
            Text::make('intro'),
            Text::make('head')->keepWithNext(),
            Column::make(PageBreak::make(), Text::make('x')),
        ))));
        self::assertSame(0, $paginator->overflows[0]);
        self::assertGreaterThanOrEqual(2, count($pages));
    }

    /** @param list<Node> $content */
    #[DataProvider('pageBreaksStartingAColumn')]
    public function test_a_page_break_at_the_start_of_a_column_in_a_flow_starts_a_new_page(array $content): void
    {
        $flow = ColumnFlow::make(Text::make('a'), Column::make(...$content), Text::make('c'))->columns(2);
        $pages = $this->pages(self::page()->body($flow));
        self::assertCount(2, $pages);
        self::assertSame(['a'], $pages[0]);
        self::assertContains('b', $pages[1]);
    }

    /** @return iterable<string, array{list<Node>}> */
    public static function pageBreaksStartingAColumn(): iterable
    {
        yield 'PageBreak' => [[PageBreak::make(), Text::make('b')]];
        yield 'breakBefore()' => [[Text::make('b')->breakBefore()]];
    }

    public function test_a_break_in_a_page_header_and_footer_keeps_the_rest(): void
    {
        $two = static fn (string $a, string $b): array => [Text::make($a), PageBreak::make(), Text::make($b)];
        $texts = $this->pages(self::page()->header(...$two('h1', 'h2'))->footer(...$two('f1', 'f2'))->body(Text::make('body')));
        self::assertCount(1, $texts);
        sort($texts[0]);
        self::assertSame(['body', 'f1', 'f2', 'h1', 'h2'], $texts[0]);
    }

    public function test_a_page_with_fit_content_refuses_a_break_in_a_row(): void
    {
        $this->expectException(InvalidStructure::class);
        $this->pages(self::page()->fitContent(0.5)->body(Row::make(Column::make(Text::make('a'), PageBreak::make(), Text::make('b')), 'c')));
    }

    public function test_a_page_with_fit_content_refuses_a_break_below_other_content(): void
    {
        $this->expectException(InvalidStructure::class);
        $this->pages(self::page()->fitContent(0.5)->body(Text::make('intro'), Column::make(PageBreak::make(), Text::make('x'))));
    }

    private static function page(): Page
    {
        return Page::size(pt(300), pt(200))->margin(pt(10));
    }

    /** @return list<list<string>> the texts on each page */
    private function pages(Page $page): array
    {
        $this->warnings = [];
        $b = new FakeBackend();
        $ctx = new LayoutContext(FontRegistry::withDefaults($b), Theme::default(), $b, \Quoin\OverflowMode::Throw, function (string $w): void {
            $this->warnings[] = $w;
        });
        return array_map(
            static fn (PageDisplayList $p): array => array_map(static fn (TextRun $r): string => $r->text, array_values(array_filter($p->ops, static fn (object $op): bool => $op instanceof TextRun))),
            Painter::paint((new Paginator(new LayoutEngine($ctx), $ctx))->paginate(Document::make($page))),
        );
    }
}
