<?php

declare(strict_types=1);

namespace Quoin\Style;

use Quoin\Decorator\DefaultStyles;
use Quoin\Exception\{InvalidArgument, InvalidValue};
use Quoin\Exception\UnknownAttribute;
use Quoin\Support\Suggest;
use Quoin\Value\{Color, Edges, Length};

use function Quoin\pt;

final class Theme
{
    /** The mono family used unless a theme names another. */
    public const string DEFAULT_MONO_FAMILY = 'Cousine';

    private const array HEADING_SIZES = [1 => 24.0, 2 => 18.0, 3 => 14.0, 4 => 12.0];

    /**
     * @param array<string, Style> $styles
     */
    public function __construct(
        public readonly string $fontFamily,
        public readonly Length $fontSize,
        public readonly int $fontWeight,
        public readonly Color $color,
        public readonly float $lineHeight,
        public readonly Edges $cellPadding,
        public readonly int $minLines,
        private readonly array $styles = [],
        /** The family the `monospace` font keyword resolves to. */
        public readonly string $monoFamily = self::DEFAULT_MONO_FAMILY,
        /** The code theme name code blocks use when they name none. */
        public readonly ?string $codeTheme = null,
    ) {
        self::assertValues($fontSize, $lineHeight, $fontWeight, $minLines, $styles);
        if (trim($monoFamily) === '' || strtolower(trim($monoFamily)) === 'monospace') {
            throw new InvalidArgument("The mono family must name a real font family, not '$monoFamily': the keyword `monospace` stands for it.");
        }
    }

    /**
     * The checks a theme and a theme override share; a null value is not set and passes.
     *
     * @param array<array-key, mixed> $styles
     * @internal
     */
    public static function assertValues(?Length $fontSize, ?float $lineHeight, ?int $fontWeight, ?int $minLines, array $styles): void
    {
        if ($fontSize !== null) {
            $fontSize->absolute('theme font size');
            if (!($fontSize->points > 0.0)) {
                throw InvalidValue::for('theme font size', (string) $fontSize)->because('it must be positive');
            }
        }
        if ($lineHeight !== null && !(is_finite($lineHeight) && $lineHeight > 0.0)) {
            throw InvalidValue::for('theme line height', InvalidValue::number($lineHeight))->because('it must be a finite number above 0');
        }
        if ($fontWeight !== null && ($fontWeight < 1 || $fontWeight > 1000)) {
            throw InvalidValue::for('theme font weight', (string) $fontWeight)->because('it must be a whole number from 1 to 1000');
        }
        if ($minLines !== null && $minLines < 1) {
            throw InvalidValue::for('theme min lines', (string) $minLines)->because('it must be 1 or more');
        }
        foreach ($styles as $name => $style) {
            if (!is_string($name) || $name === '') {
                throw InvalidValue::for('theme styles name', (string) $name)->because('styles must be keyed by a non-empty style name');
            }
            if (!$style instanceof Style) {
                throw InvalidValue::for('theme styles value', get_debug_type($style))->withContext('"' . $name . '"')->because('each entry in styles must be a Style');
            }
            self::assertStyleName($name);
        }
    }

    public static function default(): self
    {
        return new self(
            fontFamily: 'Inter',
            fontSize: pt(10),
            fontWeight: 400,
            color: Color::parse('slate-900'),
            lineHeight: 1.4,
            cellPadding: Edges::of(pt(4), pt(6)),
            minLines: 2,
        );
    }

    public function heading(int $level): Style
    {
        $size = self::HEADING_SIZES[$level]
            ?? throw new InvalidArgument(sprintf('Heading level must be 1-4, got %d.', $level));

        return Style::make(
            fontSize: pt($size),
            fontWeight: 700,
            margin: Edges::of(Length::zero(), Length::zero(), pt($size * 0.5), Length::zero()),
            keepWithNext: true,
        );
    }

    public function paragraph(): Style
    {
        return Style::make(margin: Edges::of(Length::zero(), Length::zero(), pt(6), Length::zero()));
    }

    /** Space after a top-level list: the paragraph's bottom margin. */
    public function list(): Style
    {
        return Style::make(margin: Edges::of(Length::zero(), Length::zero(), $this->paragraph()->margin->bottom ?? Length::zero(), Length::zero()));
    }

    /**
     * The style a span takes: its base (if any), its named style (if any), then its own overrides.
     *
     * @internal
     */
    public function spanStyle(\Quoin\Span $span): Style
    {
        if ($span->styleName === null) {
            return $span->style;
        }
        $named = $this->named($span->styleName);
        return ($span->base === null ? $named : $span->base->merge($named))->merge($span->style);
    }

    public function withStyle(string $name, Style $style): self
    {
        self::assertStyleName($name);
        $styles = $this->styles;
        $styles[$name] = $style;
        return $this->withStyles($styles);
    }

    /**
     * Rejects style names that could never be resolved.
     *
     * @internal
     */
    public static function assertStyleName(string $name): void
    {
        if (preg_match('/\s/', $name) === 1) {
            throw new InvalidArgument("Style name '$name' must not contain whitespace; it could never be resolved.");
        }
        if (str_contains($name, '?')) {
            throw new InvalidArgument("Style name '$name' must not contain '?'; it could never be resolved.");
        }
    }

    /**
     * This theme with an override applied: values replace, named styles merge
     * per name onto the style as this theme resolves it (theme style, else the
     * built-in default). An empty override returns this same theme.
     */
    public function withOverride(ThemeOverride $o): self
    {
        if ($o->isEmpty()) {
            return $this;
        }
        $theme = $this->with(
            fontFamily: $o->fontFamily,
            fontSize: $o->fontSize,
            fontWeight: $o->fontWeight,
            color: $o->color,
            lineHeight: $o->lineHeight,
            cellPadding: $o->cellPadding,
            minLines: $o->minLines,
            monoFamily: $o->monoFamily,
            codeTheme: $o->codeTheme,
        );
        foreach ($o->styles as $name => $style) {
            $known = isset($theme->styles[$name]) || DefaultStyles::get($name) !== null;
            $theme = $theme->withStyle($name, $known ? $theme->named($name)->merge($style) : $style);
        }
        return $theme;
    }

    /**
     * This theme with other colors where it still has the built-in ones: $text for the text, and what $map makes of each
     * color of a built-in named style. Colors the theme sets itself stay.
     *
     * @param \Closure(Color, string): Color $map takes the color and the style's name
     *
     * @internal
     */
    public function recolored(Color $text, \Closure $map): self
    {
        $styles = $this->styles;
        foreach (DefaultStyles::names() as $name) {
            $built = DefaultStyles::get($name) ?? new Style();
            $style = $this->styles[$name] ?? $built;
            $swap = static fn (?Color $now, ?Color $was): ?Color => $now !== null && $was !== null && (string) $now === (string) $was ? $map($now, $name) : $now;
            $colors = Style::make(color: $swap($style->color, $built->color), background: $swap($style->background, $built->background), borderColor: $swap($style->borderColor, $built->borderColor));
            $styles[$name] = $style->merge($colors);
        }
        $own = (string) $this->color !== (string) self::default()->color;

        return $this->with(color: $own ? null : $text)->withStyles($styles);
    }

    /**
     * One style or several, space-separated and merged left to right. Theme
     * styles shadow the built-in decorator defaults of the same name.
     */
    public function named(string $names): Style
    {
        $parts = preg_split('/\s+/', trim($names), -1, PREG_SPLIT_NO_EMPTY);
        if ($parts === false || $parts === []) {
            throw UnknownAttribute::for($names, null, 'style');
        }
        $merged = null;
        foreach ($parts as $name) {
            // A trailing "?" marks an optional name, which decorators use for variants: skipped when undefined.
            $optional = str_ends_with($name, '?');
            if ($optional) {
                $name = substr($name, 0, -1);
                if (!isset($this->styles[$name]) && DefaultStyles::get($name) === null) {
                    continue;
                }
            }
            $style = $this->styles[$name] ?? DefaultStyles::get($name)
                ?? throw UnknownAttribute::for($name, Suggest::closest($name, [
                    ...array_map(strval(...), array_keys($this->styles)),
                    ...DefaultStyles::names(),
                ]), 'style');
            $merged = $merged === null ? $style : $merged->merge($style);
        }
        return $merged ?? new Style();
    }

    public function with(
        ?string $fontFamily = null,
        ?Length $fontSize = null,
        ?int $fontWeight = null,
        ?Color $color = null,
        ?float $lineHeight = null,
        ?Edges $cellPadding = null,
        ?int $minLines = null,
        ?string $monoFamily = null,
        ?string $codeTheme = null,
    ): self {
        return new self(
            $fontFamily ?? $this->fontFamily,
            $fontSize ?? $this->fontSize,
            $fontWeight ?? $this->fontWeight,
            $color ?? $this->color,
            $lineHeight ?? $this->lineHeight,
            $cellPadding ?? $this->cellPadding,
            $minLines ?? $this->minLines,
            $this->styles,
            $monoFamily ?? $this->monoFamily,
            $codeTheme ?? $this->codeTheme,
        );
    }

    /**
     * @param array<string, Style> $styles
     */
    private function withStyles(array $styles): self
    {
        return new self(
            $this->fontFamily,
            $this->fontSize,
            $this->fontWeight,
            $this->color,
            $this->lineHeight,
            $this->cellPadding,
            $this->minLines,
            $styles,
            $this->monoFamily,
            $this->codeTheme,
        );
    }
}
