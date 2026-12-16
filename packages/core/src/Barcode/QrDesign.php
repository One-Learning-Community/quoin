<?php

declare(strict_types=1);

namespace Quoin\Barcode;

use Quoin\Exception\InvalidArgument;
use Quoin\Value\Color;

/**
 * How a styled QR code looks. The modules use the text color unless a gradient is set, and the
 * eyes use the modules' fill unless they have a color of their own.
 */
final readonly class QrDesign
{
    public function __construct(
        public QrShape $shape = QrShape::Square,
        public QrEyes $eyes = QrEyes::Square,
        public ?Color $eyeColor = null,
        public ?Color $gradientFrom = null,
        public ?Color $gradientTo = null,
        public QrGradientType $gradientType = QrGradientType::Diagonal,
    ) {
        if (($gradientFrom === null) !== ($gradientTo === null)) {
            throw new InvalidArgument('A QR gradient needs both of its colors.');
        }
    }

    public function with(
        ?QrShape $shape = null,
        ?QrEyes $eyes = null,
        ?Color $eyeColor = null,
        ?Color $gradientFrom = null,
        ?Color $gradientTo = null,
        ?QrGradientType $gradientType = null,
    ): self {
        return new self(
            $shape ?? $this->shape,
            $eyes ?? $this->eyes,
            $eyeColor ?? $this->eyeColor,
            $gradientFrom ?? $this->gradientFrom,
            $gradientTo ?? $this->gradientTo,
            $gradientType ?? $this->gradientType,
        );
    }

    /** Eyes back to the modules' fill. */
    public function withoutEyeColor(): self
    {
        return new self($this->shape, $this->eyes, null, $this->gradientFrom, $this->gradientTo, $this->gradientType);
    }

    /** Back to the text color for the modules. The gradient's type is kept for a later gradient. */
    public function withoutGradient(): self
    {
        return new self($this->shape, $this->eyes, $this->eyeColor, null, null, $this->gradientType);
    }
}
