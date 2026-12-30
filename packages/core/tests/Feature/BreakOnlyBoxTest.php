<?php

declare(strict_types=1);

namespace Quoin\Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Quoin\{Component, Document, Link, ListItem, ListNode, Node, Page, PageBreak, Text, View};
use Quoin\Decorator\{Callout, Card, Section};
use Quoin\Layout\{LayoutContext, LayoutEngine, Paginator};
use Quoin\Paint\{Painter, TextRun};
use Quoin\Style\Theme;
use Quoin\Tests\Support\FakeBackend;
use Quoin\Text\FontRegistry;
use function Quoin\pt;

/**
 * A page break that sits inside a component is honored once, wherever the component is: a box that holds
 * only a break must be recognized as such whether the break is written in it or rendered by a component in it.
 */
final class BreakOnlyBoxTest extends TestCase
{
    /** @return iterable<string, array{callable(): (Node|Component), bool}> boxes that hold only a page break, however it is written, and whether they take up no room of their own */
    public static function boxes(): iterable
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

        yield 'a View holding a Card holding a break' => [static fn (): Node => View::make(Card::make(PageBreak::make())), false];
        yield 'a View holding a Callout holding a break' => [static fn (): Node => View::make(Callout::make(PageBreak::make())), false];
        yield 'a View holding a Section holding a break' => [static fn (): Node => View::make(Section::make(PageBreak::make())), false];
        yield 'a View holding a component that renders a View with a break' => [static fn (): Node => View::make($wrapped), true];
        yield 'a View holding a component that renders a bare break' => [static fn (): Node => View::make($bare), true];
        yield 'a Link holding a component that renders a bare break' => [static fn (): Node => Link::to('https://example.com', $bare), true];
        yield 'a View holding a View holding a Card holding a break' => [static fn (): Node => View::make(View::make(Card::make(PageBreak::make()))), false];
        yield 'a Card holding a break' => [static fn (): Component => Card::make(PageBreak::make()), false];
    }

    /** @param callable(): (Node|Component) $box */
    #[DataProvider('plainBoxes')]
    public function test_a_break_in_a_component_is_honored_once(callable $box): void
    {
        self::assertSame([['A@10'], ['B@10']], $this->place(Text::make('A'), $box(), Text::make('B'))[0]);
    }

    /** A box with no padding or border adds nothing of its own, so two of them in a row are one break. */
    public function test_two_plain_component_breaks_in_a_row_are_one_break(): void
    {
        $bare = new class implements Component {
            public function render(): Node
            {
                return View::make(PageBreak::make());
            }
        };

        self::assertSame([['A@10'], ['B@10']], $this->place(Text::make('A'), View::make($bare), View::make($bare), Text::make('B'))[0]);
    }

    /** @return iterable<string, array{callable(): (Node|Component)}> the boxes that take up no room of their own */
    public static function plainBoxes(): iterable
    {
        foreach (self::boxes() as $name => [$box, $plain]) {
            if ($plain) {
                yield $name => [$box];
            }
        }
    }

    /** @param callable(): (Node|Component) $box */
    #[DataProvider('plainBoxes')]
    public function test_a_component_break_at_the_top_of_a_page_is_skipped(callable $box): void
    {
        self::assertSame([['B@10']], $this->place($box(), Text::make('B'))[0]);
    }

    /** A box with room of its own that holds only a break keeps that room where it was, as it always did, and the break comes after it. */
    public function test_a_padded_box_that_holds_only_a_break_stays_where_it_was(): void
    {
        foreach ([Card::make(PageBreak::make()), View::make(Card::make(PageBreak::make())), Callout::make(PageBreak::make())] as $box) {
            [$pages] = $this->place(Text::make('A'), $box, Text::make('B'));
            self::assertSame(['A@10'], $pages[0]);
            self::assertSame(['B@10'], $pages[count($pages) - 1]);
            self::assertCount(2, $pages);
        }
    }

    public function test_a_list_item_that_holds_only_a_break_ignores_it(): void
    {
        foreach ([
            ListNode::ordered('a1', PageBreak::make(), 'c3'),
            ListNode::unordered(ListItem::make('a1'), ListItem::make(PageBreak::make()), ListItem::make('c3')),
            ListNode::ordered('a1', ListItem::make(View::make(PageBreak::make())), 'c3'),
        ] as $list) {
            [$pages] = $this->place($list);
            self::assertCount(1, $pages);
            self::assertContains('a1@' . $this->bodyX($pages[0], 'a1'), $pages[0]);
            self::assertContains('c3@' . $this->bodyX($pages[0], 'c3'), $pages[0]);
        }
    }

    /**
     * A trailing box that holds only a break has no fragment of its own, so a keep chain ending in it must be read as
     * the same chain with the break written directly, wherever the page runs out.
     *
     * @return iterable<string, array{int, int, bool}>
     */
    public static function trailingBoxes(): iterable
    {
        foreach (range(7, 12) as $fill) {
            foreach (range(0, 4) as $variant) {
                foreach ([false, true] as $wrapped) {
                    yield "$fill lines, variant $variant" . ($wrapped ? ', in a box' : '') => [$fill, $variant, $wrapped];
                }
            }
        }
    }

    #[DataProvider('trailingBoxes')]
    public function test_a_keep_chain_before_a_trailing_break_only_box_lays_out_as_with_the_break_directly(int $fill, int $variant, bool $wrapped): void
    {
        $build = static function (bool $direct) use ($fill, $variant, $wrapped): Node {
            $brk = static fn (bool $keep): Node => $direct ? PageBreak::make() : ($keep ? View::make(PageBreak::make())->keepWithNext() : View::make(PageBreak::make()));
            $kids = [];
            for ($i = 0; $i < $fill; $i++) {
                $kids[] = Text::make("f$i");
            }
            $kids[] = Text::make('head')->keepWithNext();
            if ($variant >= 1) {
                $kids[] = Text::make('x');
            }
            if ($variant === 2) {
                $kids[] = Text::make('y')->keepWithNext();
            }
            if ($variant === 3) {
                $kids[] = Text::make('z')->keepWithNext();
            }
            $kids[] = $brk($variant >= 3);
            $box = View::make(...$kids);

            return $wrapped ? View::make($box) : $box;
        };

        self::assertSame(
            $this->place(Text::make('intro'), $build(true), Text::make('B')),
            $this->place(Text::make('intro'), $build(false), Text::make('B')),
        );
    }

    /** @param list<string> $texts */
    private function bodyX(array $texts, string $label): string
    {
        foreach ($texts as $t) {
            if (str_starts_with($t, $label . '@')) {
                return substr($t, strlen($label) + 1);
            }
        }

        return '?';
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
