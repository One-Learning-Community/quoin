<?php

declare(strict_types=1);

namespace Quoin\Layout;

use Quoin\Style\ComputedStyle;

/**
 * Where a table cell lies, for an exporter that writes a table of its own: its column, and the row it starts in.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final readonly class CellPlace
{
    public function __construct(
        /** Where its column starts in the table, whatever border and padding its row has. */
        public float $column,
        public ComputedStyle $row,
        /** Whether the row's top edge shows here, and its bottom edge: not where a row goes on over a page. */
        public bool $first,
        public bool $last,
    ) {
    }
}
