<?php

declare(strict_types=1);

namespace Quoin\Pptx\Map;

use Phactorial\MathRender;
use Quoin\Backend\Backend;
use Quoin\{Equation, Image, QrCode, Svg};
use Quoin\Export\{Fidelity, LoadedImage};
use Quoin\Layout\{Fragment, Source};
use Quoin\Office\{PictureFormat, Raster};
use Quoin\Paint\{Clip, DrawImage, DrawSvg};
use Quoin\Pptx\Package\{Slide, Xml};
use Quoin\Support\AltText;
use Quoin\Vector\SvgDocument;

/**
 * Images, SVG and QR codes as pictures, placed and cropped as the layout drew them.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class Pictures
{
    public function __construct(private readonly Raster $raster, private readonly Fidelity $fidelity, private readonly Backend $backend, private readonly Palette $palette)
    {
    }

    /** The picture, or null when nothing could be drawn (reported). */
    public function write(Image|QrCode|Svg $node, Fragment $f, Source $source, Slide $slide, float $x, float $y, ?string $href = null): ?string
    {
        $draw = $clip = null;
        foreach ($f->ops() as $op) {
            $inner = $op instanceof Clip ? ($op->ops[0] ?? null) : $op;
            if ($inner instanceof DrawImage || $inner instanceof DrawSvg) {
                [$draw, $clip] = [$inner, $op instanceof Clip ? $op : null];
            }
        }
        $s = $source->style;
        if ($node instanceof QrCode) {
            // Drawn afresh, as for Word: Imagick loses a styled code's gradient when it reads it as SVG.
            $left = $s->padding->left->points + $s->borderWidth->left->points;
            $top = $s->padding->top->points + $s->borderWidth->top->points;
            $side = min($f->width - $s->padding->horizontal() - $s->borderWidth->horizontal(), $f->height - $s->padding->vertical() - $s->borderWidth->vertical());
            $png = null;
            if ($side > 0.0) {
                $png = $this->raster->styledQr($node, $this->palette->ink($s->color), Raster::pixels($side));
                if ($png === null && $node->design() !== null) {
                    $this->fidelity->approximated('styled QR code', $source->path);
                }
                $png ??= $this->raster->qr($node, $this->palette->ink($s->color), Raster::pixels($side));
            }

            return $png === null ? $this->dropped($node, $source) : $this->picture($slide, $slide->picture($png, 'png'), null, AltText::spoken($node), $x + $left, $y + $top, $side, $side, '', $href);
        }
        if ($draw === null || $draw->width <= 0.0 || $draw->height <= 0.0) {
            return null;
        }
        $svg = null;
        if ($draw instanceof DrawSvg) {
            $drawn = $this->svg($draw->svg, $draw->width, $draw->height, $slide);
            if ($drawn === null) {
                return $this->dropped($node, $source);
            }
            [$rel, $svg] = $drawn;
            if ($draw->svg->hasText) {
                $this->fidelity->approximated('SVG text in the system\'s fonts', $source->path);
            }
        } else {
            assert($node instanceof Image);
            $loaded = LoadedImage::load($node, $this->backend);
            $image = $this->raster->forOffice($loaded->bytes, $loaded->mime);
            if ($image === null) {
                $this->fidelity->dropped('image type ' . $loaded->mime, $source->path);

                return null;
            }
            $rel = $slide->picture($image[0], $image[1] === PictureFormat::Jpeg ? 'jpg' : $image[1]->value);
        }

        // What shows is the drawing within its clip; the rest of the drawing is cropped away.
        $l = max($draw->x, $clip->x ?? $draw->x);
        $t = max($draw->y, $clip->y ?? $draw->y);
        $r = min($draw->x + $draw->width, $clip === null ? INF : $clip->x + $clip->width);
        $b = min($draw->y + $draw->height, $clip === null ? INF : $clip->y + $clip->height);
        $cut = array_map(static fn (float $v): int => max(0, (int) round($v * 100000)), [
            ($l - $draw->x) / $draw->width,
            ($t - $draw->y) / $draw->height,
            ($draw->x + $draw->width - $r) / $draw->width,
            ($draw->y + $draw->height - $b) / $draw->height,
        ]);
        $crop = array_sum($cut) === 0 ? '' : vsprintf('<a:srcRect l="%d" t="%d" r="%d" b="%d"/>', $cut);

        return $this->picture($slide, $rel, $svg, AltText::spoken($node), $x + $l, $y + $t, $r - $l, $b - $t, $crop, $href);
    }

    /** An equation drawn as a picture, for programs that don't read PowerPoint's; null when it can't be drawn. */
    public function equation(Equation $e, Source $source, Slide $slide, float $x, float $y, float $width, float $height): ?string
    {
        $c = $this->palette->ink($source->style->color);
        $png = null;
        // A very large one is drawn coarser, to stay under the renderer's limit on pixels.
        for ($scale = Raster::DPI / 72; $png === null && $scale > 0.2; $scale /= 2) {
            try {
                $png = MathRender::of($e->math())->display()->png($source->style->fontSize, $scale, sprintf('#%02x%02x%02x', $c->r, $c->g, $c->b));
            } catch (\InvalidArgumentException) {
                continue;
            } catch (\RuntimeException) {
                return null;
            }
        }
        if ($png === null) {
            return null;
        }
        $free = $width - $png->width;
        $x += match ($source->style->textAlign->value) {
            'center' => $free / 2,
            'right' => $free,
            default => 0.0,
        };

        return $this->picture($slide, $slide->picture($png->bytes, 'png'), null, $e->altText() ?? $png->alt, $x, $y + ($height - $png->height) / 2, $png->width, $png->height, '');
    }

    /** @return ?array{string, string} relationships of the PNG every program shows, and of the SVG newer ones prefer */
    private function svg(SvgDocument $doc, float $width, float $height, Slide $slide): ?array
    {
        [$w, $h] = [Raster::pixels($width), Raster::pixels($height)];
        $png = $this->raster->svg($doc, $w, $h);
        // The embedded SVG has everything external taken out, like the PNG: PowerPoint must not fetch anything.
        $xml = Raster::contained($doc->xml, $w, $h);

        return $png === null || $xml === null ? null : [$slide->picture($png, 'png'), $slide->picture($xml, 'svg')];
    }

    private function dropped(Image|QrCode|Svg $node, Source $source): null
    {
        $this->fidelity->dropped($node->debugName(), $source->path);

        return null;
    }

    private function picture(Slide $slide, string $rel, ?string $svg, ?string $alt, float $x, float $y, float $w, float $h, string $crop, ?string $href = null): string
    {
        $id = $slide->id();
        $vector = $svg === null ? '' : '<a:extLst><a:ext uri="{96DAC541-7B7A-43D3-8B79-37D633B846F1}"><asvg:svgBlip xmlns:asvg="http://schemas.microsoft.com/office/drawing/2016/SVG/main" r:embed="' . $svg . '"/></a:ext></a:extLst>';

        return '<p:pic><p:nvPicPr><p:cNvPr id="' . $id . '" name="Picture ' . $id . '" descr="' . Xml::esc($alt ?? '') . ($href === null ? '"/>' : '">' . $slide->click($href) . '</p:cNvPr>') . '<p:cNvPicPr><a:picLocks noChangeAspect="1"/></p:cNvPicPr><p:nvPr/></p:nvPicPr><p:blipFill><a:blip r:embed="'
            . $rel . '">' . $vector . '</a:blip>' . $crop . '<a:stretch><a:fillRect/></a:stretch></p:blipFill><p:spPr>' . Xml::xfrm($x, $y, $w, $h) . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></p:spPr></p:pic>';
    }
}
