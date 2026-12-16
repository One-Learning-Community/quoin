<?php

declare(strict_types=1);

namespace Quoin\Code;

/**
 * Stands for "highlighting is off" inside CodeHighlighting::none().
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class NoHighlighter implements Highlighter
{
    public function highlight(string $code, string $language, string $theme): HighlightedCode
    {
        throw new \LogicException('Unreachable: CodeHighlighting::highlighter() returns null for this sentinel, so nothing calls highlight().');
    }

    public function displayName(string $language): ?string
    {
        return null;
    }
}
