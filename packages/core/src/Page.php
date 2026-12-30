<?php

declare(strict_types=1);

namespace Quoin;

use Quoin\Backend\{DefaultBackend, PdfPageLoader};
use Quoin\Exception\InvalidArgument;
use Quoin\Exception\InvalidValue;
use Quoin\Style\ThemeOverride;
use Quoin\Support\Fit;
use Quoin\Value\{Edges, Length};

use function Quoin\{mm, pt};

final class Page
{
    /** Portrait width and height in points. */
    private const SIZES = [
        'a0' => [2383.94, 3370.39],
        'a1' => [1683.78, 2383.94],
        'a2' => [1190.55, 1683.78],
        'a3' => [841.89, 1190.55],
        'a4' => [595.28, 841.89],
        'a5' => [419.53, 595.28],
        'a6' => [297.64, 419.53],
        'b4' => [708.66, 1000.63],
        'b5' => [498.90, 708.66],
        'letter' => [612.0, 792.0],
        'legal' => [612.0, 1008.0],
        'tabloid' => [792.0, 1224.0],
        'executive' => [522.0, 756.0],
    ];

    private Edges $margins;
    private Length $headerGap;
    private Length $footerGap;
    private bool $landscape = false;
    private ?ThemeOverride $themeOverride = null;
    /** @var list<Node|Component> */
    private array $header = [];
    /** @var list<Node|Component> */
    private array $footer = [];
    /** @var list<Node|Component>|null */
    private ?array $firstHeader = null;
    /** @var list<Node|Component>|null */
    private ?array $firstFooter = null;
    /** @var list<Node|Component>|null */
    private ?array $evenHeader = null;
    /** @var list<Node|Component>|null */
    private ?array $evenFooter = null;
    private bool $mirrorMargins = false;
    private ?PdfPage $template = null;
    /** @var list<Node|Component> */
    private array $background = [];
    /** @var list<Node|Component> */
    private array $body = [];
    /** @var list<Place> */
    private array $overlay = [];
    /** @var list<Node|Component> */
    private array $notes = [];
    private ?string $slideLayout = null;
    private ?Fit $fit = null;

    private function __construct(private float $w, private float $h)
    {
        $this->margins = Edges::all(mm(20));
        $this->headerGap = mm(4);
        $this->footerGap = mm(4);
    }

    private static function preset(string $name): self
    {
        [$w, $h] = self::SIZES[$name];
        return new self($w, $h);
    }

    public static function a3(): self
    {
        return self::preset('a3');
    }

    public static function a4(): self
    {
        return self::preset('a4');
    }

    public static function a5(): self
    {
        return self::preset('a5');
    }

    public static function a6(): self
    {
        return self::preset('a6');
    }

    public static function letter(): self
    {
        return self::preset('letter');
    }

    public static function legal(): self
    {
        return self::preset('legal');
    }

    /**
     * A page the size of a page of another PDF, with that page drawn behind everything else
     * on it, background included, as for a certificate or a letterhead. The PDF is read now,
     * to learn its size.
     *
     * @throws \Quoin\Exception\PdfUnreadable
     */
    public static function template(PdfPage $pdf): self
    {
        $backend = DefaultBackend::make(false);
        if (!$backend instanceof PdfPageLoader) {
            throw new \LogicException(sprintf('%s cannot draw pages of other PDFs.', $backend::class));
        }
        return self::templateUsing($pdf, $backend);
    }

    /**
     * Like template(), reading the PDF with the given loader.
     *
     * @internal
     */
    public static function templateUsing(PdfPage $pdf, PdfPageLoader $loader): self
    {
        $handle = $pdf->load($loader);
        $page = new self($handle->widthPt(), $handle->heightPt());
        $page->template = $pdf->width(Length::points($handle->widthPt()))->height(Length::points($handle->heightPt()));

        return $page;
    }

    public static function size(Length $w, Length $h): self
    {
        $w->absolute('page size');
        $h->absolute('page size');
        if (!is_finite($w->points) || !is_finite($h->points) || $w->points <= 0 || $h->points <= 0) {
            throw InvalidValue::for('page size', $w . ' ' . $h)->because('width and height must be positive');
        }
        return new self($w->points, $h->points);
    }

    /** @return list<string> the names Page::named() accepts */
    public static function sizeNames(): array
    {
        return array_keys(self::SIZES);
    }

    public static function named(string $name): self
    {
        $key = strtolower($name);
        if (!isset(self::SIZES[$key])) {
            throw InvalidValue::for('page size', $name)
                ->because(sprintf('expected one of %s, or use Page::size() for any other size', implode(', ', self::sizeNames())));
        }
        return self::preset($key);
    }

    /** Theme values for this page, merged onto any set before and over the theme it renders with. */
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

    public function landscape(): self
    {
        $clone = clone $this;
        $clone->landscape = true;
        return $clone;
    }

    public function portrait(): self
    {
        $clone = clone $this;
        $clone->landscape = false;
        return $clone;
    }

    public function margin(Length|Edges ...$v): self
    {
        $v = array_values($v);
        if (count($v) === 1 && $v[0] instanceof Edges) {
            $edges = $v[0];
        } else {
            $lengths = [];
            foreach ($v as $item) {
                if (!$item instanceof Length) {
                    throw new InvalidArgument('Pass one Edges or 1-4 Lengths.');
                }
                $lengths[] = $item;
            }
            if ($lengths === [] || count($lengths) > 4) {
                throw new InvalidArgument('Pass one Edges or 1-4 Lengths.');
            }
            $edges = Edges::of(...$lengths);
        }
        $clone = clone $this;
        $clone->margins = $edges->absolute('page margin');
        return $clone;
    }

    public function headerGap(Length $g): self
    {
        $clone = clone $this;
        $clone->headerGap = $g->absolute('header gap');
        return $clone;
    }

    public function footerGap(Length $g): self
    {
        $clone = clone $this;
        $clone->footerGap = $g->absolute('footer gap');
        return $clone;
    }

    public function header(Node|Component|string ...$nodes): self
    {
        $clone = clone $this;
        $clone->header = [...$this->header, ...View::normalize($nodes)];
        return $clone;
    }

    public function footer(Node|Component|string ...$nodes): self
    {
        $clone = clone $this;
        $clone->footer = [...$this->footer, ...View::normalize($nodes)];
        return $clone;
    }

    /** Header for the first page of a run, in place of the default header. No arguments, when it has no content yet, sets it empty (none on that page). */
    public function firstHeader(Node|Component|string ...$nodes): self
    {
        $clone = clone $this;
        $clone->firstHeader = [...($this->firstHeader ?? []), ...View::normalize($nodes)];
        return $clone;
    }

    /** Footer for the first page of a run, in place of the default footer. No arguments, when it has no content yet, sets it empty (none on that page). */
    public function firstFooter(Node|Component|string ...$nodes): self
    {
        $clone = clone $this;
        $clone->firstFooter = [...($this->firstFooter ?? []), ...View::normalize($nodes)];
        return $clone;
    }

    /** Header for even-numbered pages, in place of the default header. No arguments, when it has no content yet, sets it empty (none on that page). */
    public function evenHeader(Node|Component|string ...$nodes): self
    {
        $clone = clone $this;
        $clone->evenHeader = [...($this->evenHeader ?? []), ...View::normalize($nodes)];
        return $clone;
    }

    /** Footer for even-numbered pages, in place of the default footer. No arguments, when it has no content yet, sets it empty (none on that page). */
    public function evenFooter(Node|Component|string ...$nodes): self
    {
        $clone = clone $this;
        $clone->evenFooter = [...($this->evenFooter ?? []), ...View::normalize($nodes)];
        return $clone;
    }

    /** Swaps the left and right margins on even-numbered pages, for pages printed double-sided. */
    public function mirrorMargins(bool $on = true): self
    {
        $clone = clone $this;
        $clone->mirrorMargins = $on;
        return $clone;
    }

    public function background(Node|Component|string ...$nodes): self
    {
        $clone = clone $this;
        $clone->background = [...$this->background, ...View::normalize($nodes)];
        return $clone;
    }

    /**
     * Content placed at points on the page, drawn over everything else, on every page this
     * template makes. Margins do not apply: positions are from the page's top-left corner.
     */
    public function overlay(Place ...$places): self
    {
        $clone = clone $this;
        $clone->overlay = [...$this->overlay, ...array_values($places)];
        return $clone;
    }

    public function body(Node|Component|string ...$nodes): self
    {
        $clone = clone $this;
        $clone->body = [...$this->body, ...View::normalize($nodes)];
        return $clone;
    }

    /**
     * Speaker notes, shown under the slide in PowerPoint. They take text and lists. No other format has them, so a PDF
     * made from the same document doesn't show them.
     */
    public function notes(Node|Component|string ...$nodes): self
    {
        $clone = clone $this;
        $clone->notes = [...$this->notes, ...View::normalize($nodes)];
        return $clone;
    }

    /** The layout this page's slides use, by its name in the PowerPoint template. Other formats ignore it. */
    public function slideLayout(string $name): self
    {
        $clone = clone $this;
        $clone->slideLayout = trim($name) === '' ? throw InvalidValue::for('slide layout', $name)->because('expected the name of a layout in the template, such as "Title Slide"') : $name;
        return $clone;
    }

    /**
     * Keeps the body on one page or slide: when it is too long, all of it is made smaller, text, spacing, boxes and
     * pictures alike, by as little as it takes. It is laid out again at the full width, not shrunk like a photo. The
     * page's size, margins, header, footer, background, overlay and notes stay as they are.
     *
     * Content that is still too long at $min goes on over another page, with a warning. `Output::pages()` has the scale
     * of each page. $minText stops earlier, before any text goes below that size; text that is smaller to begin with
     * doesn't count, and a text or box with a fitContent() of its own follows that one first. For PDF and PowerPoint; Word keeps the full size, with a warning, and HTML has no pages.
     *
     * @param float $min the smallest scale allowed, from 0.1 to 1
     */
    public function fitContent(float $min = 0.7, ?Length $minText = null): self
    {
        $clone = clone $this;
        $clone->fit = Fit::of($min, $minText);
        return $clone;
    }

    /** @internal */
    public function contentFit(): ?Fit
    {
        return $this->fit;
    }

    /** @internal */
    public function width(): float
    {
        return $this->landscape ? $this->h : $this->w;
    }

    /** @internal */
    public function height(): float
    {
        return $this->landscape ? $this->w : $this->h;
    }

    /** @internal */
    public function margins(): Edges
    {
        return $this->margins;
    }

    /**
     * Whether the left and right margins swap on even pages.
     *
     * @internal
     */
    public function mirrorsMargins(): bool
    {
        return $this->mirrorMargins;
    }

    /**
     * The margins of the given page number: margins(), with left and right swapped on even pages when mirrored.
     *
     * @internal
     */
    public function marginsOn(int $pageNumber): Edges
    {
        if (!$this->mirrorMargins || $pageNumber % 2 !== 0) {
            return $this->margins;
        }
        return Edges::of($this->margins->top, $this->margins->left, $this->margins->bottom, $this->margins->right);
    }

    /**
     * Throws when the margins meet or cross, leaving no room for content. Checked at
     * export, not in margin(), because the size and orientation can change afterwards.
     *
     * @param string $name the page's path in messages: "page", or "page[1]" among several
     *
     * @internal
     */
    public function checkMargins(string $name): void
    {
        $m = $this->margins;
        $fail = static fn (string $pair, string $extent) => InvalidValue::for('page margins', $pair)
            ->within(sprintf('on "%s"', $name))
            ->because(sprintf('they leave no room for content on a page %s', $extent));
        if ($m->left->points + $m->right->points >= $this->width()) {
            throw $fail(sprintf('%s left + %s right', $m->left, $m->right), sprintf('%s wide', pt($this->width())));
        }
        if ($m->top->points + $m->bottom->points >= $this->height()) {
            throw $fail(sprintf('%s top + %s bottom', $m->top, $m->bottom), sprintf('%s tall', pt($this->height())));
        }
    }

    /** @internal */
    public function headerGapLength(): Length
    {
        return $this->headerGap;
    }

    /** @internal */
    public function footerGapLength(): Length
    {
        return $this->footerGap;
    }

    /**
     * @return list<Node|Component>
     *
     * @internal
     */
    public function headerNodes(): array
    {
        return $this->header;
    }

    /**
     * @return list<Node|Component>
     *
     * @internal
     */
    public function footerNodes(): array
    {
        return $this->footer;
    }

    /**
     * @return list<Node|Component>|null null when no first-page header is set
     *
     * @internal
     */
    public function firstHeaderNodes(): ?array
    {
        return $this->firstHeader;
    }

    /**
     * @return list<Node|Component>|null null when no first-page footer is set
     *
     * @internal
     */
    public function firstFooterNodes(): ?array
    {
        return $this->firstFooter;
    }

    /**
     * @return list<Node|Component>|null null when no even-page header is set
     *
     * @internal
     */
    public function evenHeaderNodes(): ?array
    {
        return $this->evenHeader;
    }

    /**
     * @return list<Node|Component>|null null when no even-page footer is set
     *
     * @internal
     */
    public function evenFooterNodes(): ?array
    {
        return $this->evenFooter;
    }

    /**
     * Which header a page uses: the first-page one on the first page of a run, else the even one on even pages, else the default.
     *
     * @internal
     */
    public function headerVariantOn(bool $firstOfRun, int $pageNumber): PageVariant
    {
        return self::variantOn($this->firstHeader, $this->evenHeader, $firstOfRun, $pageNumber);
    }

    /**
     * Which footer a page uses: the first-page one on the first page of a run, else the even one on even pages, else the default.
     *
     * @internal
     */
    public function footerVariantOn(bool $firstOfRun, int $pageNumber): PageVariant
    {
        return self::variantOn($this->firstFooter, $this->evenFooter, $firstOfRun, $pageNumber);
    }

    /**
     * @param list<Node|Component>|null $first
     * @param list<Node|Component>|null $even
     */
    private static function variantOn(?array $first, ?array $even, bool $firstOfRun, int $pageNumber): PageVariant
    {
        if ($firstOfRun && $first !== null) {
            return PageVariant::First;
        }
        if ($pageNumber % 2 === 0 && $even !== null) {
            return PageVariant::Even;
        }
        return PageVariant::Default;
    }

    /**
     * @return list<Node|Component> the header of a variant; empty when that variant is set empty
     *
     * @internal
     */
    public function headerNodesOf(PageVariant $variant): array
    {
        return match ($variant) {
            PageVariant::Default => $this->header,
            PageVariant::First => $this->firstHeader ?? [],
            PageVariant::Even => $this->evenHeader ?? [],
        };
    }

    /**
     * @return list<Node|Component> the footer of a variant; empty when that variant is set empty
     *
     * @internal
     */
    public function footerNodesOf(PageVariant $variant): array
    {
        return match ($variant) {
            PageVariant::Default => $this->footer,
            PageVariant::First => $this->firstFooter ?? [],
            PageVariant::Even => $this->evenFooter ?? [],
        };
    }

    /**
     * @return list<Node|Component>
     *
     * @internal
     */
    public function backgroundNodes(): array
    {
        return $this->background;
    }

    /**
     * The page of another PDF drawn behind this one, from template().
     *
     * @internal
     */
    public function templatePage(): ?PdfPage
    {
        return $this->template;
    }

    /**
     * @return list<Place>
     *
     * @internal
     */
    public function overlayPlaces(): array
    {
        return $this->overlay;
    }

    /**
     * @return list<Node|Component>
     *
     * @internal
     */
    public function bodyNodes(): array
    {
        return $this->body;
    }

    /**
     * @return list<Node|Component>
     *
     * @internal
     */
    public function notesNodes(): array
    {
        return $this->notes;
    }

    /** @internal */
    public function slideLayoutName(): ?string
    {
        return $this->slideLayout;
    }
}
