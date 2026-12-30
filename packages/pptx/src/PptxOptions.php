<?php

declare(strict_types=1);

namespace Quoin\Pptx;

use Quoin\Export\{ExportOptions, FidelityReport};
use Quoin\Style\Theme;
use Quoin\Text\FontSet;

/**
 * Options for PowerPoint export.
 *
 * `$rsvgConvert` is the path to librsvg's rsvg-convert, which then draws the picture that stands in for an SVG ahead
 * of Imagick. How well Imagick draws SVG depends on how it was built. The path must be absolute. Should it fail on one
 * SVG, Imagick draws that one instead.
 */
final readonly class PptxOptions extends ExportOptions
{
    /** @param (\Closure(string, ?FidelityReport=): void)|null $onWarning */
    public function __construct(
        ?Theme $theme = null,
        ?FontSet $fonts = null,
        ?\Closure $onWarning = null,
        bool $strict = false,
        private ?string $rsvgConvert = null,
    ) {
        parent::__construct($theme, $fonts, $onWarning, $strict);
    }

    public function rsvgConvert(): ?string
    {
        return $this->rsvgConvert;
    }

    /** @internal */
    public static function from(ExportOptions $o): self
    {
        return $o instanceof self ? $o : new self($o->theme(), $o->fonts(), $o->onWarning(), $o->strict());
    }
}
