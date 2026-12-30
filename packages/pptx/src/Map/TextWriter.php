<?php

declare(strict_types=1);

namespace Quoin\Pptx\Map;

use Quoin\Export\Fidelity;
use Quoin\Layout\{Fragment, Source};
use Quoin\Office\LineMetrics;
use Quoin\{Equation, PageNumber, Text};
use Quoin\Paint\{Clip, Op, Opacity, Tagged, TextRun};
use Quoin\Pptx\Package\{Slide, Xml};
use Quoin\Style\{ComputedStyle, TextAlign, Theme, WhiteSpace};
use Quoin\Text\{CachedFont, FontSet};
use Quoin\Value\Color;

/**
 * Text nodes as DrawingML paragraphs and runs.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class TextWriter
{
    private const string SPACES = " \t\n\r\f";

    /** Characters the layout breaks at or leaves out when it draws a line: spaces and invisible formatting ones. */
    private const string UNDRAWN = '/[\s\p{Cf}]+/u';

    private Theme $theme;
    /** The math font once an equation used it: its glyphs sit on several baselines within one line. */
    private ?CachedFont $mathFont = null;
    /** @var \WeakMap<Text, int> how many drawn characters of a text split over slides are already written */
    private \WeakMap $written;

    public function __construct(private readonly FontSet $fonts, private readonly LineMetrics $metrics, private readonly Fidelity $fidelity, public readonly Maths $maths, public readonly Palette $palette, private readonly string $lang)
    {
        $this->theme = Theme::default();
        $this->written = new \WeakMap();
    }

    /** Speaker notes keep only what they say: sizes, fonts and colors are the notes page's own. */
    public bool $notes = false;

    /** On for the slide's title, which the template has a color for. */
    public bool $title = false;

    /** The page's theme, and the math font if anything has used it. */
    public function useTheme(Theme $theme, ?CachedFont $mathFont): void
    {
        $this->theme = $theme;
        $this->mathFont = $mathFont;
    }

    /** A laid-out text as one paragraph: the whole text, or the part of it that is on this slide. */
    public function textOf(Fragment $f, Source $source, Slide $slide, string $attrs = '', float $before = 0.0, string $bullet = '<a:buNone/>', ?string $href = null, ?Color $highlight = null): string
    {
        $t = $source->node;
        assert($t instanceof Text);
        $weight = $source->style->fontWeight;
        if (!$this->notes && $weight !== 400 && $weight !== 700 && !$source->resumed) {
            $this->fidelity->approximated('font weight ' . $weight, $source->path);
        }
        if (!$source->resumed && !$source->unfinished) {
            return $this->paragraph($t, $source->style, $slide, $source->path, $attrs, $before, $bullet, $href, highlight: $highlight);
        }
        // Lines are matched to the text by counting the characters they draw, so each part keeps its spans and links.
        $from = $source->resumed ? $this->written[$t] ?? 0 : 0;
        $to = null;
        if ($source->unfinished) {
            $to = $from;
            foreach (self::textRuns($f->ops()) as $run) {
                $to += $run->font === $this->mathFont ? 0 : self::drawn($run->text);
            }
            $this->written[$t] = $to;
        }

        return $this->paragraph($t, $source->style, $slide, $source->path, $attrs, $before, $bullet, $href, $from, $to, $highlight);
    }

    private static function drawn(string $text): int
    {
        return mb_strlen(preg_replace(self::UNDRAWN, '', $text) ?? $text);
    }

    /** The part of $text whose drawn characters, counted from $at, lie from $from up to $to. */
    private static function part(string $text, int &$at, int $from, ?int $to): string
    {
        $out = $spaces = '';
        foreach (mb_str_split($text) as $char) {
            if (preg_match(self::UNDRAWN, $char) === 1) {
                $spaces .= $char;
                continue;
            }
            if ($at >= $from && ($to === null || $at < $to)) {
                // The spaces at the break itself go with the line that ends there; an indent after it stays.
                $break = strrpos($spaces, "\n");
                $out .= $at > $from || $from === 0 ? $spaces : ($break === false ? '' : substr($spaces, $break + 1));
                $out .= $char;
            }
            $spaces = '';
            $at++;
        }
        if ($at > $from && ($to === null || $at < $to)) {
            $out .= $spaces;
        }

        return $out;
    }

    /** @param ?int $to the drawn character to stop before; null for the rest of the text */
    private function paragraph(Text $t, ComputedStyle $s, Slide $slide, string $path, string $attrs = '', float $before = 0.0, string $bullet = '<a:buNone/>', ?string $href = null, int $from = 0, ?int $to = null, ?Color $highlight = null): string
    {
        $runs = '';
        $at = 0;
        $sliced = $from > 0 || $to !== null;
        // Whitespace collapses as in the PDF: one space for a run of them, none at a line's start.
        $open = false;
        foreach ($t->spanList() as $span) {
            $cs = $s->child($this->theme->spanStyle($span));
            $here = $at >= $from && ($to === null || $at < $to);
            if ($span->lineBreak) {
                if (!$here || ($sliced && $runs === '')) {
                    continue;
                }
                $runs .= '<a:br>' . $this->runProps($cs, $slide) . '</a:br>';
                $open = false;
                continue;
            }
            $text = $span->text;
            if ($span->math !== null) {
                if (!$here) {
                    continue;
                }
                $runs .= $this->maths->inline($span->math, $cs, $this->runProps($cs, $slide), $span->altText());
                $open = true;
                continue;
            }
            if ($cs->isInlineBox() && !$this->notes) {
                $this->fidelity->approximated('badge in a line, written as highlighted text', $path);
            }
            if ($cs->whiteSpace !== WhiteSpace::PreWrap) {
                $text = preg_replace('/[' . self::SPACES . ']+/', ' ', $text) ?? $text;
                $text = $open ? $text : ltrim($text, ' ');
            }
            if ($sliced) {
                $text = self::part($text, $at, $from, $to);
            }
            if ($text === '') {
                continue;
            }
            $open = !str_ends_with($text, ' ');
            $lines = explode("\n", $text);
            foreach ($lines as $i => $line) {
                $runs .= $i > 0 ? '<a:br>' . $this->runProps($cs, $slide) . '</a:br>' : '';
                $runs .= $line === '' ? '' : '<a:r>' . $this->runProps($cs, $slide, $span->href ?? $href, highlight: $highlight) . '<a:t>' . Xml::esc($line) . '</a:t></a:r>';
            }
        }

        return $this->wrap($runs, $s, $slide, $attrs, $before, $bullet);
    }

    /** The number of the slide a heading is on. */
    public function slideOf(string $anchor, ComputedStyle $s, Slide $slide): string
    {
        return $this->wrap('<a:r>' . $this->runProps($s, $slide) . '<a:t>' . Slide::numberOf($anchor) . '</a:t></a:r>', $s, $slide, align: TextAlign::Right);
    }

    public function pageNumber(PageNumber $n, ComputedStyle $s, Slide $slide): string
    {
        $runs = '';
        foreach (preg_split('/(\{page\}|\{total\})/', $n->format(), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            if ($part === '{page}') {
                $runs .= '<a:fld id="{B6F15528-21DE-4FAA-801E-634DDDAF4B2B}" type="slidenum">' . $this->runProps($s, $slide) . '<a:t>‹#›</a:t></a:fld>';
                continue;
            }
            if ($part === '{total}') {
                $runs .= '<a:r>' . $this->runProps($s, $slide) . '<a:t>' . Slide::TOTAL . '</a:t></a:r>';
                continue;
            }
            $runs .= '<a:r>' . $this->runProps($s, $slide) . '<a:t>' . Xml::esc($part) . '</a:t></a:r>';
        }

        return $this->wrap($runs, $s, $slide);
    }

    public function equation(Equation $e, ComputedStyle $s, Slide $slide, string $attrs = '', float $before = 0.0, string $bullet = '<a:buNone/>'): string
    {
        return $this->wrap($this->maths->block($e->math(), $s, $this->runProps($s, $slide), $e->altText()), $s, $slide, $attrs, $before, $bullet, single: true);
    }

    /** How many lines the layout broke the text into. */
    public function lines(Fragment $f): int
    {
        $baselines = [];
        foreach (self::textRuns($f->ops()) as $run) {
            if ($run->font !== $this->mathFont) {
                $baselines[(string) round($run->baseline, 2)] = true;
            }
        }

        return count($baselines);
    }

    /**
     * Goes back to what marks() gave, when a box turns out not to fit one text body.
     *
     * @param \WeakMap<Text, int> $written
     */
    public function rewind(\WeakMap $written): void
    {
        $this->written = $written;
    }

    /** @return \WeakMap<Text, int> */
    public function marks(): \WeakMap
    {
        return clone $this->written;
    }

    /**
     * @param list<Op> $ops
     * @return iterable<TextRun>
     */
    public static function textRuns(array $ops): iterable
    {
        foreach ($ops as $op) {
            if ($op instanceof TextRun) {
                yield $op;
            } elseif ($op instanceof Clip || $op instanceof Opacity || $op instanceof Tagged) {
                yield from self::textRuns($op->ops);
            }
        }
    }

    private function wrap(string $runs, ComputedStyle $s, Slide $slide, string $attrs = '', float $before = 0.0, string $bullet = '<a:buNone/>', bool $single = false, ?TextAlign $align = null): string
    {
        if ($this->notes) {
            return '<a:p><a:pPr' . $attrs . '><a:spcBef><a:spcPts val="' . max(0, (int) round($before * 100)) . '"/></a:spcBef>' . $bullet . '</a:pPr>' . $runs . '</a:p>';
        }
        $algn = match ($align ?? $s->textAlign) {
            TextAlign::Left => 'l',
            TextAlign::Center => 'ctr',
            TextAlign::Right => 'r',
            TextAlign::Justify => 'just',
        };
        // A template's title may be indented.
        $attrs = $attrs === '' ? ' marL="0" indent="0"' : $attrs;
        $spacing = $single ? 100000 : (int) round(100000 * $s->lineHeight / $this->metrics->natural($s->fontFamily));

        return sprintf('<a:p><a:pPr algn="%s"%s><a:lnSpc><a:spcPct val="%d"/></a:lnSpc><a:spcBef><a:spcPts val="%d"/></a:spcBef><a:spcAft><a:spcPts val="0"/></a:spcAft>%s</a:pPr>%s%s</a:p>', $algn, $attrs, $spacing, max(0, (int) round($before * 100)), $bullet, $runs, $this->runProps($s, $slide, tag: 'a:endParaRPr'));
    }

    private function runProps(ComputedStyle $s, Slide $slide, ?string $href = null, string $tag = 'a:rPr', ?Color $highlight = null): string
    {
        $attrs = sprintf(' lang="%s" sz="%d" b="%d" i="%d"', Xml::esc($this->lang), (int) round($s->fontSize * 100), $s->fontWeight >= 600 ? 1 : 0, $s->italic ? 1 : 0)
            . ($s->underline ? ' u="sng"' : ' u="none"')
            // Said even when off: a template's title may be in capitals, or spaced.
            . ($s->strike ? ' strike="sngStrike"' : '') . ' cap="none"' . sprintf(' spc="%d"', (int) round($s->letterSpacing * 100));
        if ($this->notes) {
            $kept = preg_replace('/ (sz|cap|spc)="[^"]*"/', '', $attrs);

            return "<$tag$kept>" . ($href === null ? '' : $slide->click($href)) . "</$tag>";
        }
        $font = Xml::esc($this->fonts->wordName($s->fontFamily));
        // The box's own background is its shape's fill; only a span's is a highlight.
        $behind = $highlight ?? ($tag === 'a:rPr' ? $s->background : null);
        $marked = !$this->palette->highlights($behind) ? '' : str_replace(['<a:solidFill>', '</a:solidFill>'], ['<a:highlight>', '</a:highlight>'], $this->palette->fill($behind));
        $color = $this->palette->on($behind, fn (): string => $this->title && $this->palette->leavesTitle($s->color) ? '' : $this->palette->fill($s->color));
        $link = $href === null ? '' : $slide->click($href, text: true);

        return "<$tag$attrs>" . $color . $marked . "<a:latin typeface=\"$font\"/><a:ea typeface=\"$font\"/><a:cs typeface=\"$font\"/>" . $link . "</$tag>";
    }
}
