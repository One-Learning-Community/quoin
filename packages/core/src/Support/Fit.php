<?php

declare(strict_types=1);

namespace Quoin\Support;

use Quoin\Exception\InvalidValue;
use Quoin\Value\Length;

/**
 * How far fitContent() on a page, a box or a text may shrink what is in it.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final readonly class Fit
{
    /** How much smaller each scale is than the one before. */
    public const float STEP = 0.02;

    private function __construct(public float $min, public ?Length $minText, public int $lines)
    {
    }

    /** @throws InvalidValue */
    public static function of(float $min, ?Length $minText, int $lines = 1): self
    {
        if (!($min >= 0.1 && $min <= 1.0)) {
            throw InvalidValue::for('smallest scale', InvalidValue::number($min))->because('expected a number from 0.1 to 1, such as 0.7 for 70%');
        }
        if ($minText !== null && !($minText->absolute('smallest text size')->points > 0.0)) {
            throw InvalidValue::for('smallest text size', (string) $minText)->because('expected a size above zero, such as pt(9)');
        }
        if ($lines < 1) {
            throw InvalidValue::for('number of lines', (string) $lines)->because('expected 1 or more');
        }

        return new self($min, $minText, $lines);
    }

    /**
     * The scales to try, largest first, in even steps down to the smallest one allowed. All of them have to be tried:
     * text breaks into other lines at each, so one that fits doesn't mean every smaller one does.
     *
     * @param ?float $least the smallest text there is that is not under $minText already
     * @param int $by take only every so many steps
     * @return iterable<float>
     */
    public function scales(?float $least, int $by = 1): iterable
    {
        $min = $this->minText === null || $least === null ? $this->min : min(1.0, max($this->min, $this->minText->points / $least));
        for ($step = 0; ; $step++) {
            $scale = max($min, round(1.0 - $step * $by * self::STEP, 4));
            yield $scale;
            if ($scale <= $min) {
                return;
            }
        }
    }
}
