<?php

declare(strict_types=1);

namespace Quoin;

use Quoin\Concerns\NameRules;
use Quoin\Decorator\Badge;
use Phactorial\Math;
use Phactorial\Node\Node as MathNode;
use Quoin\Exception\InvalidArgument;
use Quoin\Exception\InvalidValue;
use Quoin\Paint\Link as PaintLink;
use Quoin\Style\Style;
use Quoin\Support\AltText;

final readonly class Span
{
    /** The link address, trimmed; null for none. */
    public ?string $href;

    /**
     * Build spans with {@see self::text()}, {@see self::link()}, {@see self::code()}, {@see self::badge()},
     * {@see self::math()} and {@see self::break()}.
     *
     * @internal
     */
    public function __construct(
        public string $text,
        public Style $style = new Style(),
        ?string $href = null,
        public bool $lineBreak = false,
        /**
         * A theme style the span takes first; $style is the span's own overrides on top of it.
         *
         * @internal
         */
        public ?string $styleName = null,
        /**
         * The style the span's named style sits on: what was set outside it (so the named style wins over it, and $style wins over both).
         *
         * @internal
         */
        public ?Style $base = null,
        /**
         * An inline equation, set in text style among the words; $text is empty then. Build it with {@see self::math()}.
         *
         * @internal
         */
        public ?MathNode $math = null,
        /**
         * For an inline equation: the alt text set with alt(). Read it with altText().
         *
         * @internal
         */
        public ?string $mathAlt = null,
    ) {
        // The same checks as Link::to(); the address is kept as markup trims it.
        $this->href = $href === null ? null : PaintLink::checked($href, 'Span');
    }

    public static function text(string $text, ?Style $style = null): self
    {
        return new self($text, $style ?? Style::none());
    }

    /**
     * Text that links to $href: http, https, mailto, tel or a #fragment address, trimmed.
     *
     * @throws InvalidValue for any other address, or one with a NUL, CR or LF in it
     */
    public static function link(string $text, string $href, ?Style $style = null): self
    {
        return new self($text, $style ?? Style::none(), $href);
    }

    /** Literal text in the theme's `code` style: the same span as `<code>` in markup and `<x-doc::code>` in Blade. */
    public static function code(string $text): self
    {
        return new self($text, Style::none(), null, false, 'code');
    }

    /**
     * A small rounded label inside running text, in the theme's `badge` and `badge.<tone>` styles (and `badge.<word>`
     * for each space-separated $variant word the theme defines): the block Badge's look, on the line. The label is
     * plain text and doesn't break across lines unless it is wider than the whole line. `badge.<tone>` must exist in the theme.
     */
    public static function badge(string $text, string $tone = 'neutral', ?string $variant = null): self
    {
        if (trim($text) === '') {
            throw new InvalidArgument('A badge needs a label.');
        }
        $names = 'badge badge.' . NameRules::tone($tone);
        if ($variant !== null) {
            foreach (NameRules::variants($variant, ['badge'], Badge::TONES) as $word) {
                $names .= " badge.$word?";
            }
        }
        return new self($text, Style::none(), null, false, $names);
    }

    /**
     * An equation inside running text, laid out in text style (compact: scripts and fractions at the size of a line)
     * with the math font. It sits on the line's baseline, takes the text's size and color, grows the line it is on,
     * and never breaks across lines. Parts are strings and nodes built with {@see Math}, tokenized as in Math::row().
     */
    public static function math(string|MathNode ...$parts): self
    {
        return new self('', Style::none(), math: Math::row(...$parts));
    }

    /**
     * The alt text of an equation made with {@see self::math()}: what a tagged PDF gives a screen reader for it.
     * Runs of whitespace are collapsed to one space. Without alt text the formula's linear text is used. An
     * empty string marks the formula decorative, which keeps it out of a tagged PDF's structure. null goes
     * back to never having been set.
     *
     * @throws \Quoin\Exception\InvalidArgument for a span that is not an equation
     */
    public function alt(?string $text): self
    {
        if ($this->math === null) {
            throw new InvalidArgument('Span::alt() is for an equation made with Span::math().');
        }
        return new self($this->text, $this->style, $this->href, $this->lineBreak, $this->styleName, $this->base, $this->math, $text === null ? null : AltText::normalize($text));
    }

    /** The alt text set with alt(): null when never set, an empty string when decorative. */
    public function altText(): ?string
    {
        return $this->mathAlt;
    }

    /** True after a blank alt(): the formula is deliberately decorative. */
    public function isDecorative(): bool
    {
        return $this->mathAlt === '';
    }

    public static function break(): self
    {
        return new self('', Style::none(), null, true);
    }
}
