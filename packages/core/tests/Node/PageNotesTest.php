<?php

declare(strict_types=1);

namespace Quoin\Tests\Node;

use PHPUnit\Framework\TestCase;
use Quoin\Exception\InvalidValue;
use Quoin\Page;

final class PageNotesTest extends TestCase
{
    public function test_notes_and_the_slide_layout_are_set_on_a_copy(): void
    {
        $page = Page::a4();
        $with = $page->notes('a')->notes('b', 'c')->slideLayout('Title Slide');

        self::assertCount(3, $with->notesNodes());
        self::assertSame('Title Slide', $with->slideLayoutName());
        self::assertSame([], $page->notesNodes());
        self::assertNull($page->slideLayoutName());
    }

    public function test_a_blank_slide_layout_is_refused(): void
    {
        $this->expectException(InvalidValue::class);
        Page::a4()->slideLayout(' ');
    }
}
