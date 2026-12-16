<?php

declare(strict_types=1);

namespace Quoin\Support;

use Quoin\{Equation, Image, QrCode, Span, Svg};
use Quoin\Text\FormulaAlt;

/** @internal Engine detail, not public API. It may change in any release. */
final class AltText
{
    /** Invalid UTF-8 replaced with U+FFFD, runs of whitespace collapsed to one space, and trimmed. */
    public static function normalize(string $text): string
    {
        $changed = false;
        $text = Utf8::scrub($text, $changed);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * The text given to readers: the alt text when set, an empty string for a decorative node, else the default
     * (an image has none, an SVG its title, a QR code "QR code: <value>", a formula its linear text).
     *
     * @throws \Quoin\Exception\ImageUnreadable for an SVG with no alt text whose markup cannot be read for a title
     */
    public static function spoken(Image|Svg|QrCode|Equation|Span $node): string
    {
        $set = $node->altText();
        if ($set !== null) {
            return $set;
        }

        return match (true) {
            $node instanceof Image => '',
            $node instanceof Svg => $node->document()->title,
            $node instanceof QrCode => $node->value() === null ? 'QR code' : 'QR code: ' . $node->value(),
            $node instanceof Equation => FormulaAlt::of($node->math(), null),
            default => $node->math === null ? '' : FormulaAlt::of($node->math, null),
        };
    }
}
