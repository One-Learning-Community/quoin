<?php

declare(strict_types=1);

namespace Quoin\Concerns;

use Quoin\Markup\Note;

/** @internal Engine detail, not public API. It may change in any release. */
trait HasNotes
{
    /** @var list<Note> */
    private array $notes = [];

    /**
     * @return list<Note>
     *
     * @internal
     */
    public function notes(): array
    {
        return $this->notes;
    }

    /** @internal */
    public function withNotes(Note ...$notes): static
    {
        $clone = clone $this;
        $clone->notes = [...$this->notes, ...array_values($notes)];
        return $clone;
    }
}
