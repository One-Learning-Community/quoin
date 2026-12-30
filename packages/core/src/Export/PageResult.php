<?php

declare(strict_types=1);

namespace Quoin\Export;

/** What became of one `Page` of the document in a PDF or PowerPoint file; `Output::pages()` has one for each. */
final readonly class PageResult
{
    /** @internal */
    public function __construct(
        /** Which `Page` of the document it is, counting from 1. */
        public int $page,
        /** The number of its first page or slide in the file. */
        public int $first,
        /** How many pages or slides it became. */
        public int $count,
        /** The scale `Page::fitContent()` chose: 1.0 for full size, and for a page without it. */
        public float $scale = 1.0,
        /** Whether the content was still too much for one page at the smallest scale `Page::fitContent()` may use. */
        public bool $minimumReached = false,
    ) {
    }

    /** Whether its content went on over another page or slide. */
    public function spilled(): bool
    {
        return $this->count > 1;
    }
}
