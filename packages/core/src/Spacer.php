<?php

declare(strict_types=1);

namespace Quoin;

use Quoin\Concerns\HasStyle;
use Quoin\Support\Check;
use Quoin\Value\Length;

final class Spacer implements Styled
{
    use HasStyle;

    private ?Length $fixed = null;

    private function __construct()
    {
    }

    /** A gap of a fixed size, in an absolute unit. */
    public static function fixed(Length $l): self
    {
        return (new self())->gap($l);
    }

    /** Sets the gap to a fixed size, keeping the spacer's style. Spacer::size() is the font size, as on any styled node. */
    public function gap(Length $v): static
    {
        $s = clone $this;
        $s->fixed = Check::size($v->absolute('spacer size'), 'Spacer::gap()');
        return $s;
    }

    public static function flex(float $grow = 1): self
    {
        Check::nonNegative($grow, 'Spacer::flex()');
        return (new self())->grow($grow);
    }

    /** @internal */
    public function fixedSize(): ?Length
    {
        return $this->fixed;
    }

    public function debugName(): string
    {
        return 'spacer';
    }
}
