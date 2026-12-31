<?php

declare(strict_types=1);

namespace Quoin\Vector;

/**
 * SVG path data and point lists with a space between all numbers. Minifiers leave out what SVG doesn't need, as in
 * "a3 3 0 11-6 0" or ".5.5". php-pdf splits numbers only at spaces, commas and minus signs, and loses the minus.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class PathData
{
    private const string NUMBER = '[+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?';

    /** The same path, changed only where numbers run together in a way php-pdf misreads. */
    public static function spaced(string $d): string
    {
        // A second decimal point in a number, a sign right after one, or an arc, whose flags may need splitting.
        if (preg_match('/\.\d*(?:[eE][+-]?\d+)?\.|[\d.][+-]|[eE][+-]?\d+\.|[Aa]/', $d) !== 1) {
            return $d;
        }

        return (string) preg_replace_callback('/([MmLlHhVvCcSsQqTtAaZz])([^MmLlHhVvCcSsQqTtAaZz]*)/', static function (array $m): string {
            [$all, $command, $list] = $m;
            $numbers = $command === 'a' || $command === 'A' ? self::arcs($list) : self::numbers($list);
            $read = preg_split('/[\s,]+|(?<=[0-9.])-/', trim($list), -1, PREG_SPLIT_NO_EMPTY);

            return $numbers === [] || $numbers === $read ? $all : $command . implode(' ', $numbers);
        }, $d);
    }

    /** A point list, likewise; php-pdf splits these only at spaces and commas. */
    public static function spacedPoints(string $points): string
    {
        $numbers = self::numbers($points);

        return $numbers === preg_split('/[\s,]+/', trim($points), -1, PREG_SPLIT_NO_EMPTY) ? $points : implode(' ', $numbers);
    }

    /** @return list<string> */
    private static function numbers(string $list): array
    {
        preg_match_all('/' . self::NUMBER . '/', $list, $m);

        return $m[0];
    }

    /**
     * Seven values per arc, of which the fourth and fifth are flags: one digit each, with nothing needed after it.
     *
     * @return list<string>
     */
    private static function arcs(string $list): array
    {
        $n = '[\s,]*(' . self::NUMBER . ')';
        preg_match_all('/\G' . $n . $n . $n . '[\s,]*([01])[\s,]*([01])' . $n . $n . '/', $list, $m, PREG_SET_ORDER);
        $numbers = [];
        foreach ($m as $arc) {
            array_push($numbers, ...array_slice($arc, 1));
        }

        return $numbers;
    }
}
