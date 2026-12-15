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

    private string $alt = '';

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
        $e->styleName = 'equation';
        return $e;
    }

    public function math(): MathNode
    {
        return $this->math;
    }

    /**
     * What a tagged PDF gives a screen reader for the formula. Runs of whitespace are collapsed to one space.
     * Without it, or with a blank string, the formula's linear text is used, for example "x = (−b ± √(b² − 4ac))/(2a)".
     */
    public function alt(string $text): self
    {
        $clone = clone $this;
        $clone->alt = AltText::normalize($text);
        return $clone;
    }

    /** The alt text set with alt(), or an empty string for the default. */
    public function altText(): string
    {
        return $this->alt;
    }

    public function debugName(): string
    {
        return 'equation';
    }
}
