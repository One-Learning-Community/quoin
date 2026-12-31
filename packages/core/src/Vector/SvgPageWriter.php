<?php

declare(strict_types=1);

namespace Quoin\Vector;

use Quoin\Backend\ImageFormat;
use Quoin\Backend\PhpPdf\PhpPdfBackend;
use Quoin\Paint\{Anchor, Bookmark, Clip, DrawImage, DrawPdfPage, DrawSvg, Line, Link, Op, Opacity, PageDisplayList, Rect, Tagged, TextRun};
use Quoin\Value\Color;

/**
 * Writes a painted page as one self-contained SVG that looks like the page in the PDF.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class SvgPageWriter
{
    /** Stands for the page's id prefix until its content is known. No SVG source or link can contain it. */
    private const string PREFIX = "\0";

    private OutlinedText $text;
    private EmbeddedSvg $svgs;
    private string $clipDefs = '';
    private string $imageDefs = '';
    /** @var array<string, array{string, float, float}> the page's images by handle id: their id here, and the size they are defined at */
    private array $images = [];
    private int $clips = 0;

    /** @param PhpPdfBackend $backend the one the pages were laid out with, keeping its image bytes */
    public function __construct(private readonly PhpPdfBackend $backend)
    {
        $this->text = new OutlinedText(self::PREFIX);
        $this->svgs = new EmbeddedSvg($this->text, self::PREFIX);
    }

    /** @param string $label what a screen reader says for the page */
    public function write(PageDisplayList $page, string $label): string
    {
        $this->text = new OutlinedText(self::PREFIX);
        $this->svgs = new EmbeddedSvg($this->text, self::PREFIX);
        [$this->clipDefs, $this->clips, $this->imageDefs, $this->images] = ['', 0, '', []];
        $body = $this->ops($page->ops, 1.0);
        $body = '<defs>' . $this->text->defs() . $this->svgs->defs() . $this->imageDefs . $this->clipDefs . '</defs>' . self::background($page) . $body;
        // Ids are shared by everything inline in a web page, so a different page needs different ones.
        $body = str_replace(self::PREFIX, 'q' . substr(sha1($body), 0, 8), $body);
        [$w, $h] = [OutlinedText::number($page->width), OutlinedText::number($page->height)];

        return "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"{$w}pt\" height=\"{$h}pt\" viewBox=\"0 0 $w $h\" role=\"img\" aria-label=\"" . self::escape($label) . "\">$body</svg>";
    }

    private static function background(PageDisplayList $page): string
    {
        return sprintf('<rect width="%s" height="%s" fill="#fff"/>', OutlinedText::number($page->width), OutlinedText::number($page->height));
    }

    /**
     * @param list<Op> $ops
     * @param float $alpha the opacity of the groups around these; as in the PDF, each shape takes it on its own
     */
    private function ops(array $ops, float $alpha): string
    {
        $out = '';
        foreach ($ops as $op) {
            $out .= match (true) {
                $op instanceof TextRun => $op->color->isTransparent() ? '' : $this->text->run($op->text, $op->font, $op->x, $op->baseline, $op->size, $op->letterSpacing, self::paint('fill', $op->color, $alpha)),
                $op instanceof Rect => self::rect($op, $alpha),
                $op instanceof Line => self::line($op, $alpha),
                $op instanceof DrawImage => $this->image($op, $alpha),
                $op instanceof DrawSvg => $this->svgs->draw($op, $alpha),
                $op instanceof Clip => $this->clip($op, $alpha),
                $op instanceof Opacity => $op->alpha <= 0.0 ? '' : $this->ops($op->ops, $alpha * min(1.0, $op->alpha)),
                $op instanceof Tagged => $this->ops($op->ops, $alpha),
                $op instanceof Link => self::link($op),
                // The exporter has reported a page of another PDF as dropped.
                $op instanceof DrawPdfPage, $op instanceof Anchor, $op instanceof Bookmark => '',
                default => throw new \LogicException('Unsupported op ' . $op::class),
            };
        }

        return $out;
    }

    private static function rect(Rect $r, float $alpha): string
    {
        $radius = min($r->radius, $r->width / 2, $r->height / 2);
        $shape = '<rect' . self::box($r) . ($radius > 0.0 ? ' rx="' . OutlinedText::number($radius) . '"' : '');
        $out = $r->fill === null || $r->fill->isTransparent() ? '' : $shape . self::paint('fill', $r->fill, $alpha) . '/>';
        if ($r->stroke !== null && !$r->stroke->isTransparent() && $r->strokeWidth > 0) {
            $out .= $shape . ' fill="none" stroke-width="' . OutlinedText::number($r->strokeWidth) . '"' . self::paint('stroke', $r->stroke, $alpha) . '/>';
        }

        return $out;
    }

    private static function line(Line $l, float $alpha): string
    {
        if ($l->color->isTransparent()) {
            return '';
        }
        $n = OutlinedText::number(...);

        return sprintf('<path d="M%s %sL%s %s" stroke-width="%s"%s%s/>', $n($l->x1), $n($l->y1), $n($l->x2), $n($l->y2), $n($l->width), self::paint('stroke', $l->color, $alpha), $l->dashed ? sprintf(' stroke-dasharray="%s %s"', $n(3 * $l->width), $n(2 * $l->width)) : '');
    }

    /** Each image is embedded once and placed where it is used, like a glyph. */
    private function image(DrawImage $op, float $alpha): string
    {
        if ($op->width <= 0.0 || $op->height <= 0.0) {
            return '';
        }
        $n = OutlinedText::number(...);
        if (!isset($this->images[$op->image->id()])) {
            $bytes = $this->backend->imageBytes($op->image);
            $id = self::PREFIX . '-i' . count($this->images);
            $this->images[$op->image->id()] = [$id, $op->width, $op->height];
            // The PDF ignores a photo's rotation flag; a browser would follow it.
            $this->imageDefs .= "<image id=\"$id\" width=\"{$n($op->width)}\" height=\"{$n($op->height)}\" preserveAspectRatio=\"none\" style=\"image-orientation:none\" href=\"data:" . ImageFormat::sniff($bytes) . ';base64,' . base64_encode($bytes) . '"/>';
        }
        [$id, $w, $h] = $this->images[$op->image->id()];
        $place = $op->width === $w && $op->height === $h
            ? " x=\"{$n($op->x)}\" y=\"{$n($op->y)}\""
            : sprintf(' transform="matrix(%s 0 0 %s %s %s)"', $n($op->width / $w, 7), $n($op->height / $h, 7), $n($op->x), $n($op->y));

        return "<use href=\"#$id\"$place" . ($alpha < 1.0 ? " opacity=\"{$n($alpha)}\"" : '') . '/>';
    }

    private function clip(Clip $op, float $alpha): string
    {
        $id = self::PREFIX . '-c' . $this->clips++;
        $this->clipDefs .= "<clipPath id=\"$id\"><rect" . self::box($op) . '/></clipPath>';

        return "<g clip-path=\"url(#$id)\">" . $this->ops($op->ops, $alpha) . '</g>';
    }

    /** A link within the document is left out: its target may be on another page, which is another file. */
    private static function link(Link $l): string
    {
        return str_starts_with($l->uri, '#') ? '' : '<a href="' . self::escape($l->uri) . '"><rect' . self::box($l) . ' fill-opacity="0"/></a>';
    }

    private static function box(Rect|Clip|Link $op): string
    {
        return sprintf(' x="%s" y="%s" width="%s" height="%s"', OutlinedText::number($op->x), OutlinedText::number($op->y), OutlinedText::number($op->width), OutlinedText::number($op->height));
    }

    /** @param 'fill'|'stroke' $kind */
    private static function paint(string $kind, Color $c, float $alpha): string
    {
        $alpha *= $c->alpha;

        return sprintf(' %s="#%02x%02x%02x"', $kind, $c->r, $c->g, $c->b) . ($alpha < 1.0 ? " $kind-opacity=\"" . OutlinedText::number($alpha) . '"' : '');
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
    }
}
