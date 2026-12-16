<?php

declare(strict_types=1);

namespace Quoin\Value;

/**
 * The line drawn between the columns of a ColumnFlow.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final readonly class ColumnRule
{
    public function __construct(
        public float $width,
        public Color $color,
    ) {
    }
}
