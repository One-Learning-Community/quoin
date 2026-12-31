<?php

declare(strict_types=1);

namespace Quoin\Export;

use Quoin\Exception\InvalidArgument;

/**
 * A document's pages as SVG, one file each, in order.
 *
 * @implements \IteratorAggregate<int, Output>
 */
final readonly class SvgPages implements \Countable, \IteratorAggregate
{
    /**
     * @internal
     * @param list<Output> $svgs
     * @param list<PageResult> $results
     */
    public function __construct(private array $svgs, private array $results)
    {
    }

    /**
     * The SVG of one page, counting from 1.
     *
     * @throws InvalidArgument for a page the document doesn't have
     */
    public function page(int $number): Output
    {
        return $this->svgs[$number - 1] ?? throw new InvalidArgument(sprintf('There is no page %d: the document has %d page%s, counted from 1.', $number, count($this->svgs), count($this->svgs) === 1 ? '' : 's'));
    }

    /** @return list<Output> */
    public function all(): array
    {
        return $this->svgs;
    }

    /**
     * What became of each `Page` of the document, as on a PDF's {@see Output::pages()}.
     *
     * @return list<PageResult>
     */
    public function pages(): array
    {
        return $this->results;
    }

    public function count(): int
    {
        return count($this->svgs);
    }

    /** @return \ArrayIterator<int, Output> */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->svgs);
    }
}
