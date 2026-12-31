<?php

declare(strict_types=1);

namespace Quoin\Vector;

use Quoin\Paint\DrawSvg;
use Quoin\Text\SvgFonts;

/**
 * Draws an SVG into a page's SVG as the PDF draws it. php-pdf's SvgRenderer reads a part of SVG, and some of it its own
 * way; copying the source would show what a browser makes of it instead. So this reads the source the way that renderer
 * does and writes new shapes with every property spelled out, which also keeps the source's styles, ids and scripts out
 * of the page. The visual test holds the two together.
 *
 * Known differences, too rare to follow: a gradientTransform on a plain rect, and stroke widths under uneven scaling.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class EmbeddedSvg
{
    /** As in SvgRenderer: the most elements all <use> references in one drawing may copy. */
    private const int MAX_USE_COPIES = 50_000;
    private const array IDENTITY = [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];
    /** The color names SvgRenderer knows; it draws any other in black. */
    private const array COLORS = [
        'black' => '#000000', 'white' => '#ffffff', 'red' => '#ff0000', 'green' => '#008000', 'blue' => '#0000ff', 'gray' => '#808080',
        'silver' => '#c0c0c0', 'maroon' => '#800000', 'olive' => '#808000', 'lime' => '#00ff00', 'aqua' => '#00ffff', 'teal' => '#008080',
        'navy' => '#000080', 'fuchsia' => '#ff00ff', 'purple' => '#800080', 'yellow' => '#ffff00',
    ];

    private string $defs = '';
    private int $gradientCount = 0;
    /** @var array<string, \DOMElement> the drawing's gradients by id */
    private array $gradients = [];
    /** @var array<string, string> gradients already defined for this drawing: how they are used => id on the page */
    private array $defined = [];
    private float $alpha = 1.0;

    /** @param OutlinedText $text the page's own, so its glyphs are shared */
    public function __construct(private readonly OutlinedText $text, private readonly string $idPrefix)
    {
    }

    /** The gradient definitions that go with every draw() so far. */
    public function defs(): string
    {
        return $this->defs;
    }

    /** @param float $alpha the opacity around the drawing; a shape with its own opacity replaces it, as in the PDF */
    public function draw(DrawSvg $op, float $alpha): string
    {
        $dom = new \DOMDocument();
        // Checked when the document was parsed; without the namespace, elements are found by their plain names.
        $previous = libxml_use_internal_errors(true);
        $dom->loadXML((string) preg_replace('~\sxmlns="http://www\.w3\.org/2000/svg"~', '', $op->svg->xml), LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($dom->documentElement === null) {
            return '';
        }
        $root = $dom->documentElement;
        $this->alpha = $alpha;
        $this->defined = $this->gradients = [];
        self::applyStyleSheets($dom);
        self::resolveUses($dom);
        foreach (['linearGradient', 'radialGradient'] as $name) {
            foreach ($dom->getElementsByTagName($name) as $gradient) {
                if ($gradient->getAttribute('id') !== '') {
                    $this->gradients[$gradient->getAttribute('id')] = $gradient;
                }
            }
        }
        $body = $this->children($root, false, $op->fonts);
        if ($body === '') {
            return '';
        }
        [, , $w, $h] = $op->svg->viewBox;

        // User space starts at the op's corner, wherever the view box does. A PDF joins corners up to a miter of 10.
        return '<g transform="' . self::matrix([$op->width / $w, 0.0, 0.0, $op->height / $h, $op->x, $op->y]) . '" stroke-miterlimit="10">' . $body . '</g>';
    }

    private function children(\DOMElement $parent, bool $transformed, SvgFonts $fonts): string
    {
        $out = '';
        foreach ($parent->childNodes as $el) {
            if (!$el instanceof \DOMElement || $el->namespaceURI !== null) {
                continue;
            }
            $matrix = $el->hasAttribute('transform') ? self::parseTransform($el->getAttribute('transform')) : null;
            $inside = $transformed || $matrix !== null;
            $drawn = match ($el->nodeName) {
                'g' => $this->children($el, $inside, $fonts),
                'rect' => $this->rect($el, $inside),
                'circle' => $this->ellipse($el, self::length($el, 'r'), self::length($el, 'r')),
                'ellipse' => $this->ellipse($el, self::length($el, 'rx'), self::length($el, 'ry')),
                'line' => sprintf('<line x1="%s" y1="%s" x2="%s" y2="%s"%s/>', ...[...array_map(static fn (string $a): string => self::number(self::length($el, $a)), ['x1', 'y1', 'x2', 'y2']), $this->stroke($el, '#000')]),
                'polygon' => $this->polygon($el, true),
                'polyline' => $this->polygon($el, false),
                'path' => $el->getAttribute('d') === '' ? '' : '<path d="' . htmlspecialchars($el->getAttribute('d'), ENT_QUOTES | ENT_XML1) . '"' . $this->paint($el) . '/>',
                'text' => $this->text($el, $fonts),
                default => '',
            };
            $out .= $drawn === '' || $matrix === null || $matrix === self::IDENTITY ? $drawn : '<g transform="' . self::matrix($matrix) . "\">$drawn</g>";
        }

        return $out;
    }

    private function rect(\DOMElement $el, bool $transformed): string
    {
        [$x, $y, $w, $h] = [self::length($el, 'x'), self::length($el, 'y'), self::length($el, 'width'), self::length($el, 'height')];
        if ($w <= 0.0 || $h <= 0.0) {
            return '';
        }
        $shape = sprintf('<rect x="%s" y="%s" width="%s" height="%s"', self::number($x), self::number($y), self::number($w), self::number($h));
        // Only a rect with no transform around it keeps its rounded corners, and a gradient fills it square.
        $radius = $transformed ? 0.0 : min(max(self::length($el, 'rx'), self::length($el, 'ry')), $w / 2, $h / 2);
        $round = $radius > 0.0 ? ' rx="' . self::number($radius) . '"' : '';
        $gradient = $this->gradientFor($el);
        if ($gradient === null) {
            return $shape . $round . $this->paint($el) . '/>';
        }
        $fill = $shape . $this->fill($el, '#000', $transformed ? null : [$x, $y, $w, $h]);
        $stroke = $this->stroke($el, null);

        return $round === '' || $stroke === '' ? "$fill$stroke/>" : "$fill/>$shape$round fill=\"none\"$stroke/>";
    }

    private function ellipse(\DOMElement $el, float $rx, float $ry): string
    {
        if ($rx <= 0.0 || $ry <= 0.0) {
            return '';
        }
        $center = sprintf('cx="%s" cy="%s"', self::number(self::length($el, 'cx')), self::number(self::length($el, 'cy')));

        return ($rx === $ry ? "<circle $center r=\"" . self::number($rx) . '"' : "<ellipse $center rx=\"" . self::number($rx) . '" ry="' . self::number($ry) . '"') . $this->paint($el) . '/>';
    }

    private function polygon(\DOMElement $el, bool $closed): string
    {
        $numbers = preg_split('/[\s,]+/', trim($el->getAttribute('points')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $points = [];
        for ($i = 0; $i + 1 < count($numbers); $i += 2) {
            $points[] = self::number((float) $numbers[$i]) . ',' . self::number((float) $numbers[$i + 1]);
        }
        if ($points === []) {
            return '';
        }

        // An open line is never filled.
        return ($closed ? '<polygon' : '<polyline') . ' points="' . implode(' ', $points) . '"' . ($closed ? $this->paint($el) : ' fill="none"' . $this->stroke($el, null)) . '/>';
    }

    /** The element's own words on one line; php-pdf doesn't draw a <tspan>. */
    private function text(\DOMElement $el, SvgFonts $fonts): string
    {
        $text = '';
        foreach ($el->childNodes as $node) {
            $text .= $node instanceof \DOMText ? $node->data : '';
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        $color = self::color(self::property($el, 'fill') ?? '#000');
        $size = (float) (self::property($el, 'font-size') ?? 16);
        if ($text === '' || $color === null || $size <= 0.0) {
            return '';
        }
        $weight = strtolower(self::property($el, 'font-weight') ?? '');
        $bold = $weight === 'bold' || $weight === 'bolder' || (is_numeric($weight) && (int) $weight >= 600);
        $italic = in_array(strtolower(self::property($el, 'font-style') ?? ''), ['italic', 'oblique'], true);
        $family = trim(self::property($el, 'font-family') ?? '');
        $font = $fonts->resolve($family === '' ? null : $family, $bold, $italic, $text);
        $x = self::length($el, 'x') - $font->advance($text, $size) * match (strtolower(self::property($el, 'text-anchor') ?? '')) {
            'middle' => 0.5,
            'end' => 1.0,
            default => 0.0,
        };

        // Text takes no opacity of its own.
        return $this->text->run($text, $font, $x, self::length($el, 'y'), $size, 0.0, " fill=\"$color\"" . self::opacity('fill', $this->alpha));
    }

    private function paint(\DOMElement $el): string
    {
        return $this->fill($el, '#000') . $this->stroke($el, null);
    }

    /** @param array{float, float, float, float}|null $box where a gradient is laid over, for a rect php-pdf treats on its own */
    private function fill(\DOMElement $el, string $default, ?array $box = null): string
    {
        $gradient = $this->gradientFor($el);
        $color = $gradient === null ? self::color(self::property($el, 'fill') ?? $default) : 'url(#' . $this->define($gradient, $box) . ')';
        if ($color === null) {
            return ' fill="none"';
        }
        $rule = strtolower(self::property($el, 'fill-rule') ?? '') === 'evenodd' ? ' fill-rule="evenodd"' : '';

        return " fill=\"$color\"" . self::opacity('fill', $this->shapeAlpha($el, 'fill-opacity')) . $rule;
    }

    private function stroke(\DOMElement $el, ?string $default): string
    {
        $color = self::color(self::property($el, 'stroke') ?? $default);
        if ($color === null) {
            if ($el->nodeName !== 'line') {
                return '';
            }
            $color = '#000000'; // a line is stroked whatever it says
        }

        return " stroke=\"$color\" stroke-width=\"" . self::number((float) (self::property($el, 'stroke-width') ?? 1)) . '"' . self::opacity('stroke', $this->shapeAlpha($el, 'stroke-opacity')) . self::dashes($el);
    }

    /** opacity counts on the shape itself, not on groups; fill-opacity and stroke-opacity are inherited. */
    private function shapeAlpha(\DOMElement $el, string $property): float
    {
        $clamp = static fn (string $v): float => max(0.0, min(1.0, (float) $v));
        $own = $clamp(self::property($el, $property) ?? '1') * ($el->hasAttribute('opacity') ? $clamp($el->getAttribute('opacity')) : 1.0);

        return $own < 1.0 ? $own : $this->alpha;
    }

    /** @param 'fill'|'stroke' $kind */
    private static function opacity(string $kind, float $alpha): string
    {
        return $alpha < 1.0 ? " $kind-opacity=\"" . self::number($alpha) . '"' : '';
    }

    private static function dashes(\DOMElement $el): string
    {
        $list = trim(self::property($el, 'stroke-dasharray') ?? '');
        if ($list === '' || strtolower($list) === 'none') {
            return '';
        }
        $lengths = [];
        foreach (preg_split('/\s*,\s*|\s+/', $list) ?: [] as $token) {
            $length = self::dashLength($token);
            if ($length === null || $length < 0.0) {
                return '';
            }
            $lengths[] = $length;
        }
        if (array_sum($lengths) <= 0.0) {
            return '';
        }
        $offset = self::dashLength(trim(self::property($el, 'stroke-dashoffset') ?? '')) ?? 0.0;

        return ' stroke-dasharray="' . implode(' ', array_map(self::number(...), $lengths)) . '"' . ($offset === 0.0 ? '' : ' stroke-dashoffset="' . self::number($offset) . '"');
    }

    private static function dashLength(string $token): ?float
    {
        if (preg_match('/^([+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?)(px|pt|pc|mm|cm|in)?$/i', $token, $m) !== 1) {
            return null;
        }

        return (float) $m[1] * match (strtolower($m[2] ?? '')) {
            'pt' => 4 / 3,
            'pc' => 16.0,
            'mm' => 96 / 25.4,
            'cm' => 96 / 2.54,
            'in' => 96.0,
            default => 1.0,
        };
    }

    /** The gradient the element's fill names, when it is defined and has two stops or more. */
    private function gradientFor(\DOMElement $el): ?\DOMElement
    {
        if (preg_match('/^url\(\s*[\'"]?#([^)\'"\s]+)[\'"]?\s*\)/', trim(self::property($el, 'fill') ?? ''), $m) !== 1) {
            return null;
        }
        $gradient = $this->gradients[$m[1]] ?? null;

        return $gradient !== null && count(self::stops($gradient)) >= 2 ? $gradient : null;
    }

    /**
     * Defines the gradient on the page, once for each way it is used.
     *
     * @param array{float, float, float, float}|null $box
     * @return string its id
     */
    private function define(\DOMElement $gradient, ?array $box): string
    {
        $key = $gradient->getAttribute('id') . ' ' . implode(' ', $box ?? []);
        if (isset($this->defined[$key])) {
            return $this->defined[$key];
        }
        $id = $this->defined[$key] = $this->idPrefix . '-g' . $this->gradientCount++;
        $radial = $gradient->nodeName === 'radialGradient';
        $at = static fn (string $name, float $default): float => $gradient->hasAttribute($name) ? self::share($gradient->getAttribute($name)) : $default;
        if ($radial) {
            [$cx, $cy] = [$at('cx', 0.5), $at('cy', 0.5)];
            $values = ['cx' => $cx, 'cy' => $cy, 'r' => $at('r', 0.5), 'fx' => $at('fx', $cx), 'fy' => $at('fy', $cy)];
        } else {
            $values = ['x1' => $at('x1', 0.0), 'y1' => $at('y1', 0.0), 'x2' => $at('x2', 1.0), 'y2' => $at('y2', 0.0)];
        }
        $userSpace = $box !== null || $gradient->getAttribute('gradientUnits') === 'userSpaceOnUse';
        if ($box !== null) {
            foreach ($values as $name => $v) {
                $values[$name] = $name === 'r' ? $v * min($box[2], $box[3]) : (str_contains($name, 'x') ? $box[0] + $v * $box[2] : $box[1] + $v * $box[3]);
            }
        }
        $this->defs .= "<$gradient->nodeName id=\"$id\"";
        foreach ($values as $name => $v) {
            $this->defs .= " $name=\"" . self::number($v) . '"';
        }
        $transform = $gradient->hasAttribute('gradientTransform') ? self::parseTransform($gradient->getAttribute('gradientTransform')) : null;
        $this->defs .= ($userSpace ? ' gradientUnits="userSpaceOnUse"' : '') . ($transform === null || $transform === self::IDENTITY ? '' : ' gradientTransform="' . self::matrix($transform) . '"') . '>';
        $stops = self::stops($gradient);
        foreach ($stops as $i => [$offset, $color]) {
            // The first and last colors always sit at the ends.
            $offset = $i === 0 ? 0.0 : ($i === count($stops) - 1 ? 1.0 : $offset);
            $this->defs .= '<stop offset="' . self::number($offset) . "\" stop-color=\"$color\"/>";
        }
        $this->defs .= "</$gradient->nodeName>";

        return $id;
    }

    /** @return list<array{float, string}> offset and color */
    private static function stops(\DOMElement $gradient): array
    {
        $stops = [];
        foreach ($gradient->childNodes as $stop) {
            if ($stop instanceof \DOMElement && $stop->nodeName === 'stop') {
                $color = $stop->hasAttribute('stop-color') ? $stop->getAttribute('stop-color') : '#000';
                if (preg_match('/stop-color\s*:\s*([^;]+)/', $stop->getAttribute('style'), $m) === 1) {
                    $color = trim($m[1]);
                }
                $stops[] = [self::share($stop->getAttribute('offset')), self::color($color) ?? '#000000'];
            }
        }

        return $stops;
    }

    /** A number, or a percentage as a share of 1. */
    private static function share(string $value): float
    {
        $value = trim($value);

        return str_ends_with($value, '%') ? (float) substr($value, 0, -1) / 100 : (float) $value;
    }

    /** Null paints nothing. Anything not understood is black. */
    private static function color(?string $value): ?string
    {
        if ($value === null || $value === '' || strtolower($value) === 'none') {
            return null;
        }
        $value = strtolower(trim($value));
        if (preg_match('/^#([0-9a-f]{6})$/', $value) === 1) {
            return $value;
        }
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $m) === 1) {
            return "#$m[1]$m[1]$m[2]$m[2]$m[3]$m[3]";
        }

        return self::COLORS[$value] ?? '#000000';
    }

    /** From the element's style, then its attribute, then the same on the nearest element around it. */
    private static function property(\DOMElement $el, string $name): ?string
    {
        for ($node = $el; $node instanceof \DOMElement; $node = $node->parentNode) {
            $style = $node->getAttribute('style');
            if ($style !== '' && preg_match('/(?:^|;)\s*' . preg_quote($name, '/') . '\s*:\s*([^;]+)/i', $style, $m) === 1) {
                return trim($m[1]);
            }
            if ($node->hasAttribute($name)) {
                return $node->getAttribute($name);
            }
        }

        return null;
    }

    /** Units are not read: "5px" and "5%" are both 5. */
    private static function length(\DOMElement $el, string $attribute): float
    {
        return (float) $el->getAttribute($attribute);
    }

    /**
     * @return array{float, float, float, float, float, float}|null null when nothing in it is a transform function
     */
    private static function parseTransform(string $value): ?array
    {
        if (preg_match_all('/(\w+)\s*\(([^)]*)\)/', $value, $functions, PREG_SET_ORDER) < 1) {
            return null;
        }
        $m = self::IDENTITY;
        foreach ($functions as [, $name, $list]) {
            $n = array_map(floatval(...), preg_split('/[\s,]+/', trim($list), -1, PREG_SPLIT_NO_EMPTY) ?: []);
            $t = match (strtolower($name)) {
                'translate' => [1.0, 0.0, 0.0, 1.0, $n[0] ?? 0.0, $n[1] ?? 0.0],
                'scale' => [$n[0] ?? 1.0, 0.0, 0.0, $n[1] ?? $n[0] ?? 1.0, 0.0, 0.0],
                'rotate' => self::rotation(deg2rad($n[0] ?? 0.0), $n[1] ?? 0.0, $n[2] ?? 0.0),
                'matrix' => count($n) >= 6 ? [$n[0], $n[1], $n[2], $n[3], $n[4], $n[5]] : self::IDENTITY,
                default => self::IDENTITY, // skewX and skewY are not drawn
            };
            $m = [
                $m[0] * $t[0] + $m[2] * $t[1], $m[1] * $t[0] + $m[3] * $t[1],
                $m[0] * $t[2] + $m[2] * $t[3], $m[1] * $t[2] + $m[3] * $t[3],
                $m[0] * $t[4] + $m[2] * $t[5] + $m[4], $m[1] * $t[4] + $m[3] * $t[5] + $m[5],
            ];
        }

        return $m;
    }

    /** @return array{float, float, float, float, float, float} */
    private static function rotation(float $angle, float $cx, float $cy): array
    {
        [$cos, $sin] = [cos($angle), sin($angle)];

        return [$cos, $sin, -$sin, $cos, $cx - $cos * $cx + $sin * $cy, $cy - $sin * $cx - $cos * $cy];
    }

    /** @param array{float, float, float, float, float, float} $m */
    private static function matrix(array $m): string
    {
        return 'matrix(' . implode(' ', array_map(static fn (float $v): string => OutlinedText::number($v, 7), $m)) . ')';
    }

    private static function number(float $v): string
    {
        return OutlinedText::number($v, 4);
    }

    /** Rules for a tag, a .class or an #id become attributes, in that order; one already there stays. No other selector counts. */
    private static function applyStyleSheets(\DOMDocument $dom): void
    {
        $rules = ['tag' => [], 'class' => [], 'id' => []];
        foreach ($dom->getElementsByTagName('style') as $sheet) {
            preg_match_all('/([^{}]+)\{([^}]+)\}/', (string) preg_replace('~/\*.*?\*/~s', '', $sheet->textContent), $blocks, PREG_SET_ORDER);
            foreach ($blocks as [, $selectors, $body]) {
                $declarations = [];
                foreach (explode(';', $body) as $declaration) {
                    if (str_contains($declaration, ':')) {
                        [$name, $value] = explode(':', $declaration, 2);
                        $declarations[trim($name)] = trim($value);
                    }
                }
                foreach (explode(',', $selectors) as $selector) {
                    $selector = trim($selector);
                    [$kind, $name] = match ($selector[0] ?? '') {
                        '.' => ['class', substr($selector, 1)],
                        '#' => ['id', substr($selector, 1)],
                        default => ['tag', $selector],
                    };
                    $rules[$kind][$name] = ($rules[$kind][$name] ?? []) + $declarations;
                }
            }
        }
        if ($rules === ['tag' => [], 'class' => [], 'id' => []]) {
            return;
        }
        foreach ($dom->getElementsByTagName('*') as $el) {
            if ($el === $dom->documentElement) {
                continue;
            }
            $declarations = $rules['tag'][$el->nodeName] ?? [];
            foreach (preg_split('/\s+/', $el->getAttribute('class')) ?: [] as $class) {
                $declarations += $rules['class'][$class] ?? [];
            }
            $declarations += $rules['id'][$el->getAttribute('id')] ?? [];
            foreach ($declarations as $name => $value) {
                if (preg_match('/^[a-z-]+$/i', (string) $name) === 1 && !$el->hasAttribute((string) $name)) {
                    $el->setAttribute((string) $name, $value);
                }
            }
        }
    }

    /** Each <use> becomes a copy of its target with the use's own attributes over it: x and y replace, they don't move. */
    private static function resolveUses(\DOMDocument $dom): void
    {
        $targets = $uses = [];
        foreach ($dom->getElementsByTagName('*') as $el) {
            if ($el->getAttribute('id') !== '') {
                $targets[$el->getAttribute('id')] = $el;
            }
            if ($el->nodeName === 'use') {
                $uses[] = $el;
            }
        }
        $copied = 0;
        foreach ($uses as $use) {
            $href = $use->getAttribute('href') !== '' ? $use->getAttribute('href') : $use->getAttributeNS('http://www.w3.org/1999/xlink', 'href');
            $target = str_starts_with($href, '#') ? ($targets[substr($href, 1)] ?? null) : null;
            if ($target === null) {
                continue;
            }
            $size = 1 + $target->getElementsByTagName('*')->length;
            if ($copied + $size > self::MAX_USE_COPIES) {
                continue;
            }
            $copied += $size;
            $copy = $target->cloneNode(true);
            assert($copy instanceof \DOMElement);
            $copy->removeAttribute('id');
            foreach ($use->attributes as $attribute) {
                if ($attribute->name !== 'href' && $attribute->namespaceURI === null) {
                    $copy->setAttribute($attribute->name, $attribute->value);
                }
            }
            $use->parentNode?->replaceChild($copy, $use);
        }
    }
}
