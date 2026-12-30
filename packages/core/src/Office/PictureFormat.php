<?php

declare(strict_types=1);

namespace Quoin\Office;

/**
 * The picture formats every Office program shows as they are; the value is the usual file extension, spelled as
 * php-docx spells it.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
enum PictureFormat: string
{
    case Png = 'png';
    case Jpeg = 'jpeg';
    case Gif = 'gif';
    case Bmp = 'bmp';
}
