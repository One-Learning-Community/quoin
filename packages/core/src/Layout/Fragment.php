<?php

declare(strict_types=1);

namespace Quoin\Layout;

use Quoin\Paint\{Op, PageNumberSlot, Tag, TocSlot};

/**
 * A laid-out box in local coordinates (top-left origin). Mutable only while
 * the layouter that created it builds it: once returned from layout() it is
 * immutable. Never mutate a fragment you did not create; the paginator
 * reuses header and footer fragments across pages.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class Fragment
{
    /** @var list<Op> */
    private array $ops = [];
    /** @var list<array{x: float, y: float, fragment: Fragment}> */
    private array $children = [];
    /** @var list<PageNumberSlot|TocSlot> */
    private array $slots = [];

    /** The node this box came from; set only when LayoutContext::$traceSources is on. */
    public ?Source $source = null;
    public ?float $opacity = null;
    /** Structure role for tagged PDF; set only when tagging. */
    public ?Tag $tag = null;
    /** @var ?array{float, float, float, float} local x, y, width, height */
    public ?array $clip = null;

    public function __construct(public float $width, public float $height)
    {
    }

    public function addOp(Op $op): void
    {
        $this->ops[] = $op;
    }

    public function addChild(float $x, float $y, Fragment $f): void
    {
        $this->children[] = ['x' => $x, 'y' => $y, 'fragment' => $f];
    }

    public function addSlot(PageNumberSlot|TocSlot $s): void
    {
        $this->slots[] = $s;
    }

    /**
     * Replaces the ops from index $from on, as when a painted line is regrouped for tagging.
     *
     * @param list<Op> $ops
     */
    public function replaceOpsFrom(int $from, array $ops): void
    {
        $this->ops = [...array_slice($this->ops, 0, $from), ...$ops];
    }

    /** @return list<Op> */
    public function ops(): array
    {
        return $this->ops;
    }

    /** @return list<array{x: float, y: float, fragment: Fragment}> */
    public function children(): array
    {
        return $this->children;
    }

    /** @return list<PageNumberSlot|TocSlot> */
    public function slots(): array
    {
        return $this->slots;
    }
}
