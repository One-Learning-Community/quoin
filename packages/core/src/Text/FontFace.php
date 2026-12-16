<?php

declare(strict_types=1);

namespace Quoin\Text;

use Quoin\Support\Check;

final readonly class FontFace
{
    public function __construct(
        public string $family,
        public string $path,
        public int $weight = 400,
        public FontStyle $style = FontStyle::Normal,
    ) {
        Check::intRange($weight, 1, 1000, 'FontFace weight');
    }
}
