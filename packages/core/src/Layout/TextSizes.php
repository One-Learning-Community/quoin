<?php

declare(strict_types=1);

namespace Quoin\Layout;

use Quoin\{Document, Equation, Node, Page, Text};
use Quoin\Paint\{Clip, Opacity, PageNumberSlot, Tagged, TextRun, TocSlot};
use Quoin\Style\{ComputedStyle, PageThemes, StyleResolver, Theme};
use Quoin\Tree\{Region, TreeVisitor, TreeWalker, Visit};

/**
 * The font sizes in a page's body or in one node, for the smallest text fitContent() may leave.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class TextSizes implements TreeVisitor
{
    private float $least = INF;
    private Region $region = Region::Body;

    private function __construct(private readonly float $from, private readonly Theme $theme)
    {
    }

    /** The smallest size that is $from points or more, or null when all the text is smaller. */
    public static function least(Page $page, float $from, StyleResolver|PageThemes $styles, Theme $theme): ?float
    {
        $sizes = new self($from, $theme);
        (new TreeWalker($styles))->walk(Document::make($page), $sizes);

        return is_finite($sizes->least) ? $sizes->least : null;
    }

    /** The same for one node of a body, under a parent in this style. */
    public static function leastIn(Node $node, ComputedStyle $parent, float $from, StyleResolver $styles, Theme $theme): ?float
    {
        $sizes = new self($from, $theme);
        (new TreeWalker($styles))->walkNode($node, $parent, $theme, $sizes);

        return is_finite($sizes->least) ? $sizes->least : null;
    }

    /** Whether text in the fragment that is $from points or more goes below that at this scale. */
    public static function tooSmall(Fragment $f, float $from, float $scale): bool
    {
        $small = static function (array $ops) use (&$small, $from, $scale): bool {
            foreach ($ops as $op) {
                if ($op instanceof Clip || $op instanceof Opacity || $op instanceof Tagged ? $small($op->ops) : (($op instanceof TextRun || $op instanceof PageNumberSlot || $op instanceof TocSlot) && $op->size >= $from && $op->size * $scale < $from - 0.001)) {
                    return true;
                }
            }

            return false;
        };

        return $small([...$f->ops(), ...$f->slots()]) || array_any($f->children(), static fn (array $child): bool => self::tooSmall($child['fragment'], $from, $scale));
    }

    public function enter(Node $node, ComputedStyle $style, Visit $at): bool
    {
        if ($this->region !== Region::Body) {
            return false;
        }
        if ($node instanceof Equation) {
            $this->add($style->fontSize);
        }
        if ($node instanceof Text) {
            foreach ($node->spanList() as $span) {
                if (trim($span->text) !== '' || $span->math !== null) {
                    $this->add($style->child($this->theme->spanStyle($span))->fontSize);
                }
            }
        }

        return true;
    }

    private function add(float $size): void
    {
        if ($size >= $this->from) {
            $this->least = min($this->least, $size);
        }
    }

    public function leave(Node $node, ComputedStyle $style, Visit $at): void
    {
    }

    public function enterPage(Page $page, int $index): void
    {
    }

    public function leavePage(Page $page, int $index): void
    {
    }

    public function enterRegion(Region $region, ComputedStyle $root): void
    {
        $this->region = $region;
    }

    public function leaveRegion(Region $region): void
    {
    }
}
