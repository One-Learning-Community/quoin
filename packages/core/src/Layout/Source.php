<?php

declare(strict_types=1);

namespace Quoin\Layout;

use Quoin\Node;
use Quoin\Style\{ComputedStyle, Style};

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
        /** What Page::fitContent() scaled it by: $style has the final sizes, and those on the node itself are the full ones. */
        public float $scale = 1.0,
    ) {
    }

    /** The style of a span in this text, at its final size. */
    public function span(Style $own): ComputedStyle
    {
        return $this->scale === 1.0 ? $this->style->child($own) : $this->style->scaled(1 / $this->scale)->child($own)->scaled($this->scale);
    }

    public function at(CellPlace $place): self
    {
        return new self($this->node, $this->style, $this->path, $this->resumed, $this->unfinished, $place, $this->scale);
    }
}
