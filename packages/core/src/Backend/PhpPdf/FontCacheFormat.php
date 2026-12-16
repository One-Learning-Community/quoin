<?php

declare(strict_types=1);

namespace Quoin\Backend\PhpPdf;

/** How PhpPdfBackend keeps parsed fonts on disk. */
enum FontCacheFormat: string
{
    /** A serialize() file, read into the memory of each request that uses the font. */
    case Serialize = 'ser';
    /** A PHP array file that opcache holds in shared memory; compiled on every read without opcache. */
    case Php = 'php';
}
