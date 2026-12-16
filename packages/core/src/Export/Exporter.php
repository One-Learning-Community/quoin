<?php

declare(strict_types=1);

namespace Quoin\Export;

use Quoin\Document;

/**
 * For type hints and for passing an exporter to Document::export(), such as DocxExporter.
 * Implementing your own exporter is not supported.
 */
interface Exporter
{
    public function export(Document $doc, ExportOptions $options): Output;

    public function defaultOptions(): ExportOptions;
}
