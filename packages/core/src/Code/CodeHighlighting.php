<?php

declare(strict_types=1);

namespace Quoin\Code;

use Quoin\Exception\InvalidArgument;

/**
 * How code blocks are highlighted: the highlighter, the default theme and a default variant.
 * A null highlighter resolves lazily to one shared Phiki highlighter when phiki/phiki is installed;
 * CodeHighlighting::none() means "no highlighter" (blocks render plain and report the package as missing).
 */
final readonly class CodeHighlighting
{
    public function __construct(
        private ?Highlighter $highlighter = null,
        public string $theme = CodeTheme::DEFAULT,
        public ?string $variant = null,
    ) {
        if ($variant !== null && $variant !== 'strip' && $variant !== 'caption') {
            throw new InvalidArgument("The code highlighting variant must be null, 'strip' or 'caption', got '$variant'.");
        }
    }

    public static function default(): self
    {
        static $default = null;
        return $default ??= new self();
    }

    /** Highlighting turned off: blocks render plain. */
    public static function none(string $theme = CodeTheme::DEFAULT, ?string $variant = null): self
    {
        return new self(new NoHighlighter(), $theme, $variant);
    }

    public function highlighter(): ?Highlighter
    {
        if ($this->highlighter instanceof NoHighlighter) {
            return null;
        }
        if ($this->highlighter !== null) {
            return $this->highlighter;
        }
        static $shared = null;
        if ($shared === null && PhikiHighlighter::available()) {
            $shared = new PhikiHighlighter();
        }
        return $shared;
    }
}
