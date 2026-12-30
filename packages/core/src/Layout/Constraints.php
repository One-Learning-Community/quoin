<?php

declare(strict_types=1);

namespace Quoin\Layout;

/**
 * Space offered to a node. $height is what is left on the current page
 * (null = unbounded); $fresh means nothing has been placed above this node on
 * this page at any ancestor level; $definiteHeight is a stretch or explicit
 * height the node must fill (on a resumed slice too).
 *
 * A table cell sharing a page slice with its neighbors is also given $fill,
 * the outer height of the slice, which a box that breaks takes in full (so its
 * background and side borders reach the slice bottom), and $open, which says
 * the box's rows go on in the next slice, so it draws no bottom edge even if
 * its own content is done. $from says where the width comes from, when that isn't the node's own style.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final readonly class Constraints
{
    public bool $columnTop;
    public bool $pageTop;

    public function __construct(
        public float $width,
        public ?float $height,
        public bool $fresh = true,
        public ?float $definiteHeight = null,
        public ?float $fill = null,
        public bool $open = false,
        public ?WidthFrom $from = null,
        ?bool $columnTop = null,
        ?bool $pageTop = null,
    ) {
        $this->columnTop = $columnTop ?? $fresh;
        $this->pageTop = $pageTop ?? $fresh;
    }

    public function scaled(float $by): self
    {
        $size = static fn (?float $v): ?float => $v === null ? null : $v * $by;

        return new self($this->width * $by, $size($this->height), $this->fresh, $size($this->definiteHeight), $size($this->fill), $this->open, $this->from, $this->columnTop, $this->pageTop);
    }

    public function withWidth(float $width): self
    {
        return new self($width, $this->height, $this->fresh, $this->definiteHeight, $this->fill, $this->open, $this->from, $this->columnTop, $this->pageTop);
    }

    public function widthFrom(WidthFrom $from): self
    {
        return new self($this->width, $this->height, $this->fresh, $this->definiteHeight, $this->fill, $this->open, $from, $this->columnTop, $this->pageTop);
    }

    public function withHeight(?float $height): self
    {
        return new self($this->width, $height, $this->fresh, $this->definiteHeight, $this->fill, $this->open, $this->from, $this->columnTop, $this->pageTop);
    }

    public function withFresh(bool $fresh): self
    {
        return new self($this->width, $this->height, $fresh, $this->definiteHeight, $this->fill, $this->open, $this->from, $this->columnTop, $this->pageTop);
    }

    public function unbounded(): self
    {
        return $this->withHeight(null);
    }
}
