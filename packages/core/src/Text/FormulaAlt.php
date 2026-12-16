<?php

declare(strict_types=1);

namespace Quoin\Text;

use Phactorial\MathRender;
use Phactorial\Node\Node as MathNode;

/**
 * The alt text of a formula in a tagged PDF: the one set with alt(), else the formula's linear text.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class FormulaAlt
{
    public static function of(MathNode $math, ?string $alt): string
    {
        return $alt !== null && $alt !== '' ? $alt : MathRender::of($math)->text();
    }
}
