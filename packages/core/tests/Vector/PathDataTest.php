<?php

declare(strict_types=1);

namespace Quoin\Tests\Vector;

use Quoin\Vector\{PathData, SvgDocument};
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PathDataTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function compact(): iterable
    {
        yield 'arc flags run together' => ['M15 12a3 3 0 11-6 0 3 3 0 016 0z', 'M15 12a3 3 0 1 1 -6 0 3 3 0 0 1 6 0z'];
        yield 'arc flags against a decimal' => ['M1 1A2 2 0 01.5.5', 'M1 1A2 2 0 0 1 .5 .5'];
        yield 'a second decimal point' => ['M.5.5l1.25.75', 'M.5 .5l1.25 .75'];
        yield 'plus signs' => ['M1+2L3+4', 'M1 +2L3 +4'];
        yield 'minus signs' => ['M1-2l.5-.5-3-4', 'M1 -2l.5 -.5 -3 -4'];
        yield 'exponents' => ['M1e-3.5L1.5E+2.5', 'M1e-3 .5L1.5E+2 .5'];
    }

    #[DataProvider('compact')]
    public function test_compact_numbers_are_spaced(string $given, string $expected): void
    {
        self::assertSame($expected, PathData::spaced($given));
        self::assertSame($expected, PathData::spaced($expected));
    }

    public function test_plain_paths_are_left_as_they_are(): void
    {
        foreach (['M0,0 L10,-5 H3 V.5 Z', "M 1 2\n a3,3 0 1,1 -6,0 z", 'M1e-5 2', '', 'not a path'] as $d) {
            self::assertSame($d, PathData::spaced($d));
        }
    }

    public function test_documents_are_parsed_with_spaced_paths_and_points(): void
    {
        $xml = SvgDocument::parse('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 9 9"><path d="M1 1a1 1 0 011 1"/><polygon points="1-2 .5.5"/></svg>')->xml;
        self::assertStringContainsString('d="M1 1a1 1 0 0 1 1 1"', $xml);
        self::assertStringContainsString('points="1 -2 .5 .5"', $xml);
    }
}
