<?php

declare(strict_types=1);

namespace Quoin;

use Quoin\Concerns\HasStyle;
use Quoin\Support\AltText;
use Phactorial\Math;
use Phactorial\Node\Node as MathNode;

/**
 * A displayed equation, set on a line of its own. It takes the text's size and color and is laid out in
 * display style with the math font; characters in it stay text in the PDF. It never splits across pages
 * and, wider than its box, overflows rather than breaking. Align it with text-align (left by default).
 */
final class Equation implements Styled
{
    use HasStyle;

    private ?string $alt = null;

    private function __construct(private readonly MathNode $math)
    {
    }

    /**
     * A formula from strings and nodes built with {@see Math}. Strings are tokenized as in Math::row(); a single
     * node is the formula itself.
     */
    public static function of(string|MathNode ...$parts): self
    {
        $e = new self(Math::row(...$parts));
        $e->quoinStyleName = 'equation';
        return $e;
    }

    /** @internal */
    public function math(): MathNode
    {
        return $this->math;
    }

    /**
     * What a tagged PDF gives a screen reader for the formula. Runs of whitespace are collapsed to one space.
     * Without alt text the formula's linear text is used, for example "x = (−b ± √(b² − 4ac))/(2a)". An empty
     * string marks the formula decorative, which keeps it out of a tagged PDF's structure. null goes back to
     * never having been set.
     */
    public function alt(?string $text): self
    {
        $clone = clone $this;
        $clone->alt = $text === null ? null : AltText::normalize($text);
        return $clone;
    }

    /** The alt text set with alt(): null when never set, an empty string when decorative. */
    public function altText(): ?string
    {
        return $this->alt;
    }

    /** True after a blank alt(): the formula is deliberately decorative. */
    public function isDecorative(): bool
    {
        return $this->alt === '';
    }

    public function debugName(): string
    {
        return 'equation';
    }
}
