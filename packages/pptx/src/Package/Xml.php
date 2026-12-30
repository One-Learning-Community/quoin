<?php

declare(strict_types=1);

namespace Quoin\Pptx\Package;

use Quoin\Value\Color;

/**
 * DrawingML pieces; lengths are given in points.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class Xml
{
    public const string HEAD = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    public const string NS = 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"';
    /** The group every slide, layout and master keeps its shapes in. */
    public const string ROOT_GROUP = '<p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>';

    public static function esc(string $s): string
    {
        // XML 1.0 has no way to write most control characters.
        $s = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s) ?? '';

        return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    public static function emu(float $pt): int
    {
        return (int) round($pt * 12700);
    }

    public static function fill(?Color $c): string
    {
        if ($c === null || $c->isTransparent()) {
            return '<a:noFill/>';
        }
        [$r, $g, $b] = array_map(static fn (float $v): int => (int) round($v * 255), array_slice($c->toUnitRgb(), 0, 3));
        $alpha = $c->isOpaque() ? '' : sprintf('<a:alpha val="%d"/>', (int) round($c->alpha * 100000));

        if ($c->role !== null) {
            return '<a:solidFill><a:schemeClr val="' . $c->role . '">' . $alpha . '</a:schemeClr></a:solidFill>';
        }

        return sprintf('<a:solidFill><a:srgbClr val="%02X%02X%02X">%s</a:srgbClr></a:solidFill>', $r, $g, $b, $alpha);
    }

    /**
     * @param ?string $dash a preset such as dash or sysDot
     * @param string $tag a:ln, or a:lnL and the like in a table cell
     */
    public static function line(?Color $c, float $width, ?string $dash = null, string $tag = 'a:ln'): string
    {
        if ($c === null || $width <= 0.0) {
            return "<$tag w=\"0\"><a:noFill/></$tag>";
        }

        return sprintf('<%1$s w="%2$d">%3$s%4$s</%1$s>', $tag, self::emu($width), self::fill($c), $dash === null ? '' : '<a:prstDash val="' . $dash . '"/>');
    }

    public static function xfrm(float $x, float $y, float $w, float $h, string $tag = 'a:xfrm'): string
    {
        return sprintf('<%1$s><a:off x="%2$d" y="%3$d"/><a:ext cx="%4$d" cy="%5$d"/></%1$s>', $tag, self::emu($x), self::emu($y), max(0, self::emu($w)), max(0, self::emu($h)));
    }

    /** The shapes with every color and picture in them faded to $opacity. */
    public static function fade(string $xml, float $opacity): string
    {
        if ($opacity >= 1.0) {
            return $xml;
        }
        $share = static fn (?string $now): int => (int) round((float) ($now ?? 100000) * max(0.0, $opacity));
        $xml = preg_replace_callback('~(<a:(?:srgbClr|schemeClr) val="\w+">)(?:<a:alpha val="(\d+)"/>)?~', static fn (array $m): string => $m[1] . '<a:alpha val="' . $share($m[2] ?? null) . '"/>', $xml) ?? $xml;

        return preg_replace_callback('~(<a:blip r:embed="[^"]*">)(?:<a:alphaModFix amt="(\d+)"/>)?~', static fn (array $m): string => $m[1] . '<a:alphaModFix amt="' . $share($m[2] ?? null) . '"/>', $xml) ?? $xml;
    }

    /** A group's place, with its children's coordinates left as the slide's own. */
    public static function groupXfrm(float $x, float $y, float $w, float $h): string
    {
        return sprintf('<a:xfrm><a:off x="%1$d" y="%2$d"/><a:ext cx="%3$d" cy="%4$d"/><a:chOff x="%1$d" y="%2$d"/><a:chExt cx="%3$d" cy="%4$d"/></a:xfrm>', self::emu($x), self::emu($y), max(0, self::emu($w)), max(0, self::emu($h)));
    }

    /** A rectangle's geometry; the radius is a share of the shorter side, at most half. */
    public static function geometry(float $w, float $h, float $radius): string
    {
        $side = min($w, $h);
        if ($radius <= 0.0 || $side <= 0.0) {
            return '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>';
        }

        return sprintf('<a:prstGeom prst="roundRect"><a:avLst><a:gd name="adj" fmla="val %d"/></a:avLst></a:prstGeom>', (int) round(min(0.5, $radius / $side) * 100000));
    }
}
