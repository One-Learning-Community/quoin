<?php

declare(strict_types=1);

namespace Quoin\Pptx\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Quoin\Backend\DefaultBackend;
use Quoin\Document;
use Quoin\Export\ExportOptions;
use Quoin\Layout\{Fragment, LayoutContext, LayoutEngine, MarkedItem, Paginator, PlacedPage};
use Quoin\OverflowMode;
use Quoin\Paint\{Clip, Op, Opacity, Painter, Tagged, TextRun};
use Quoin\Pptx\PptxExporter;
use Quoin\Pptx\Tests\Support\{Documents, OoxmlValidator};
use Quoin\Style\PageThemes;
use Quoin\Text\{CachedFont, FontRegistry, FontSet};
use Quoin\Toc\TocIndex;

/** Core's visual fixtures and the example documents: each slide has the text the PDF draws on that page, in a valid file. */
final class EveryDocumentTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function documents(): iterable
    {
        return Documents::all();
    }

    #[DataProvider('documents')]
    public function testEverySlideHasItsPagesText(string $file): void
    {
        $doc = Documents::load($file);
        $bytes = $doc->export(new PptxExporter())->bytes();
        $slides = self::slides($bytes);
        $pages = self::pages($doc);

        self::assertCount(count($pages), $slides);
        foreach ($pages as $i => $page) {
            self::assertSame([], self::missing($page, $slides[$i]), 'characters missing from slide ' . ($i + 1));
        }
    }

    /** The validator takes a second a file, so it gets the documents that use the most between them. */
    public function testTheFilesAreValid(): void
    {
        foreach (Documents::all() as $name => [$file]) {
            if (in_array($name, ['fixtures-borders-radius-background', 'fixtures-equations', 'examples-guide', 'examples-report'], true)) {
                OoxmlValidator::assertValid(Documents::load($file)->export(new PptxExporter())->bytes());
            }
        }
    }

    /** @return list<string> the text of each slide */
    private static function slides(string $bytes): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'pptx');
        file_put_contents($path, $bytes);
        $zip = new \ZipArchive();
        $zip->open($path);
        $out = [];
        for ($i = 1; ($xml = $zip->getFromName("ppt/slides/slide$i.xml")) !== false; $i++) {
            $xml = str_replace('‹#›', (string) $i, (string) preg_replace('~<mc:Fallback>.*?</mc:Fallback>~s', '', $xml));
            preg_match_all('~<a:t>([^<]*)</a:t>~', $xml, $m);
            $out[] = html_entity_decode(implode('', $m[1]), ENT_QUOTES | ENT_XML1);
        }
        $zip->close();
        unlink($path);

        return $out;
    }

    /** @return list<string> the text each page draws, without equations, a list's markers and a table of contents' dots */
    private static function pages(Document $doc): array
    {
        $options = new ExportOptions();
        $backend = DefaultBackend::make(false);
        $themes = PageThemes::for($options->theme(), $doc);
        $ctx = new LayoutContext(FontRegistry::fromSet($options->fonts(), $backend), $themes->document(), $backend, OverflowMode::Throw, null, $options->fonts()->fallbacks, 'pptx');
        $ctx->themes = $themes;
        $ctx->traceSources = true;
        $ctx->toc = TocIndex::collect($doc, $themes);
        $placed = (new Paginator(new LayoutEngine($ctx), $ctx))->paginate($doc);
        $math = $ctx->fonts->has(FontSet::MATH_FAMILY) ? $ctx->fonts->mathFont()['handle'] : null;
        $markers = array_map(static fn (PlacedPage $p): string => implode('', array_map(static fn (array $l): string => self::markers($l['fragment']), $p->layers)), $placed);

        $out = [];
        foreach (Painter::paint($placed) as $i => $page) {
            $out[] = self::without(self::drawn($page->ops, $math), $markers[$i]);
        }

        return $out;
    }

    /** @param list<Op> $ops */
    private static function drawn(array $ops, ?CachedFont $math): string
    {
        $out = '';
        foreach ($ops as $op) {
            if ($op instanceof TextRun && $op->font !== $math && preg_match('/^\.{4,}$/', $op->text) !== 1) {
                $out .= $op->text;
            } elseif ($op instanceof Clip || $op instanceof Opacity || $op instanceof Tagged) {
                $out .= self::drawn($op->ops, $math);
            }
        }

        return $out;
    }

    private static function markers(Fragment $f): string
    {
        $node = $f->source?->node;
        $out = $node instanceof MarkedItem && $f->source->resumed === false ? $node->label : '';
        foreach ($f->children() as $child) {
            $out .= self::markers($child['fragment']);
        }

        return $out;
    }

    private static function without(string $text, string $chars): string
    {
        foreach (mb_str_split($chars) as $char) {
            $at = mb_strpos($text, $char);
            if ($at !== false) {
                $text = mb_substr($text, 0, $at) . mb_substr($text, $at + 1);
            }
        }

        return $text;
    }

    /** @return array<string, int> how often each character of $expected is missing from $actual */
    private static function missing(string $expected, string $actual): array
    {
        $count = static fn (string $s): array => array_count_values(mb_str_split((string) preg_replace('/[\s\p{Cf}]+/u', '', $s)));
        $have = $count($actual);
        $missing = [];
        foreach ($count($expected) as $char => $n) {
            if ($n > ($have[$char] ?? 0)) {
                $missing[(string) $char] = $n - ($have[$char] ?? 0);
            }
        }

        return $missing;
    }
}
