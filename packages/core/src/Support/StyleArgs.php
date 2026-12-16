<?php

declare(strict_types=1);

namespace Quoin\Support;

use Quoin\Exception\InvalidArgument;
use Quoin\Value\{Color, Edges, Length};

/**
 * Argument helpers for the style setters. They live here, not in the traits, so a class that
 * uses a trait cannot override one by declaring a method of the same name.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class StyleArgs
{
    /** The setter's name for a message, such as "View::opacity()". */
    public static function setterName(string $class, string $method): string
    {
        $at = strrpos($class, '\\');
        return ($at === false ? $class : substr($class, $at + 1)) . '::' . $method . '()';
    }

    /** @param array<Length|Edges> $v */
    public static function edges(array $v): Edges
    {
        $v = array_values($v);
        if (count($v) === 1 && $v[0] instanceof Edges) {
            return $v[0];
        }
        $lengths = [];
        foreach ($v as $item) {
            if (!$item instanceof Length) {
                throw new InvalidArgument('Pass one Edges or 1-4 Lengths.');
            }
            $lengths[] = $item;
        }
        if ($lengths === [] || count($lengths) > 4) {
            throw new InvalidArgument('Pass one Edges or 1-4 Lengths.');
        }
        return Edges::of(...$lengths);
    }

    public static function color(Color|string $c): Color
    {
        return $c instanceof Color ? $c : Color::parse($c);
    }
}
