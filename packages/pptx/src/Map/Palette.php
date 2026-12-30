<?php

declare(strict_types=1);

namespace Quoin\Pptx\Map;

use Quoin\Pptx\Package\{Template, Xml};
use Quoin\Style\Theme;
use Quoin\Value\Color;

/**
 * Colors on a slide. With a template, text and grays nobody chose a color for are the template's text color, and lighter
 * tints of it, so they suit a dark template as well as a light one. Colors the author chose stay. On a background the
 * author chose, the template's text color may not show, so the one of its dark and light colors that does is used.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class Palette
{
    /** How strong a tint of the text color stands in for each of Quoin's own grays. */
    private const array TINTS = [50 => 0.05, 100 => 0.08, 200 => 0.14, 300 => 0.25, 400 => 0.5, 500 => 0.65, 600 => 0.75, 700 => 0.85, 800 => 0.92, 900 => 1.0];

    /** @var array<string, Color> the theme colors of the slide being written */
    private array $colors;
    /** The text color of the slide being written, whose layout may swap the template's dark and light. */
    private ?Color $text;
    /** The author's background what is being written lies on, if any. */
    private ?Color $behind = null;

    public function __construct(private readonly ?Template $template)
    {
        $this->colors = $template->colors ?? [];
        $this->text = $this->colors['tx1'] ?? null;
    }

    /** The theme to lay out with: colors that are still Quoin's own become the template's. */
    public function theme(Theme $theme): Theme
    {
        $text = $this->template?->colors['tx1'] ?? null;
        if ($text === null) {
            return $theme;
        }
        $tints = [];
        foreach (self::TINTS as $shade => $tint) {
            $tints[(string) Color::named("slate-$shade")] = $text->withAlpha($tint);
        }

        // Code and badges keep their colors: highlighted code is made for its own background, and a highlight behind
        // text can't be see-through.
        return $theme->recolored($text, static fn (Color $c, string $style): Color => str_starts_with($style, 'code') || str_starts_with($style, 'badge') ? $c : $tints[(string) $c] ?? $c);
    }

    /** Takes the colors of the layout the next slide is on, and of its master. */
    public function useLayout(?string $name, bool $titled): void
    {
        if ($this->template !== null) {
            $layout = $this->template->layout($name, $titled);
            $this->colors = $layout['colors'];
            $own = preg_match('/ tx1="(\w+)"/', $layout['map'], $m) === 1 ? $this->colors[$m[1]] ?? null : null;
            $this->text = $own === null ? $this->colors['tx1'] ?? null : Color::role('tx1', $own);
        }
    }

    /**
     * Runs $write for what lies on $background; null, or one that lets what is under it through, changes nothing.
     *
     * @template T
     * @param \Closure(): T $write
     * @return T
     */
    public function on(?Color $background, \Closure $write): mixed
    {
        $outer = $this->behind;
        $this->cover($background);
        try {
            return $write();
        } finally {
            $this->behind = $outer;
        }
    }

    /** What is written from now on lies on $background. */
    public function cover(?Color $background): void
    {
        if ($background !== null && $background->alpha >= 0.5) {
            $this->behind = $this->ink($background);
        }
    }

    /** The color as drawn here, with the template's values for its accents. */
    public function ink(Color $c): Color
    {
        if ($this->template === null) {
            return $c->role === 'tx1' ? Color::rgb($c->r, $c->g, $c->b, $c->alpha) : $c;
        }
        if ($c->role === null) {
            return $c;
        }
        $drawn = ($c->role === 'tx1' ? $this->text : $this->colors[$c->role] ?? null) ?? $c;
        if ($c->role === 'tx1' && $this->behind !== null) {
            $dark = $this->colors['dk1'] ?? Color::black();
            $light = $this->colors['lt1'] ?? Color::white();
            $drawn = self::contrast($dark, $this->behind) >= self::contrast($light, $this->behind) ? $dark : $light;
        }

        return $drawn->withAlpha($c->alpha);
    }

    public function fill(?Color $c): string
    {
        return Xml::fill($c === null ? null : $this->ink($c));
    }

    /** As Xml::line(). */
    public function line(?Color $c, float $width, ?string $dash = null, string $tag = 'a:ln'): string
    {
        return Xml::line($c === null ? null : $this->ink($c), $width, $dash, $tag);
    }

    /** Whether $c can go behind text as a highlight. One can't be see-through, so a tint of the text color would hide the text. */
    public function highlights(?Color $c): bool
    {
        return $c !== null && !$c->isTransparent() && ($c->role !== 'tx1' || $c->alpha >= 0.5);
    }

    /** Whether a slide's title may be left in the color the template gives titles. */
    public function leavesTitle(Color $c): bool
    {
        return $this->template !== null && $c->role === 'tx1' && $c->isOpaque() && $this->behind === null;
    }

    /** The light color to put behind a QR code the template would make light on dark, which many scanners can't read. */
    public function plate(Color $code): ?Color
    {
        $light = $this->colors['lt1'] ?? null;

        return $light !== null && $code->role === 'tx1' && self::contrast($this->ink($code), Color::white()) < self::contrast($this->ink($code), Color::black()) ? $light : null;
    }

    /** The contrast ratio of WCAG 2. */
    private static function contrast(Color $a, Color $b): float
    {
        $light = static function (Color $c): float {
            [$r, $g, $b] = array_map(static fn (float $v): float => $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $c->toUnitRgb());

            return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
        };
        [$x, $y] = [$light($a), $light($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }
}
