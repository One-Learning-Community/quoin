<?php

declare(strict_types=1);

namespace Quoin\Export;

use Quoin\Backend\Backend;
use Quoin\Backend\DefaultBackend;
use Quoin\Backend\PhpPdf\PhpPdfBackend;
use Quoin\Exception\InvalidArgument;
use Quoin\OverflowMode;
use Quoin\Style\Theme;
use Quoin\Text\FontSet;

final readonly class PdfOptions extends ExportOptions
{
    private ?PhpPdfBackend $backend;

    /**
     * @param (\Closure(string, ?FidelityReport=): void)|null $onWarning
     * @param PhpPdfBackend|null $backend a configured backend, for the font cache directory and format
     * @param string|false|null $cacheDir directory for the default backend's font cache
     *        (null = sys_get_temp_dir()/quoin-cache-<uid>, false = no disk cache); ignored when $backend is given
     * @param bool $bookmarks false leaves the PDF without a bookmarks panel, even for headings
     * @param Encryption|null $encryption password protection and permissions; null writes an unencrypted PDF
     * @param bool $tagged writes an accessible PDF: a structure tree (headings, paragraphs, lists, tables, figures,
     *        links) and PDF/UA-1 identification. Needs a document title and language (`Document::title()`, `->lang()`).
     *        Encrypted files keep the permission screen readers need.
     * @param PdfA|null $pdfA writes an archival PDF/A file at that level (null = a regular PDF). The "a" levels
     *        also tag the PDF and need a title and language, like `$tagged`. Cannot be combined with `$encryption`.
     * @throws InvalidArgument when both `$pdfA` and `$encryption` are given
     */
    public function __construct(
        ?Theme $theme = null,
        ?FontSet $fonts = null,
        ?\Closure $onWarning = null,
        bool $strict = false,
        ?PhpPdfBackend $backend = null,
        private OverflowMode $overflow = OverflowMode::Throw,
        private string|false|null $cacheDir = null,
        private bool $bookmarks = true,
        private ?Encryption $encryption = null,
        private bool $tagged = false,
        private ?PdfA $pdfA = null,
    ) {
        if ($pdfA !== null && $encryption !== null) {
            throw new InvalidArgument('PDF/A cannot be combined with encryption: set either PdfOptions pdfA or encryption, not both.');
        }
        parent::__construct($theme, $fonts, $onWarning, $strict);
        $this->backend = $backend;
    }

    /**
     * Returns the given backend, or a new PhpPdfBackend on each call.
     * Callers should call this once and reuse the result.
     *
     * @internal
     */
    public function backend(): Backend
    {
        return $this->backend ?? DefaultBackend::make($this->cacheDir);
    }

    public function overflow(): OverflowMode
    {
        return $this->overflow;
    }

    /**
     * A copy that encrypts with $encryption, or writes an unencrypted PDF for null.
     *
     * @throws InvalidArgument when these options write PDF/A
     */
    public function withEncryption(?Encryption $encryption): self
    {
        return new self($this->theme(), $this->fonts(), $this->onWarning(), $this->strict(), $this->backend, $this->overflow, $this->cacheDir, $this->bookmarks, $encryption, $this->tagged, $this->pdfA);
    }

    /** A copy that writes a tagged PDF (or not), keeping every other option. */
    public function withTagged(bool $tagged): self
    {
        return new self($this->theme(), $this->fonts(), $this->onWarning(), $this->strict(), $this->backend, $this->overflow, $this->cacheDir, $this->bookmarks, $this->encryption, $tagged, $this->pdfA);
    }

    /**
     * A copy that writes PDF/A at $pdfA (or a regular PDF for null), keeping every other option.
     *
     * @throws InvalidArgument when these options encrypt
     */
    public function withPdfA(?PdfA $pdfA): self
    {
        return new self($this->theme(), $this->fonts(), $this->onWarning(), $this->strict(), $this->backend, $this->overflow, $this->cacheDir, $this->bookmarks, $this->encryption, $this->tagged, $pdfA);
    }

    public function encryption(): ?Encryption
    {
        return $this->encryption;
    }

    public function tagged(): bool
    {
        return $this->tagged;
    }

    public function pdfA(): ?PdfA
    {
        return $this->pdfA;
    }

    public function bookmarks(): bool
    {
        return $this->bookmarks;
    }

    public function cacheDir(): string|false|null
    {
        return $this->cacheDir;
    }

    /** @internal */
    public static function from(ExportOptions $o): self
    {
        return $o instanceof self ? $o : new self($o->theme(), $o->fonts(), $o->onWarning(), $o->strict());
    }
}
