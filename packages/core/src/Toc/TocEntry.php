<?php

declare(strict_types=1);

namespace Quoin\Toc;

/**
 * One heading a table of contents can list. $key is the node's layout path.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final readonly class TocEntry
{
    public function __construct(
        public string $key,
        public int $level,
        public string $text,
        public string $destination,
    ) {
    }
}
