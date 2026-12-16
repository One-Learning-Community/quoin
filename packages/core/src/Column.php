<?php

declare(strict_types=1);

namespace Quoin;

use Quoin\Style\Direction;

final class Column
{
    private function __construct()
    {
    }

    public static function make(Node|Component|string ...$children): View
    {
        return View::make(...$children)->direction(Direction::Column);
    }
}
