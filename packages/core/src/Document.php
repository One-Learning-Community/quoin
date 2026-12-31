<?php

declare(strict_types=1);

namespace Quoin;

use Quoin\Exception\InvalidStructure;
use Quoin\Support\Utf8;
use Quoin\Export\{ExportOptions, Exporter, HtmlExporter, HtmlOptions, Output, PdfExporter, PdfOptions, SvgExporter, SvgOptions, SvgPages};
use Quoin\Paint\DocumentMeta;
use Quoin\Style\ThemeOverride;

final class Document
{
    /** @var list<Page> */
    private array $pages;
    private ?string $title = null;
    private ?string $author = null;
    private ?string $subject = null;
    private ?string $keywords = null;
    private ?string $lang = null;
    private ?\DateTimeImmutable $createdAt = null;
    private ?ThemeOverride $themeOverride = null;

    private function __construct()
    {
        $this->pages = [];
    }

    public static function make(Page ...$pages): self
    {
        $doc = new self();
        $doc->pages = array_values($pages);
        return $doc;
    }

    public function title(string $v): self
    {
        $clone = clone $this;
        $clone->title = Utf8::require($v, 'document title');
        return $clone;
    }

    public function author(string $v): self
    {
        $clone = clone $this;
        $clone->author = Utf8::require($v, 'document author');
        return $clone;
    }

    public function subject(string $v): self
    {
        $clone = clone $this;
        $clone->subject = Utf8::require($v, 'document subject');
        return $clone;
    }

    public function keywords(string $v): self
    {
        $clone = clone $this;
        $clone->keywords = Utf8::require($v, 'document keywords');
        return $clone;
    }

    public function lang(string $v): self
    {
        $clone = clone $this;
        $clone->lang = $v;
        return $clone;
    }

    public function createdAt(\DateTimeImmutable $v): self
    {
        $clone = clone $this;
        $clone->createdAt = $v;
        return $clone;
    }

    /** Theme values for this document, merged onto any set before and over the theme it renders with. */
    public function theme(ThemeOverride $override): self
    {
        $clone = clone $this;
        $clone->themeOverride = $this->themeOverride?->merge($override) ?? $override;
        return $clone;
    }

    /** @internal */
    public function themeOverride(): ?ThemeOverride
    {
        return $this->themeOverride;
    }

    /**
     * @return list<Page>
     *
     * @internal
     */
    public function pages(): array
    {
        return $this->pages;
    }

    /** @internal */
    public function meta(): DocumentMeta
    {
        return new DocumentMeta($this->title, $this->author, $this->subject, $this->keywords, $this->lang, $this->createdAt);
    }

    /**
     * Exports with PHP's cycle collector paused, then collects once: on long documents it ran
     * repeatedly during layout and found nothing to free. Code that runs during the export (a
     * component's render, an onWarning callback) runs with it paused too. The caller's setting is
     * restored afterwards, also when the export throws.
     */
    public function export(Exporter $exporter, ?ExportOptions $options = null): Output
    {
        $this->requirePages();

        return self::withoutCollector(fn (): Output => $exporter->export($this, $options ?? $exporter->defaultOptions()));
    }

    /**
     * @template T
     * @param \Closure(): T $export
     * @return T
     */
    private static function withoutCollector(\Closure $export): mixed
    {
        $gc = gc_enabled();
        if ($gc) {
            gc_disable();
        }
        try {
            return $export();
        } finally {
            if ($gc) {
                gc_enable();
                gc_collect_cycles();
            }
        }
    }

    public function toPdf(?PdfOptions $options = null): Output
    {
        return $this->export(new PdfExporter(), $options);
    }

    public function toHtml(?HtmlOptions $options = null): Output
    {
        return $this->export(new HtmlExporter(), $options);
    }

    /**
     * One SVG per page, drawn like the PDF: for showing the pages in a browser. Text is drawn as shapes, so it needs no
     * fonts and can't be selected. Pages of other PDFs are left out, with a warning.
     */
    public function toSvg(?SvgOptions $options = null): SvgPages
    {
        $this->requirePages();

        return self::withoutCollector(fn (): SvgPages => (new SvgExporter())->export($this, $options ?? new SvgOptions()));
    }

    private function requirePages(): void
    {
        if ($this->pages === []) {
            throw new InvalidStructure('A document needs at least one page: Document::make(Page::a4()->body(...)).');
        }
    }
}
