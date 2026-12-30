<?php

declare(strict_types=1);

namespace Quoin\Layout;

/**
 * Where a node got its width from. While fitContent() lays content out in a larger space, a share of that space is
 * larger too, and a width that comes from the content is not (LayoutContext::pictureWidth()).
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
enum WidthFrom
{
    /** A share of the box around it: all of it, a percentage, or what its neighbors leave. */
    case Space;
    /** What is in it, or a length. */
    case Content;
    /** What is in it, and a share of what was left. */
    case Both;
}
