<?php

declare(strict_types=1);

namespace Quoin\Export;

use Quoin\OverflowMode;
use Quoin\Style\Theme;
use Quoin\Text\FontSet;

final readonly class SvgOptions extends ExportOptions
{
    /**
     * @param (\Closure(string, ?FidelityReport=): void)|null $onWarning
     * @param OverflowMode $overflow what to do with content that fits on no page, as in PdfOptions
     * @param string|false|null $cacheDir where parsed fonts are kept across processes, as in PdfOptions
     */
    public function __construct(
        ?Theme $theme = null,
        ?FontSet $fonts = null,
        ?\Closure $onWarning = null,
        bool $strict = false,
        private OverflowMode $overflow = OverflowMode::Throw,
        private string|false|null $cacheDir = null,
    ) {
        parent::__construct($theme, $fonts, $onWarning, $strict);
    }

    public function overflow(): OverflowMode
    {
        return $this->overflow;
    }

    public function cacheDir(): string|false|null
    {
        return $this->cacheDir;
    }

    /** @internal */
    public static function from(ExportOptions $o): self
    {
        return $o instanceof self ? $o : new self($o->theme(), $o->fonts(), $o->onWarning(), $o->strict());
    }
}
