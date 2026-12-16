<?php

declare(strict_types=1);

namespace Quoin\Concerns;

use Quoin\Exception\InvalidValue;
use Quoin\Style\{Align, BorderStyle, Style, TextAlign};
use Quoin\Support\{Check, EnumValue, StyleArgs};
use Quoin\Value\{Auto, Color, Edges, Length, Percent};

/**
 * Immutable style modifiers: each returns a modified clone.
 */
trait HasStyle
{
    // Private state in this trait is prefixed `quoin` so it can't clash with a decorator's own properties.
    private ?Style $quoinStyle = null;
    private ?string $quoinStyleName = null;

    public function style(): Style
    {
        return $this->quoinStyle ?? Style::none(); // Style is immutable, so nodes without one share an empty one
    }

    public function styleName(): ?string
    {
        return $this->quoinStyleName;
    }

    /**
     * Whether width and height must be above zero: true for content that is drawn at a size, such as an image.
     *
     * @internal
     */
    protected function sizesNeedArea(): bool
    {
        return false;
    }

    protected function withStyle(Style $patch): static
    {
        $clone = clone $this;
        $clone->quoinStyle = $this->style()->merge($patch);
        return $clone;
    }

    public function width(Length|Percent|Auto $v): static
    {
        Check::size($v, StyleArgs::setterName(static::class, 'width'), $this->sizesNeedArea());
        return $this->withStyle(new Style(width: $v));
    }

    public function height(Length|Percent|Auto $v): static
    {
        Check::size($v, StyleArgs::setterName(static::class, 'height'), $this->sizesNeedArea());
        return $this->withStyle(new Style(height: $v));
    }

    public function minWidth(Length|Percent $v): static
    {
        Check::size($v, StyleArgs::setterName(static::class, 'minWidth'));
        return $this->withStyle(new Style(minWidth: $v));
    }

    public function maxWidth(Length|Percent $v): static
    {
        Check::size($v, StyleArgs::setterName(static::class, 'maxWidth'));
        return $this->withStyle(new Style(maxWidth: $v));
    }

    public function minHeight(Length|Percent $v): static
    {
        Check::size($v, StyleArgs::setterName(static::class, 'minHeight'));
        return $this->withStyle(new Style(minHeight: $v));
    }

    public function maxHeight(Length|Percent $v): static
    {
        Check::size($v, StyleArgs::setterName(static::class, 'maxHeight'));
        return $this->withStyle(new Style(maxHeight: $v));
    }

    public function padding(Length|Edges ...$v): static
    {
        return $this->withStyle(new Style(padding: Check::edges(StyleArgs::edges($v), StyleArgs::setterName(static::class, 'padding'))));
    }

    public function margin(Length|Edges ...$v): static
    {
        return $this->withStyle(new Style(margin: StyleArgs::edges($v)));
    }

    /** @throws \Quoin\Exception\InvalidValue for a $style string that is not a border style */
    public function border(Length $width, Color|string|null $color = null, BorderStyle|string|null $style = null): static
    {
        $style = $style === null ? null : EnumValue::from(BorderStyle::class, $style, StyleArgs::setterName(static::class, 'border'));
        Check::size($width, StyleArgs::setterName(static::class, 'border'));
        return $this->withStyle(new Style(borderWidth: Edges::all($width), borderColor: $color === null ? null : StyleArgs::color($color), borderStyle: $style));
    }

    public function borderWidth(Edges|Length $v): static
    {
        $edges = $v instanceof Edges ? $v : Edges::all($v);
        return $this->withStyle(new Style(borderWidth: Check::edges($edges, StyleArgs::setterName(static::class, 'borderWidth'))));
    }

    public function borderColor(Color|string $c): static
    {
        return $this->withStyle(new Style(borderColor: StyleArgs::color($c)));
    }

    public function radius(Length $v): static
    {
        Check::size($v, StyleArgs::setterName(static::class, 'radius'));
        return $this->withStyle(new Style(radius: $v));
    }

    public function background(Color|string $c): static
    {
        return $this->withStyle(new Style(background: StyleArgs::color($c)));
    }

    public function opacity(float $v): static
    {
        Check::range($v, 0.0, 1.0, StyleArgs::setterName(static::class, 'opacity'));
        return $this->withStyle(new Style(opacity: $v));
    }

    public function grow(float $v = 1): static
    {
        Check::nonNegative($v, StyleArgs::setterName(static::class, 'grow'));
        return $this->withStyle(new Style(grow: $v));
    }

    public function shrink(float $v = 1): static
    {
        Check::nonNegative($v, StyleArgs::setterName(static::class, 'shrink'));
        return $this->withStyle(new Style(shrink: $v));
    }

    public function basis(Length|Percent|Auto $v): static
    {
        Check::size($v, StyleArgs::setterName(static::class, 'basis'));
        return $this->withStyle(new Style(basis: $v));
    }

    /** @throws \Quoin\Exception\InvalidValue for a string that is not an alignment */
    public function alignSelf(Align|string $v): static
    {
        $v = EnumValue::from(Align::class, $v, StyleArgs::setterName(static::class, 'alignSelf'));
        return $this->withStyle(new Style(alignSelf: $v));
    }

    public function font(string $family): static
    {
        return $this->withStyle(new Style(fontFamily: $family));
    }

    public function size(Length $v): static
    {
        Check::size($v, StyleArgs::setterName(static::class, 'size'), true);
        return $this->withStyle(new Style(fontSize: $v));
    }

    public function weight(int $v): static
    {
        return $this->withStyle(new Style(fontWeight: $v));
    }

    public function bold(bool $on = true): static
    {
        return $this->withStyle(new Style(fontWeight: $on ? 700 : 400));
    }

    public function italic(bool $on = true): static
    {
        return $this->withStyle(new Style(italic: $on));
    }

    public function color(Color|string $c): static
    {
        return $this->withStyle(new Style(color: StyleArgs::color($c)));
    }

    public function lineHeight(float $v): static
    {
        Check::positive($v, StyleArgs::setterName(static::class, 'lineHeight'));
        return $this->withStyle(new Style(lineHeight: $v));
    }

    public function letterSpacing(Length $v): static
    {
        return $this->withStyle(new Style(letterSpacing: $v));
    }

    /** @throws \Quoin\Exception\InvalidValue for a string that is not a text alignment */
    public function textAlign(TextAlign|string $v): static
    {
        $v = EnumValue::from(TextAlign::class, $v, StyleArgs::setterName(static::class, 'textAlign'));
        return $this->withStyle(new Style(textAlign: $v));
    }

    public function left(): static
    {
        return $this->textAlign(TextAlign::Left);
    }

    public function center(): static
    {
        return $this->textAlign(TextAlign::Center);
    }

    public function right(): static
    {
        return $this->textAlign(TextAlign::Right);
    }

    public function justifyText(): static
    {
        return $this->textAlign(TextAlign::Justify);
    }

    public function underline(bool $on = true): static
    {
        return $this->withStyle(new Style(underline: $on));
    }

    public function strike(bool $on = true): static
    {
        return $this->withStyle(new Style(strike: $on));
    }

    public function keepTogether(bool $on = true): static
    {
        return $this->withStyle(new Style(keepTogether: $on));
    }

    /**
     * Adds an entry to the PDF's bookmarks panel that jumps to this block.
     * Headings get one automatically; pass false to turn that off.
     *
     * @param int|null $level nesting depth from 1; null keeps a heading's own level, or 1
     */
    public function bookmark(string|false $title, ?int $level = null): static
    {
        if ($level !== null && $level < 1) {
            throw \Quoin\Exception\InvalidValue::for('bookmark level', (string) $level)->because('levels start at 1');
        }
        return $this->withStyle(new Style(bookmark: $title === false ? '' : $title, bookmarkLevel: $level));
    }

    /** Lists this heading in a table of contents; pass false to leave it out. */
    public function toc(bool $on = true): static
    {
        return $this->withStyle(new Style(toc: $on));
    }

    public function keepWithNext(bool $on = true): static
    {
        return $this->withStyle(new Style(keepWithNext: $on));
    }

    public function breakBefore(bool $on = true): static
    {
        return $this->withStyle(new Style(breakBefore: $on));
    }

    public function breakAfter(bool $on = true): static
    {
        return $this->withStyle(new Style(breakAfter: $on));
    }

    public function minLines(int $n): static
    {
        Check::intRange($n, 1, PHP_INT_MAX, StyleArgs::setterName(static::class, 'minLines'));
        return $this->withStyle(new Style(minLines: $n));
    }

    /**
     * A string is a theme style name resolved at layout time; a Style merges immediately.
     */
    public function apply(Style|string $style): static
    {
        if (is_string($style)) {
            $clone = clone $this;
            $clone->quoinStyleName = $style;
            return $clone;
        }
        return $this->withStyle($style);
    }

    /**
     * @param array<string, string|int|float|bool|object> $attrs
     */
    public function attributes(array $attrs): static
    {
        $style = Style::fromAttributes($attrs);
        if ($this->sizesNeedArea()) {
            foreach (['width', 'height'] as $name) {
                if ($style->$name !== null) {
                    try {
                        Check::size($style->$name, $name, true);
                    } catch (InvalidValue $e) {
                        throw $e->withContext($name);
                    }
                }
            }
        }
        return $this->withStyle($style);
    }
}
