<?php

declare(strict_types=1);

namespace Quoin\Tests\Feature;

use PHPUnit\Framework\TestCase;
use Quoin\{Component, Document, Node, Page, Text, View};
use Quoin\Decorator\{Card, Section};
use Quoin\Layout\{LayoutContext, LayoutEngine, Paginator};
use Quoin\Style\Theme;
use Quoin\Tests\Support\FakeBackend;
use Quoin\Text\FontRegistry;
use function Quoin\pt;

/**
 * Looking at whether a box holds only a break renders the component at its end. A box that spans several
 * pages is asked on each of them, and must not render that component again each time.
 */
final class BreakOnlyRenderCountTest extends TestCase
{
    public function test_a_view_that_spans_pages_renders_its_last_component_once(): void
    {
        [$renders, $pages] = $this->laidOut(static fn (Component $c): array => [View::make(...self::lines(40), ...[$c])]);

        self::assertGreaterThan(2, $pages);
        self::assertSame(1, $renders);
    }

    public function test_a_card_that_spans_pages_renders_its_last_component_once(): void
    {
        [$renders, $pages] = $this->laidOut(static fn (Component $c): array => [Card::make(...self::lines(25), ...[$c])]);

        self::assertGreaterThan(2, $pages);
        self::assertSame(1, $renders);
    }

    public function test_a_section_that_spans_pages_renders_its_last_component_once(): void
    {
        [$renders, $pages] = $this->laidOut(static fn (Component $c): array => [...self::lines(8), Section::make(...[...self::lines(10), $c])]);

        self::assertSame(2, $pages);
        self::assertSame(1, $renders);
    }

    public function test_a_box_that_moves_to_the_next_page_renders_its_last_component_once(): void
    {
        [$renders, $pages] = $this->laidOut(static fn (Component $c): array => [...self::lines(10), View::make(Text::make('a'), $c)->keepTogether()]);

        self::assertSame(1, $pages);
        self::assertSame(1, $renders);
    }

    /** @return list<Text> */
    private static function lines(int $n): array
    {
        return array_map(static fn (int $i): Text => Text::make("L$i"), range(1, $n));
    }

    /**
     * @param callable(Component): list<Node|Component> $body
     * @return array{int, int} how many times the component was rendered, and the number of pages
     */
    private function laidOut(callable $body): array
    {
        $component = new class implements Component {
            public int $renders = 0;

            public function render(): Node
            {
                $this->renders++;

                return Text::make('C');
            }
        };
        $b = new FakeBackend();
        $ctx = new LayoutContext(FontRegistry::withDefaults($b), Theme::default(), $b, \Quoin\OverflowMode::Clip, static function (string $w): void {
        });
        $pages = (new Paginator(new LayoutEngine($ctx), $ctx))->paginate(Document::make(Page::size(pt(300), pt(200))->margin(pt(10))->body(...$body($component))));

        return [$component->renders, count($pages)];
    }
}
