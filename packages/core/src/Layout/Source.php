<?php

declare(strict_types=1);

namespace Quoin\Layout;

use Quoin\Node;
use Quoin\Style\ComputedStyle;

/**
 * The node a fragment was laid out from, for an exporter that takes positions from the layout and content from the tree.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final readonly class Source
{
    public function __construct(
        public Node $node,
        public ComputedStyle $style,
        public string $path,
        /** The node started on an earlier page. */
        public bool $resumed,
        /** The node goes on over the next page. */
        public bool $unfinished,
        /** For a table cell, once it is in its row. */
        public ?CellPlace $place = null,
    ) {
    }

    public function at(CellPlace $place): self
    {
        return new self($this->node, $this->style, $this->path, $this->resumed, $this->unfinished, $place);
    }
}
