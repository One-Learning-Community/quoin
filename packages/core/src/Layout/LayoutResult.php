<?php

declare(strict_types=1);

namespace Quoin\Layout;

/** @internal Engine detail, not public API. It may change in any release. */
final readonly class LayoutResult
{
    private function __construct(
        public Status $status,
        public ?Fragment $fragment,
        public ?BreakToken $token,
        /** The break a DoesNotFit is because of, when the node starts with one that only the top of a page honors. */
        public ?ForcedBreak $at = null,
    ) {
    }

    public static function complete(Fragment $fragment): self
    {
        return new self(Status::Complete, $fragment, null);
    }

    public static function partial(Fragment $fragment, BreakToken $token): self
    {
        return new self(Status::Partial, $fragment, $token);
    }

    public static function doesNotFit(?ForcedBreak $at = null): self
    {
        return new self(Status::DoesNotFit, null, null, $at);
    }
}
