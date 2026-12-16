<?php

declare(strict_types=1);

namespace Quoin\Tests\Node;

use PHPUnit\Framework\TestCase;
use Quoin\Exception\InvalidArgument;
use Quoin\Span;
use Quoin\Style\Style;

final class SpanTest extends TestCase
{
    public function test_link_builds_a_linked_span(): void
    {
        $span = Span::link('Docs', ' https://example.com ', Style::make(fontWeight: 700));

        self::assertSame('https://example.com', $span->href);
        self::assertSame('Docs', $span->text);
        self::assertSame(700, $span->style->fontWeight);
    }

    public function test_link_without_a_style_has_the_empty_style(): void
    {
        self::assertEquals(Style::none(), Span::link('a', '#x')->style);
    }

    public function test_link_rejects_a_bad_address(): void
    {
        $this->expectException(InvalidArgument::class);
        Span::link('x', 'javascript:alert(1)');
    }
}
