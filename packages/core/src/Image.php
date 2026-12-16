<?php

declare(strict_types=1);

namespace Quoin;

use Quoin\Concerns\HasStyle;
use Quoin\Style\ImageFit;
use Quoin\Support\{AltText, EnumValue};

final class Image implements Styled
{
    use HasStyle;

    private ImageFit $fit = ImageFit::Contain;
    private ?string $alt = null;

    private function __construct(
        private readonly string $kind,
        private readonly string $value,
    ) {
    }

    public static function file(string $path): self
    {
        return new self('file', $path);
    }

    public static function bytes(string $bytes): self
    {
        return new self('bytes', $bytes);
    }

    /** @throws \Quoin\Exception\InvalidValue for a string that is not a fit mode */
    public function fit(ImageFit|string $fit): self
    {
        $fit = EnumValue::from(ImageFit::class, $fit, 'Image::fit()');
        $clone = clone $this;
        $clone->fit = $fit;
        return $clone;
    }

    /**
     * Describes the picture for people who cannot see it: the alt text in HTML, the description in Word and
     * in a tagged PDF. Runs of whitespace are collapsed to one space. Without alt text a picture has no
     * description, and a tagged PDF warns about that. An empty string marks it decorative, which keeps it
     * out of a tagged PDF's structure. null goes back to never having been set.
     */
    public function alt(?string $text): self
    {
        $clone = clone $this;
        $clone->alt = $text === null ? null : AltText::normalize($text);
        return $clone;
    }

    /** The alt text set with alt(): null when never set, an empty string when decorative. */
    public function altText(): ?string
    {
        return $this->alt;
    }

    /** True after a blank alt(): the picture is deliberately decorative, as opposed to missing its alt text. */
    public function isDecorative(): bool
    {
        return $this->alt === '';
    }

    /** @internal */
    public function fitMode(): ImageFit
    {
        return $this->fit;
    }

    /** The file path given to file(), or null for a picture built from bytes. */
    public function path(): ?string
    {
        return $this->kind === 'file' ? $this->value : null;
    }

    /** The bytes given to bytes(), or null for a picture read from a file. */
    public function data(): ?string
    {
        return $this->kind === 'bytes' ? $this->value : null;
    }

    /**
     * @return array{kind: 'file'|'bytes', value: string}
     *
     * @internal
     */
    public function source(): array
    {
        /** @var 'file'|'bytes' $kind */
        $kind = $this->kind;
        return ['kind' => $kind, 'value' => $this->value];
    }

    protected function sizesNeedArea(): bool
    {
        return true;
    }

    public function debugName(): string
    {
        return 'image';
    }
}
