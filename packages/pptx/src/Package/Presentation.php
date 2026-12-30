<?php

declare(strict_types=1);

namespace Quoin\Pptx\Package;

use Quoin\Office\DeterministicZip;
use Quoin\Paint\DocumentMeta;

/**
 * The .pptx parts: slides and media, and the smallest master, layouts and theme PowerPoint accepts.
 *
 * @internal Engine detail, not public API. It may change in any release.
 */
final class Presentation
{
    /** The least and greatest slide side PowerPoint takes, in points. */
    public const float MIN_SIDE = 72.0;
    public const float MAX_SIDE = 4032.0;
    public const string REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/';
    private const string PML = 'application/vnd.openxmlformats-officedocument.presentationml.';

    /** @var list<Slide> */
    private array $slides = [];
    /** @var array<string, string> bytes by file name */
    private array $media = [];

    /** @param string $font the theme's font, for text people add */
    public function __construct(private readonly string $font)
    {
    }

    /** A new slide at the end. */
    public function slide(): Slide
    {
        return $this->slides[] = new Slide($this);
    }

    /** Keeps a picture, once however often it is used; its file name. */
    public function media(string $bytes, string $extension): string
    {
        $name = 'image' . substr(hash('sha256', $bytes), 0, 16) . '.' . $extension;
        $this->media[$name] = $bytes;

        return $name;
    }

    /** @param list<string> $relationships */
    public static function rels(array $relationships): string
    {
        return Xml::HEAD . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . implode('', $relationships) . '</Relationships>';
    }

    private static function rel(int $id, string $type, string $target): string
    {
        return sprintf('<Relationship Id="rId%d" Type="%s%s" Target="%s"/>', $id, self::REL, $type, $target);
    }

    /** @param array<string, int> $anchors the slide number of each place links jump to */
    public function bytes(float $width, float $height, DocumentMeta $meta, array $anchors): string
    {
        $slides = [];
        foreach ($this->slides as $i => $slide) {
            $name = 'slide' . ($i + 1) . '.xml';
            $slides['ppt/slides/' . $name] = $slide->xml(count($this->slides), $anchors);
            $slides['ppt/slides/_rels/' . $name . '.rels'] = $slide->relsXml();
        }
        $side = static fn (float $v): float => max(self::MIN_SIDE, min(self::MAX_SIDE, $v));
        $types = '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/><Default Extension="jpg" ContentType="image/jpeg"/><Default Extension="gif" ContentType="image/gif"/><Default Extension="bmp" ContentType="image/bmp"/><Default Extension="svg" ContentType="image/svg+xml"/>'
            . '<Override PartName="/ppt/presentation.xml" ContentType="' . self::PML . 'presentation.main+xml"/>'
            . '<Override PartName="/ppt/slideMasters/slideMaster1.xml" ContentType="' . self::PML . 'slideMaster+xml"/>'
            . '<Override PartName="/ppt/slideLayouts/slideLayout1.xml" ContentType="' . self::PML . 'slideLayout+xml"/>'
            . '<Override PartName="/ppt/slideLayouts/slideLayout2.xml" ContentType="' . self::PML . 'slideLayout+xml"/>'
            . '<Override PartName="/ppt/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>';
        $ids = '';
        $rels = [self::rel(1, 'slideMaster', 'slideMasters/slideMaster1.xml')];
        for ($i = 1; $i <= count($this->slides); $i++) {
            $types .= '<Override PartName="/ppt/slides/slide' . $i . '.xml" ContentType="' . self::PML . 'slide+xml"/>';
            $ids .= sprintf('<p:sldId id="%d" r:id="rId%d"/>', 255 + $i, 1 + $i);
            $rels[] = self::rel(1 + $i, 'slide', "slides/slide$i.xml");
        }
        $title = '<p:sp><p:nvSpPr><p:cNvPr id="2" name="Title"/><p:cNvSpPr><a:spLocks noGrp="1"/></p:cNvSpPr><p:nvPr><p:ph type="title"/></p:nvPr></p:nvSpPr><p:spPr>'
            . Xml::xfrm($width * 0.05, $height * 0.05, $width * 0.9, $height * 0.15) . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></p:spPr><p:txBody><a:bodyPr/><a:lstStyle/><a:p><a:r><a:rPr lang="en-US"/><a:t>Title</a:t></a:r></a:p></p:txBody></p:sp>';
        $date = ($meta->createdAt ?? new \DateTimeImmutable('2000-01-01T00:00:00Z'))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        $entries = [
            '[Content_Types].xml' => Xml::HEAD . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' . $types . '</Types>',
            '_rels/.rels' => self::rels([self::rel(1, 'officeDocument', 'ppt/presentation.xml'), '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>']),
            'docProps/core.xml' => Xml::HEAD . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:title>' . Xml::esc($meta->title ?? '') . '</dc:title><dc:subject>' . Xml::esc($meta->subject ?? '') . '</dc:subject><dc:creator>' . Xml::esc($meta->author ?? '') . '</dc:creator><cp:keywords>' . Xml::esc($meta->keywords ?? '') . '</cp:keywords><dcterms:created xsi:type="dcterms:W3CDTF">' . $date . '</dcterms:created><dcterms:modified xsi:type="dcterms:W3CDTF">' . $date . '</dcterms:modified></cp:coreProperties>',
            'ppt/presentation.xml' => Xml::HEAD . '<p:presentation ' . Xml::NS . '><p:sldMasterIdLst><p:sldMasterId id="2147483648" r:id="rId1"/></p:sldMasterIdLst><p:sldIdLst>' . $ids . '</p:sldIdLst>' . sprintf('<p:sldSz cx="%d" cy="%d"/><p:notesSz cx="6858000" cy="9144000"/>', Xml::emu($side($width)), Xml::emu($side($height))) . '</p:presentation>',
            'ppt/_rels/presentation.xml.rels' => self::rels($rels),
            'ppt/slideMasters/slideMaster1.xml' => Xml::HEAD . '<p:sldMaster ' . Xml::NS . '><p:cSld><p:bg><p:bgPr><a:solidFill><a:srgbClr val="FFFFFF"/></a:solidFill><a:effectLst/></p:bgPr></p:bg><p:spTree>' . Xml::ROOT_GROUP . $title . '</p:spTree></p:cSld><p:clrMap bg1="lt1" tx1="dk1" bg2="lt2" tx2="dk2" accent1="accent1" accent2="accent2" accent3="accent3" accent4="accent4" accent5="accent5" accent6="accent6" hlink="hlink" folHlink="folHlink"/><p:sldLayoutIdLst><p:sldLayoutId id="2147483649" r:id="rId1"/><p:sldLayoutId id="2147483650" r:id="rId2"/></p:sldLayoutIdLst><p:txStyles><p:titleStyle/><p:bodyStyle/><p:otherStyle/></p:txStyles></p:sldMaster>',
            'ppt/slideMasters/_rels/slideMaster1.xml.rels' => self::rels([self::rel(1, 'slideLayout', '../slideLayouts/slideLayout1.xml'), self::rel(2, 'slideLayout', '../slideLayouts/slideLayout2.xml'), self::rel(3, 'theme', '../theme/theme1.xml')]),
            'ppt/theme/theme1.xml' => $this->theme(),
        ];
        foreach ([1 => ['titleOnly', 'Title Only', $title], 2 => ['blank', 'Blank', '']] as $n => [$type, $name, $shapes]) {
            $entries["ppt/slideLayouts/slideLayout$n.xml"] = Xml::HEAD . '<p:sldLayout ' . Xml::NS . ' type="' . $type . '"><p:cSld name="' . $name . '"><p:spTree>' . Xml::ROOT_GROUP . $shapes . '</p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sldLayout>';
            $entries["ppt/slideLayouts/_rels/slideLayout$n.xml.rels"] = self::rels([self::rel(1, 'slideMaster', '../slideMasters/slideMaster1.xml')]);
        }
        foreach ($this->media as $name => $data) {
            $entries["ppt/media/$name"] = $data;
        }

        return DeterministicZip::write([...$entries, ...$slides], $meta->createdAt);
    }

    private function theme(): string
    {
        $colors = '';
        foreach (['dk1' => '0F172A', 'lt1' => 'FFFFFF', 'dk2' => '334155', 'lt2' => 'F1F5F9', 'accent1' => '4F46E5', 'accent2' => '0EA5E9', 'accent3' => '10B981', 'accent4' => 'F59E0B', 'accent5' => 'EF4444', 'accent6' => '8B5CF6', 'hlink' => '2563EB', 'folHlink' => '7C3AED'] as $k => $v) {
            $colors .= "<a:$k><a:srgbClr val=\"$v\"/></a:$k>";
        }
        $font = '<a:latin typeface="' . Xml::esc($this->font) . '"/><a:ea typeface=""/><a:cs typeface=""/>';
        $fill = '<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>';
        $line = '<a:ln w="6350">' . $fill . '</a:ln>';
        $effect = '<a:effectStyle><a:effectLst/></a:effectStyle>';

        return Xml::HEAD . '<a:theme xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" name="Quoin"><a:themeElements><a:clrScheme name="Quoin">' . $colors . '</a:clrScheme><a:fontScheme name="Quoin"><a:majorFont>' . $font . '</a:majorFont><a:minorFont>' . $font . '</a:minorFont></a:fontScheme><a:fmtScheme name="Quoin"><a:fillStyleLst>' . str_repeat($fill, 3) . '</a:fillStyleLst><a:lnStyleLst>' . str_repeat($line, 3) . '</a:lnStyleLst><a:effectStyleLst>' . str_repeat($effect, 3) . '</a:effectStyleLst><a:bgFillStyleLst>' . str_repeat($fill, 3) . '</a:bgFillStyleLst></a:fmtScheme></a:themeElements></a:theme>';
    }
}
