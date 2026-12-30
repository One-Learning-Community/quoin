<?php

declare(strict_types=1);

namespace Quoin\Export;

use Quoin\Exception\WriteFailed;

final readonly class Output
{
    /**
     * @internal
     * @param list<PageResult> $pages
     */
    public function __construct(
        private string $bytes,
        private string $mime,
        private string $extension,
        /** @var list<PageResult> */
        private array $pages = [],
    ) {
    }

    /**
     * What became of each `Page` of the document, in order: the pages or slides it takes up, and the scale
     * `Page::fitContent()` chose. Empty for Word and HTML, which are not laid out in pages here.
     *
     * @return list<PageResult>
     */
    public function pages(): array
    {
        return $this->pages;
    }

    public function bytes(): string
    {
        return $this->bytes;
    }

    public function mime(): string
    {
        return $this->mime;
    }

    public function extension(): string
    {
        return $this->extension;
    }

    public function save(string $path): void
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            throw new WriteFailed("Directory does not exist: $dir");
        }
        error_clear_last();
        $written = @file_put_contents($path, $this->bytes);
        if ($written === false || $written < strlen($this->bytes)) {
            $error = error_get_last()['message'] ?? sprintf('wrote %d of %d bytes', (int) $written, strlen($this->bytes));
            throw new WriteFailed(sprintf('Could not write output to "%s": %s', $path, $error));
        }
    }

    /** Writes the bytes to php://output and returns the number of bytes written. */
    public function stream(): int
    {
        $out = fopen('php://output', 'wb');
        if ($out === false) {
            throw new WriteFailed('Could not open php://output');
        }
        $written = fwrite($out, $this->bytes);
        fclose($out);
        if ($written === false || $written < strlen($this->bytes)) {
            throw new WriteFailed(sprintf('Could not write output to php://output: wrote %d of %d bytes', (int) $written, strlen($this->bytes)));
        }

        return $written;
    }
}
