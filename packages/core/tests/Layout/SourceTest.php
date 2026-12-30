<?php

declare(strict_types=1);

namespace Quoin\Tests\Layout;

use PHPUnit\Framework\TestCase;
use Quoin\Backend\DefaultBackend;
use Quoin\{Column, Document, OverflowMode, Page, Text};
use Quoin\Layout\{Fragment, LayoutContext, LayoutEngine, Paginator, PlacedPage, Source};
use Quoin\Style\Theme;
use Quoin\Text\{FontRegistry, FontSet};

use function Quoin\pt;

final class SourceTest extends TestCase
{
    public function test_fragments_name_their_node_and_say_how_a_split_one_continues(): void
    {
        $text = Text::make(str_repeat('word ', 60))->size(pt(20));
        $pages = self::layout(Document::make(Page::size(pt(300), pt(150))->margin(pt(10))->body(Column::make($text))), true);
        $sources = array_map(static fn (PlacedPage $p): array => array_values(array_filter(self::sources($p->layers[0]['fragment']), static fn (Source $s): bool => $s->node === $text)), $pages);

        self::assertGreaterThan(2, count($pages));
        foreach ($sources as $i => $found) {
            self::assertCount(1, $found);
            self::assertSame([$i > 0, $i < count($pages) - 1], [$found[0]->resumed, $found[0]->unfinished]);
            self::assertSame(20.0, $found[0]->style->fontSize);
            self::assertSame('page > body > column[0] > text[0]', $found[0]->path);
        }
    }

    public function test_nothing_is_kept_unless_asked(): void
    {
        [$page] = self::layout(Document::make(Page::a4()->body('x')), false);

        self::assertSame([], self::sources($page->layers[0]['fragment']));
    }

    /** @return list<PlacedPage> */
    private static function layout(Document $doc, bool $trace): array
    {
        $backend = DefaultBackend::make(false);
        $ctx = new LayoutContext(FontRegistry::fromSet(new FontSet(), $backend), Theme::default(), $backend, OverflowMode::Throw, null);
        $ctx->traceSources = $trace;

        return (new Paginator(new LayoutEngine($ctx), $ctx))->paginate($doc);
    }

    /** @return list<Source> */
    private static function sources(Fragment $f): array
    {
        $out = $f->source === null ? [] : [$f->source];
        foreach ($f->children() as $child) {
            array_push($out, ...self::sources($child['fragment']));
        }

        return $out;
    }
}
