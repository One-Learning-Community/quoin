<?php

declare(strict_types=1);

namespace Quoin\Pptx\Package;

/**
 * One slide being written: its shapes, and the pictures and links they refer to. What needs every slide laid out first
 * (the slide count, a heading's slide) is written as a mark between two U+0001, which Xml::esc() keeps out of any text,
 * and filled in by xml().
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class Slide
{
    /** The number of slides. */
    public const string TOTAL = "\x01total\x01";
    /** What the layout calls its title. */
    public const string TITLE = "\x01title\x01";

    private const string MC = 'http://schemas.openxmlformats.org/markup-compatibility/2006';
    private const string OWN_COLOR = '<a:extLst><a:ext uri="{A12FA001-AC4F-418D-AE19-62706E023703}"><ahyp:hlinkClr xmlns:ahyp="http://schemas.microsoft.com/office/drawing/2018/hyperlinkcolor" val="tx"/></a:ext></a:extLst>';
    private const string A14 = 'http://schemas.microsoft.com/office/drawing/2010/main';

    /** @var non-empty-list<array{shapes: list<string>, loose: bool, opacity: float}> the slide's shapes, then those of each open group */
    private array $open = [['shapes' => [], 'loose' => true, 'opacity' => 1.0]];
    /** @var array<string, array{string, string}> id and XML by type and target */
    private array $rels = [];
    private int $nextId = 2;
    public bool $hasTitle = false;
    /** The name of the template's layout to use; null to pick one. */
    public ?string $layout = null;
    /** The speaker notes, which have links of their own. */
    public ?self $notes = null;

    public function __construct(private readonly Presentation $presentation)
    {
    }

    public function id(): int
    {
        return $this->nextId++;
    }

    /** @param bool $groupable false for a title or a table, which PowerPoint doesn't take in a group */
    public function add(string $xml, bool $groupable = true): void
    {
        $last = count($this->open) - 1;
        $this->open[$last]['shapes'][] = $xml;
        $this->open[$last]['loose'] = $this->open[$last]['loose'] || !$groupable;
    }

    /**
     * A shape in two versions: $native for programs that read PowerPoint 2010's additions (equations), $fallback for
     * the rest.
     */
    public function addEither(string $native, string $fallback, bool $groupable = true): void
    {
        $this->add('<mc:AlternateContent xmlns:mc="' . self::MC . '"><mc:Choice xmlns:a14="' . self::A14 . '" Requires="a14">'
            . $native . '</mc:Choice><mc:Fallback>' . $fallback . '</mc:Fallback></mc:AlternateContent>', $groupable);
    }

    /**
     * The shapes added until endGroup() move together when $moves, and are faded to $opacity: PowerPoint has no opacity
     * for a group, so each color and picture takes it.
     */
    public function beginGroup(bool $moves = true, float $opacity = 1.0): void
    {
        $this->open[] = ['shapes' => [], 'loose' => !$moves, 'opacity' => $opacity];
    }

    /** Closes the group, at its box on the slide. A single shape, or one that can't be grouped, is left as it is. */
    public function endGroup(float $x, float $y, float $width, float $height): void
    {
        if (count($this->open) < 2) {
            throw new \LogicException('No group is open.');
        }
        $group = array_pop($this->open);
        if ($group['opacity'] < 1.0) {
            $group['shapes'] = array_map(static fn (string $s): string => Xml::fade($s, $group['opacity']), $group['shapes']);
        }
        if ($group['loose'] || count($group['shapes']) < 2) {
            foreach ($group['shapes'] as $shape) {
                $this->add($shape, !$group['loose']);
            }

            return;
        }
        $id = $this->id();
        $this->add('<p:grpSp><p:nvGrpSpPr><p:cNvPr id="' . $id . '" name="Group ' . $id . '"/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr>'
            . Xml::groupXfrm($x, $y, $width, $height) . '</p:grpSpPr>' . implode('', $group['shapes']) . '</p:grpSp>');
    }

    /**
     * The click action for a link, or for "#name" a jump to the slide that place is on.
     *
     * @param bool $text on a run of text, which then keeps its own color rather than the theme's for links
     */
    public function click(string $href, bool $text = false): string
    {
        if (str_starts_with($href, '#')) {
            return "\x01jump:" . substr($href, 1) . "\x01";
        }

        return '<a:hlinkClick r:id="' . $this->rel('hyperlink', $href, true) . '"' . ($text ? '>' . self::OWN_COLOR . '</a:hlinkClick>' : '/>');
    }

    /** The number of the slide a place in the document is on. */
    public static function numberOf(string $anchor): string
    {
        return "\x01number:$anchor\x01";
    }

    public function picture(string $bytes, string $extension): string
    {
        return $this->rel('image', '../media/' . $this->presentation->media($bytes, $extension), false);
    }

    private function rel(string $type, string $target, bool $external): string
    {
        $key = "$type $target";
        if (isset($this->rels[$key])) {
            return $this->rels[$key][0];
        }
        $id = 'rId' . (count($this->rels) + 2);
        $this->rels[$key] = [$id, sprintf('<Relationship Id="%s" Type="%s%s" Target="%s"%s/>', $id, Presentation::REL, $type, Xml::esc($target), $external ? ' TargetMode="External"' : '')];

        return $id;
    }

    /**
     * The slide's XML; call it before relsXml(), which lists the slides it jumps to.
     *
     * @param array<string, int> $anchors the slide number of each place
     * @param string $title the kind of title the layout has: title or ctrTitle
     * @param string $map how the slide's colors relate to the theme's, as the layout says
     */
    public function xml(int $total, array $anchors, string $title, string $map): string
    {
        return Xml::HEAD . '<p:sld ' . Xml::NS . '><p:cSld><p:spTree>' . Xml::ROOT_GROUP . $this->shapes($total, $anchors, $title)
            . '</p:spTree></p:cSld>' . $map . '</p:sld>';
    }

    /**
     * The XML of speaker notes, whose paragraphs were added in place of shapes.
     *
     * @param array<string, int> $anchors
     */
    public function notesXml(int $total, array $anchors): string
    {
        return Xml::HEAD . '<p:notes ' . Xml::NS . '><p:cSld><p:spTree>' . Xml::ROOT_GROUP
            . '<p:sp><p:nvSpPr><p:cNvPr id="2" name="Slide Image"/><p:cNvSpPr><a:spLocks noGrp="1" noRot="1" noChangeAspect="1"/></p:cNvSpPr><p:nvPr><p:ph type="sldImg"/></p:nvPr></p:nvSpPr><p:spPr/></p:sp>'
            . '<p:sp><p:nvSpPr><p:cNvPr id="3" name="Notes"/><p:cNvSpPr><a:spLocks noGrp="1"/></p:cNvSpPr><p:nvPr><p:ph type="body" idx="1"/></p:nvPr></p:nvSpPr><p:spPr/><p:txBody><a:bodyPr/><a:lstStyle/>' . $this->shapes($total, $anchors, 'title')
            . '</p:txBody></p:sp></p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:notes>';
    }

    /** @param array<string, int> $anchors */
    private function shapes(int $total, array $anchors, string $title): string
    {
        return preg_replace_callback('/\x01(total|title|number|jump)(?::([^\x01]*))?\x01/', function (array $m) use ($total, $anchors, $title): string {
            if ($m[1] === 'total' || $m[1] === 'title') {
                return $m[1] === 'total' ? (string) $total : $title;
            }
            $slide = $anchors[$m[2] ?? ''] ?? null;

            return match (true) {
                $slide === null => '',
                $m[1] === 'number' => (string) $slide,
                default => '<a:hlinkClick r:id="' . $this->rel('slide', "../slides/slide$slide.xml", false) . '" action="ppaction://hlinksldjump"/>',
            };
        }, implode('', $this->open[0]['shapes'])) ?? '';
    }

    /** @param list<string> $first the relationships to the slide's own parts */
    public function relsXml(array $first): string
    {
        return Presentation::rels([...$first, ...array_column($this->rels, 1)]);
    }
}
