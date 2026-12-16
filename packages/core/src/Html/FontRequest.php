<?php

declare(strict_types=1);

namespace Quoin\Html;

use Quoin\Exception\InvalidArgument;
use Quoin\Text\{FontSet, FontStyle};

/** What a document needs from one family; the question a FontSource answers. */
final readonly class FontRequest
{
    /** @var non-empty-list<FontVariant> normal before italic, then weight ascending; deduplicated */
    public array $variants;

    /**
     * @param list<FontVariant> $variants any order; sorted and deduplicated here so every source can rely on the order
     * @param bool $registered whether the family is registered in $fonts
     * @throws \Quoin\Exception\InvalidArgument when $variants is empty
     */
    public function __construct(public string $family, array $variants, public bool $registered, public FontSet $fonts)
    {
        $unique = [];
        foreach ($variants as $face) {
            $unique[($face->style === FontStyle::Italic ? 1 : 0) . ':' . str_pad((string) $face->weight, 6, '0', STR_PAD_LEFT)] = $face;
        }
        ksort($unique, SORT_STRING);
        $sorted = array_values($unique);
        if ($sorted === []) {
            throw new InvalidArgument("A font request needs at least one face: '$family'");
        }
        $this->variants = $sorted;
    }
}
