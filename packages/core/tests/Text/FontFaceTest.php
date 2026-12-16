<?php

declare(strict_types=1);

namespace Quoin\Tests\Text;

use PHPUnit\Framework\TestCase;
use Quoin\Exception\InvalidValue;
use Quoin\Text\FontFace;

final class FontFaceTest extends TestCase
{
    public function test_rejects_weight_out_of_range(): void
    {
        foreach ([0, 1001, -400] as $weight) {
            try {
                new FontFace('X', '/x.ttf', $weight);
                self::fail("Expected InvalidValue for weight $weight");
            } catch (InvalidValue) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function test_accepts_the_range_ends(): void
    {
        self::assertSame(1, (new FontFace('X', '/x.ttf', 1))->weight);
        self::assertSame(1000, (new FontFace('X', '/x.ttf', 1000))->weight);
    }
}
