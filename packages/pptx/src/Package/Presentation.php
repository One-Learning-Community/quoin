<?php

declare(strict_types=1);

namespace Quoin\Pptx\Package;

use Quoin\Office\DeterministicZip;
use Quoin\Paint\DocumentMeta;

/**
 * The .pptx parts: slides, their notes and media, on the masters and layouts of a template.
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

    /** @param string $font for the notes, when the template has no master for them */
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

    public static function rel(string $id, string $type, string $target): string
    {
        return sprintf('<Relationship Id="%s" Type="%s%s" Target="%s"/>', $id, self::REL, $type, Xml::esc($target));
    }

    /** @param array<string, int> $anchors the slide number of each place links jump to */
    public function bytes(Template $template, DocumentMeta $meta, array $anchors): string
    {
        $slides = $parts = [];
        $types = [];
        $count = count($this->slides);
        foreach ($this->slides as $i => $slide) {
            $n = $i + 1;
            $part = "ppt/slides/slide$n.xml";
            $layout = $template->layout($slide->layout, $slide->hasTitle);
            $rels = [self::rel('rId1', 'slideLayout', $template->fromSlide($layout['part']))];
            if ($slide->notes !== null) {
                $notes = "ppt/notesSlides/notesSlide$n.xml";
                $rels[] = self::rel('quoinNotes', 'notesSlide', "../notesSlides/notesSlide$n.xml");
                $parts[$notes] = $slide->notes->notesXml($count, $anchors);
                $parts[Template::relsOf($notes)] = $slide->notes->relsXml([
                    self::rel('rId1', 'notesMaster', $template->fromSlide($template->needNotesMaster($this->font))),
                    self::rel('quoinSlide', 'slide', "../slides/slide$n.xml"),
                ]);
                $types[$notes] = self::PML . 'notesSlide+xml';
            }
            $parts[$part] = $slide->xml($count, $anchors, $layout['title'] ?? 'title', $layout['map']);
            $parts[Template::relsOf($part)] = $slide->relsXml($rels);
            $types[$part] = self::PML . 'slide+xml';
            $slides[] = $part;
        }
        foreach ($this->media as $name => $data) {
            $parts["ppt/media/$name"] = $data;
        }
        [$presentation, $relationships] = $template->presentation($slides);
        $types = ["ppt/presentation.xml" => self::PML . 'presentation.main+xml', 'docProps/core.xml' => 'application/vnd.openxmlformats-package.core-properties+xml', ...$template->types, ...$types];
        $date = ($meta->createdAt ?? new \DateTimeImmutable('2000-01-01T00:00:00Z'))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');

        return DeterministicZip::write([
            '[Content_Types].xml' => self::contentTypes($types),
            '_rels/.rels' => self::rels([self::rel('rId1', 'officeDocument', "ppt/presentation.xml"), '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>']),
            'docProps/core.xml' => Xml::HEAD . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:title>' . Xml::esc($meta->title ?? '') . '</dc:title><dc:subject>' . Xml::esc($meta->subject ?? '') . '</dc:subject><dc:creator>' . Xml::esc($meta->author ?? '') . '</dc:creator><cp:keywords>' . Xml::esc($meta->keywords ?? '') . '</cp:keywords><dcterms:created xsi:type="dcterms:W3CDTF">' . $date . '</dcterms:created><dcterms:modified xsi:type="dcterms:W3CDTF">' . $date . '</dcterms:modified></cp:coreProperties>',
            "ppt/presentation.xml" => $presentation,
            "ppt/_rels/presentation.xml.rels" => $relationships,
            ...$template->parts,
            ...$parts,
        ], $meta->createdAt);
    }

    /** @param array<string, string> $types by part */
    private static function contentTypes(array $types): string
    {
        $defaults = ['rels' => 'application/vnd.openxmlformats-package.relationships+xml', 'xml' => 'application/xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'gif' => 'image/gif', 'bmp' => 'image/bmp', 'svg' => 'image/svg+xml'];
        $parts = '';
        foreach ($types as $part => $type) {
            $extension = strtolower(pathinfo($part, PATHINFO_EXTENSION));
            $defaults[$extension] ??= $type;
            if ($defaults[$extension] !== $type) {
                $parts .= '<Override PartName="/' . Xml::esc($part) . '" ContentType="' . Xml::esc($type) . '"/>';
            }
        }
        $xml = '';
        foreach ($defaults as $extension => $type) {
            $xml .= '<Default Extension="' . Xml::esc((string) $extension) . '" ContentType="' . Xml::esc($type) . '"/>';
        }

        return Xml::HEAD . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' . $xml . $parts . '</Types>';
    }
}
