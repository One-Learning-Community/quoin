<?php

declare(strict_types=1);

namespace Quoin\Pptx\Package;

use Quoin\Exception\{InvalidArgument, InvalidValue};
use Quoin\Value\Color;

/**
 * What the slides are based on: masters, layouts, theme and slide size, either Quoin's own plain ones or those of a
 * .pptx, .potx or .thmx file. From a file, only what its masters use is taken; its slides, notes and macros are not.
 *
 * @internal Engine detail, not public API. It may change in any release.
 *
 * @phpstan-type Layout array{part: string, name: string, type: string, title: ?string, holders: int, map: string, colors: array<string, Color>}
 */
final class Template
{
    private const string RELS = 'http://schemas.openxmlformats.org/package/2006/relationships';
    private const string TYPES = 'http://schemas.openxmlformats.org/package/2006/content-types';
    private const string P = 'http://schemas.openxmlformats.org/presentationml/2006/main';
    private const string A = 'http://schemas.openxmlformats.org/drawingml/2006/main';
    private const string MASTER_COLORS = '<p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr>';
    private const string PML = 'application/vnd.openxmlformats-officedocument.presentationml.';
    private const string THEME = 'application/vnd.openxmlformats-officedocument.theme+xml';
    /** What of presentation.xml is kept, in the order the schema wants, and what goes between. */
    private const array KEPT = ['sldMasterIdLst', 'notesMasterIdLst', 'sldIdLst', 'sldSz', 'notesSz', 'embeddedFontLst', 'defaultTextStyle'];

    /** @var array<string, string> bytes by part name */
    public private(set) array $parts = [];
    /** @var array<string, string> content type by part name */
    public private(set) array $types = [];
    /** @var array<string, Color> the first master's theme colors by name, and tx1: what it uses for text; none for Quoin's own */
    public private(set) array $colors = [];
    /** @var list<Layout> in the order PowerPoint lists them */
    private array $layouts = [];
    /** @var array<string, string> what is kept of presentation.xml, by element */
    private array $kept = [];
    /** @var array<string, array{string, string}> the presentation's relationships: type and part by id */
    private array $rels = [];
    /** @var array<string, list<array{id: string, uri: string, type: string, target: string, external: bool}>> what each relationships part taken from the file says */
    private array $targets = [];
    /** Slide size in points. */
    public private(set) float $width = 0.0;
    public private(set) float $height = 0.0;
    public private(set) ?string $notesMaster = null;

    private function __construct(private readonly string $name)
    {
    }

    /** A white master with a title-only and a blank layout. */
    public static function plain(string $font, float $width, float $height): self
    {
        $t = new self('');
        [$t->width, $t->height] = [$width, $height];
        $title = '<p:sp><p:nvSpPr><p:cNvPr id="2" name="Title"/><p:cNvSpPr><a:spLocks noGrp="1"/></p:cNvSpPr><p:nvPr><p:ph type="title"/></p:nvPr></p:nvSpPr><p:spPr>'
            . Xml::xfrm($width * 0.05, $height * 0.05, $width * 0.9, $height * 0.15) . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></p:spPr><p:txBody><a:bodyPr/><a:lstStyle/><a:p><a:r><a:rPr lang="en-US"/><a:t>Title</a:t></a:r></a:p></p:txBody></p:sp>';
        $t->put('ppt/slideMasters/slideMaster1.xml', self::PML . 'slideMaster+xml', Xml::HEAD . '<p:sldMaster ' . Xml::NS . '><p:cSld><p:bg><p:bgPr><a:solidFill><a:srgbClr val="FFFFFF"/></a:solidFill><a:effectLst/></p:bgPr></p:bg><p:spTree>' . Xml::ROOT_GROUP . $title . '</p:spTree></p:cSld>' . self::COLOR_MAP . '<p:sldLayoutIdLst><p:sldLayoutId id="2147483649" r:id="rId1"/><p:sldLayoutId id="2147483650" r:id="rId2"/></p:sldLayoutIdLst><p:txStyles><p:titleStyle/><p:bodyStyle/><p:otherStyle/></p:txStyles></p:sldMaster>', [
            Presentation::rel('rId1', 'slideLayout', '../slideLayouts/slideLayout1.xml'), Presentation::rel('rId2', 'slideLayout', '../slideLayouts/slideLayout2.xml'), Presentation::rel('rId3', 'theme', '../theme/theme1.xml'),
        ]);
        foreach ([1 => ['titleOnly', 'Title Only', $title], 2 => ['blank', 'Blank', '']] as $n => [$type, $name, $shapes]) {
            $part = "ppt/slideLayouts/slideLayout$n.xml";
            $t->put($part, self::PML . 'slideLayout+xml', Xml::HEAD . '<p:sldLayout ' . Xml::NS . ' type="' . $type . '"><p:cSld name="' . $name . '"><p:spTree>' . Xml::ROOT_GROUP . $shapes . '</p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sldLayout>', [Presentation::rel('rId1', 'slideMaster', '../slideMasters/slideMaster1.xml')]);
            $t->layouts[] = ['part' => $part, 'name' => $name, 'type' => $type, 'title' => $shapes === '' ? null : 'title', 'holders' => $shapes === '' ? 0 : 1, 'map' => self::MASTER_COLORS, 'colors' => []];
        }
        $t->put('ppt/theme/theme1.xml', self::THEME, self::theme($font));
        $t->kept = [
            'sldMasterIdLst' => '<p:sldMasterIdLst><p:sldMasterId id="2147483648" r:id="rId1"/></p:sldMasterIdLst>',
            'sldSz' => sprintf('<p:sldSz cx="%d" cy="%d"/>', Xml::emu($width), Xml::emu($height)),
            'notesSz' => '<p:notesSz cx="6858000" cy="9144000"/>',
        ];
        $t->rels = ['rId1' => ['slideMaster', 'ppt/slideMasters/slideMaster1.xml']];

        return $t;
    }

    public static function open(string $path): self
    {
        if (!is_file($path) || !is_readable($path)) {
            throw InvalidValue::for('PowerPoint template', $path)->because('there is no such file, or it cannot be read');
        }
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw InvalidValue::for('PowerPoint template', $path)->because('it is not a .pptx, .potx or .thmx file, or it has a password');
        }
        try {
            $t = new self($path);
            $t->read($zip);

            return $t;
        } finally {
            $zip->close();
        }
    }

    private function read(\ZipArchive $zip): void
    {
        $main = null;
        foreach ($this->relationships($zip, '') as $rel) {
            $main = $rel['type'] === 'officeDocument' ? $rel['target'] : $main;
        }
        if ($main !== null && str_ends_with($main, '/themeManager.xml')) {
            // A .thmx: its presentation is beside the theme, not named by the package.
            $main = 'theme/presentation.xml';
        }
        if ($main === null) {
            throw $this->unusable('it is not a PowerPoint file');
        }
        $dom = $this->xml($zip, $main);
        if ($dom->documentElement?->localName !== 'presentation') {
            throw $this->unusable('it is not a PowerPoint file');
        }
        if ($dom->documentElement->namespaceURI !== self::P) {
            throw $this->unusable('it is saved as "Strict Open XML"; save it as a regular .pptx or .potx');
        }
        $types = $this->contentTypes($zip);
        foreach ($this->relationships($zip, $main) as $id => $rel) {
            if (in_array($rel['type'], ['slideMaster', 'notesMaster', 'theme', 'tableStyles', 'font'], true) && !$rel['external']) {
                $this->rels[$id] = [$rel['type'], $rel['target']];
                $this->take($zip, $rel['target'], $types);
                $this->notesMaster = $rel['type'] === 'notesMaster' ? $rel['target'] : $this->notesMaster;
            }
        }
        foreach ($dom->documentElement->childNodes as $child) {
            if ($child instanceof \DOMElement && in_array($child->localName, self::KEPT, true) && $child->localName !== 'sldIdLst') {
                $this->kept[$child->localName] = (string) $child->C14N();
            }
        }
        $size = $dom->getElementsByTagNameNS(self::P, 'sldSz')->item(0);
        $this->width = (int) ($size?->getAttribute('cx') ?: 9144000) / 12700;
        $this->height = (int) ($size?->getAttribute('cy') ?: 6858000) / 12700;
        $this->kept['sldSz'] ??= '<p:sldSz cx="9144000" cy="6858000"/>';
        $this->kept['notesSz'] ??= '<p:notesSz cx="6858000" cy="9144000"/>';

        foreach ($dom->getElementsByTagNameNS(self::P, 'sldMasterId') as $master) {
            $part = $this->rels[self::rid($master)][1] ?? null;
            if ($part === null) {
                continue;
            }
            $layouts = $this->relationships($zip, $part);
            $colors = $this->readColors($zip, $part, $layouts);
            $this->colors = $this->colors ?: $colors;
            foreach ($this->xml($zip, $part)->getElementsByTagNameNS(self::P, 'sldLayoutId') as $id) {
                if (isset($layouts[self::rid($id)])) {
                    $this->layouts[] = [...$this->describe($zip, $layouts[self::rid($id)]['target']), 'colors' => $colors];
                }
            }
        }
        if ($this->layouts === []) {
            throw $this->unusable('it has no slide layouts');
        }
        if (!str_starts_with($main, 'ppt/')) {
            $this->move(str_contains($main, '/') ? dirname($main) . '/' : '');
        }
    }

    /**
     * Copies a part and everything it refers to.
     *
     * @param array{array<string, string>, array<string, string>} $types by extension and by part
     */
    private function take(\ZipArchive $zip, string $part, array $types): void
    {
        if (isset($this->parts[$part])) {
            return;
        }
        $this->parts[$part] = $this->bytes($zip, $part);
        $this->types[$part] = $types[1][strtolower($part)] ?? $types[0][strtolower(pathinfo($part, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
        $rels = self::relsOf($part);
        if ($zip->locateName($rels) === false) {
            return;
        }
        $this->parts[$rels] = $this->bytes($zip, $rels);
        $this->targets[$rels] = array_values($this->relationships($zip, $part));
        foreach ($this->targets[$rels] as $rel) {
            if ($rel['type'] === 'slide') {
                throw $this->unusable('its master or a layout links to one of its slides; remove that link');
            }
            if (!$rel['external']) {
                $this->take($zip, $rel['target'], $types);
            }
        }
    }

    /**
     * @param array<string, array{id: string, uri: string, type: string, target: string, external: bool}> $rels the master's relationships
     * @return array<string, Color>
     */
    private function readColors(\ZipArchive $zip, string $master, array $rels): array
    {
        $colors = [];
        $theme = array_find($rels, static fn (array $r): bool => $r['type'] === 'theme');
        $scheme = $theme === null ? null : $this->xml($zip, $theme['target'])->getElementsByTagNameNS(self::A, 'clrScheme')->item(0);
        foreach ($scheme->childNodes ?? [] as $color) {
            $value = $color instanceof \DOMElement ? $color->firstElementChild : null;
            // A system color, such as the window's, says what it last was.
            $hex = $value?->getAttribute($value->localName === 'sysClr' ? 'lastClr' : 'val') ?? '';
            if ($color instanceof \DOMElement && preg_match('/^[0-9a-f]{6}$/i', $hex) === 1) {
                $colors[(string) $color->localName] = Color::role((string) $color->localName, Color::hex("#$hex"));
            }
        }
        $colors += ['dk1' => Color::role('dk1', Color::black()), 'lt1' => Color::role('lt1', Color::white())];
        $text = $this->xml($zip, $master)->getElementsByTagNameNS(self::P, 'clrMap')->item(0)?->getAttribute('tx1') ?? 'dk1';
        $colors['tx1'] = Color::role('tx1', $colors[$text] ?? $colors['dk1']);

        return $colors;
    }

    /** Puts what is in another folder, as in a .thmx, where PowerPoint keeps it in a presentation. */
    private function move(string $folder): void
    {
        $to = static fn (string $part): string => str_starts_with($part, $folder) ? 'ppt/' . substr($part, strlen($folder)) : $part;
        $parts = $types = [];
        foreach ($this->parts as $part => $bytes) {
            $parts[$to($part)] = $bytes;
        }
        foreach ($this->types as $part => $type) {
            $types[$to($part)] = $type;
        }
        foreach ($this->targets as $rels => $relationships) {
            $parts[$to($rels)] = Presentation::rels(array_map(static fn (array $r): string => sprintf('<Relationship Id="%s" Type="%s" Target="%s"%s/>', Xml::esc($r['id']), Xml::esc($r['uri']), Xml::esc($r['external'] ? $r['target'] : '/' . $to($r['target'])), $r['external'] ? ' TargetMode="External"' : ''), $relationships));
        }
        [$this->parts, $this->types] = [$parts, $types];
        $this->rels = array_map(static fn (array $r): array => [$r[0], $to($r[1])], $this->rels);
        $this->layouts = array_map(static fn (array $l): array => [...$l, 'part' => $to($l['part'])], $this->layouts);
        $this->notesMaster = $this->notesMaster === null ? null : $to($this->notesMaster);
    }

    /** @return array{part: string, name: string, type: string, title: ?string, holders: int, map: string} */
    private function describe(\ZipArchive $zip, string $part): array
    {
        $dom = $this->xml($zip, $part);
        $title = null;
        $holders = 0;
        foreach ($dom->getElementsByTagNameNS(self::P, 'ph') as $holder) {
            $type = $holder->getAttribute('type');
            if (in_array($type, ['title', 'ctrTitle'], true)) {
                $title ??= $type;
            }
            $holders += in_array($type, ['dt', 'ftr', 'sldNum'], true) ? 0 : 1;
        }

        return [
            'part' => $part,
            'name' => trim($dom->getElementsByTagNameNS(self::P, 'cSld')->item(0)?->getAttribute('name') ?? ''),
            'type' => $dom->documentElement?->getAttribute('type') ?? '',
            'title' => $title,
            'holders' => $holders,
            // A dark layout of a light template swaps the two; its slides must say so too.
            'map' => $dom->getElementsByTagNameNS(self::A, 'overrideClrMapping')->length > 0 ? (string) $dom->getElementsByTagNameNS(self::P, 'clrMapOvr')->item(0)?->C14N() : self::MASTER_COLORS,
        ];
    }

    /**
     * The layout for a slide: the one named, else a title-only or a blank one, so that PowerPoint shows no empty boxes.
     * Newer templates often don't say which layouts those are, so then it is the one with the fewest boxes.
     *
     * @return Layout
     */
    public function layout(?string $name, bool $titled): array
    {
        if ($name !== null) {
            return array_find($this->layouts, static fn (array $l): bool => mb_strtolower($l['name']) === mb_strtolower(trim($name)))
                ?? throw InvalidValue::for('slide layout', $name)->because('the template has ' . implode(', ', array_map(static fn (array $l): string => '"' . $l['name'] . '"', $this->layouts)));
        }
        $type = $titled ? 'titleOnly' : 'blank';
        $found = array_find($this->layouts, static fn (array $l): bool => $l['type'] === $type)
            ?? array_find($this->layouts, static fn (array $l): bool => $titled && $l['title'] !== null && strtolower($l['name']) === 'title only');
        if ($found !== null) {
            return $found;
        }
        $fitting = array_values(array_filter($this->layouts, static fn (array $l): bool => !$titled || $l['title'] !== null)) ?: $this->layouts;
        usort($fitting, static fn (array $a, array $b): int => $a['holders'] <=> $b['holders']);

        return $fitting[0];
    }

    /** Adds the master PowerPoint needs for speaker notes, unless the template has one; its part name. */
    public function needNotesMaster(string $font): string
    {
        if ($this->notesMaster !== null) {
            return $this->notesMaster;
        }
        $part = 'ppt/notesMasters/notesMaster1.xml';
        $theme = 'ppt/theme/themeNotes.xml';
        $this->put($theme, self::THEME, self::theme($font));
        $this->put($part, self::PML . 'notesMaster+xml', Xml::HEAD . '<p:notesMaster ' . Xml::NS . '><p:cSld><p:bg><p:bgPr><a:solidFill><a:srgbClr val="FFFFFF"/></a:solidFill><a:effectLst/></p:bgPr></p:bg><p:spTree>' . Xml::ROOT_GROUP
            . '<p:sp><p:nvSpPr><p:cNvPr id="2" name="Slide Image"/><p:cNvSpPr><a:spLocks noGrp="1" noRot="1" noChangeAspect="1"/></p:cNvSpPr><p:nvPr><p:ph type="sldImg" idx="2"/></p:nvPr></p:nvSpPr><p:spPr>' . Xml::xfrm(54, 54, 432, 243) . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:noFill/><a:ln w="12700"><a:solidFill><a:prstClr val="black"/></a:solidFill></a:ln></p:spPr></p:sp>'
            . '<p:sp><p:nvSpPr><p:cNvPr id="3" name="Notes"/><p:cNvSpPr><a:spLocks noGrp="1"/></p:cNvSpPr><p:nvPr><p:ph type="body" sz="quarter" idx="3"/></p:nvPr></p:nvSpPr><p:spPr>' . Xml::xfrm(54, 324, 432, 342) . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></p:spPr><p:txBody><a:bodyPr/><a:lstStyle/><a:p><a:r><a:rPr lang="en-US"/><a:t>Notes</a:t></a:r></a:p></p:txBody></p:sp>'
            . '</p:spTree></p:cSld>' . self::COLOR_MAP . '<p:notesStyle><a:lvl1pPr marL="0" algn="l"><a:defRPr sz="1200"><a:solidFill><a:schemeClr val="tx1"/></a:solidFill><a:latin typeface="+mn-lt"/><a:ea typeface="+mn-ea"/><a:cs typeface="+mn-cs"/></a:defRPr></a:lvl1pPr></p:notesStyle></p:notesMaster>', [Presentation::rel('rId1', 'theme', '../theme/themeNotes.xml')]);
        $this->rels['quoinNotes'] = ['notesMaster', $part];
        $this->kept['notesMasterIdLst'] = '<p:notesMasterIdLst><p:notesMasterId r:id="quoinNotes"/></p:notesMasterIdLst>';

        return $this->notesMaster = $part;
    }

    /**
     * presentation.xml and its relationships.
     *
     * @param list<string> $slides part names
     * @return array{string, string}
     */
    public function presentation(array $slides): array
    {
        $ids = '';
        $rels = [];
        foreach ($this->rels as $id => [$type, $part]) {
            $rels[] = Presentation::rel($id, $type, $this->relative($part));
        }
        foreach ($slides as $i => $part) {
            $ids .= sprintf('<p:sldId id="%d" r:id="quoinSlide%d"/>', 256 + $i, $i + 1);
            $rels[] = Presentation::rel('quoinSlide' . ($i + 1), 'slide', $this->relative($part));
        }
        $kept = [...$this->kept, 'sldIdLst' => "<p:sldIdLst>$ids</p:sldIdLst>"];
        $xml = '';
        foreach (self::KEPT as $element) {
            $xml .= $kept[$element] ?? '';
        }

        return [Xml::HEAD . '<p:presentation ' . Xml::NS . ">$xml</p:presentation>", Presentation::rels($rels)];
    }

    /** A part's place as seen from the presentation. */
    private function relative(string $part): string
    {
        return str_starts_with($part, 'ppt/') ? substr($part, 4) : '/' . $part;
    }

    /** A part's place as seen from a slide or its notes. */
    public function fromSlide(string $part): string
    {
        $place = $this->relative($part);

        return str_starts_with($place, '/') ? $place : "../$place";
    }

    public static function relsOf(string $part): string
    {
        return ltrim(dirname($part) . '/_rels/' . basename($part) . '.rels', './');
    }

    /** @param list<string> $rels */
    private function put(string $part, string $type, string $xml, array $rels = []): void
    {
        $this->parts[$part] = $xml;
        $this->types[$part] = $type;
        if ($rels !== []) {
            $this->parts[self::relsOf($part)] = Presentation::rels($rels);
        }
    }

    /** @return array<string, array{id: string, uri: string, type: string, target: string, external: bool}> by id; targets are part names, '' for $part is the package */
    private function relationships(\ZipArchive $zip, string $part): array
    {
        $name = $part === '' ? '_rels/.rels' : self::relsOf($part);
        if ($zip->locateName($name) === false) {
            return [];
        }
        $out = [];
        foreach ($this->xml($zip, $name)->getElementsByTagNameNS(self::RELS, 'Relationship') as $rel) {
            $type = $rel->getAttribute('Type');
            $external = $rel->getAttribute('TargetMode') === 'External';
            $target = $rel->getAttribute('Target');
            $out[$rel->getAttribute('Id')] = ['id' => $rel->getAttribute('Id'), 'uri' => $type, 'type' => substr($type, (int) strrpos($type, '/') + 1), 'target' => $external ? $target : self::resolve($part, $target), 'external' => $external];
        }

        return $out;
    }

    private static function resolve(string $from, string $target): string
    {
        $target = rawurldecode($target);
        $path = str_starts_with($target, '/') || !str_contains($from, '/') ? $target : dirname($from) . '/' . $target;
        $out = [];
        foreach (explode('/', $path) as $step) {
            if ($step === '..') {
                array_pop($out);
            } elseif ($step !== '' && $step !== '.') {
                $out[] = $step;
            }
        }

        return implode('/', $out);
    }

    /** @return array{array<string, string>, array<string, string>} by extension and by part, in lower case */
    private function contentTypes(\ZipArchive $zip): array
    {
        $dom = $this->xml($zip, '[Content_Types].xml');
        $out = [[], []];
        foreach ($dom->getElementsByTagNameNS(self::TYPES, 'Default') as $d) {
            $out[0][strtolower($d->getAttribute('Extension'))] = $d->getAttribute('ContentType');
        }
        foreach ($dom->getElementsByTagNameNS(self::TYPES, 'Override') as $o) {
            $out[1][strtolower(ltrim($o->getAttribute('PartName'), '/'))] = $o->getAttribute('ContentType');
        }

        return $out;
    }

    private static function rid(\DOMElement $e): string
    {
        return $e->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
    }

    private function xml(\ZipArchive $zip, string $part): \DOMDocument
    {
        $dom = new \DOMDocument();
        $before = libxml_use_internal_errors(true);
        $ok = $dom->loadXML($this->bytes($zip, $part), LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($before);

        return $ok ? $dom : throw $this->unusable("its $part cannot be read");
    }

    /** @return non-empty-string */
    private function bytes(\ZipArchive $zip, string $part): string
    {
        $bytes = $zip->getFromName($part, 0, \ZipArchive::FL_NOCASE);

        return $bytes === false || $bytes === '' ? throw $this->unusable("its $part is missing or cannot be read") : $bytes;
    }

    private function unusable(string $why): InvalidArgument
    {
        return InvalidValue::for('PowerPoint template', $this->name)->because($why);
    }

    private const string COLOR_MAP = '<p:clrMap bg1="lt1" tx1="dk1" bg2="lt2" tx2="dk2" accent1="accent1" accent2="accent2" accent3="accent3" accent4="accent4" accent5="accent5" accent6="accent6" hlink="hlink" folHlink="folHlink"/>';

    private static function theme(string $font): string
    {
        $colors = '';
        foreach (['dk1' => '0F172A', 'lt1' => 'FFFFFF', 'dk2' => '334155', 'lt2' => 'F1F5F9', ...array_combine(array_map(static fn (int $n): string => "accent$n", array_keys(Color::ACCENTS)), Color::ACCENTS), 'hlink' => '2563EB', 'folHlink' => '7C3AED'] as $k => $v) {
            $colors .= "<a:$k><a:srgbClr val=\"$v\"/></a:$k>";
        }
        $face = '<a:latin typeface="' . Xml::esc($font) . '"/><a:ea typeface=""/><a:cs typeface=""/>';
        $fill = '<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>';
        $line = '<a:ln w="6350">' . $fill . '</a:ln>';
        $effect = '<a:effectStyle><a:effectLst/></a:effectStyle>';

        return Xml::HEAD . '<a:theme xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" name="Quoin"><a:themeElements><a:clrScheme name="Quoin">' . $colors . '</a:clrScheme><a:fontScheme name="Quoin"><a:majorFont>' . $face . '</a:majorFont><a:minorFont>' . $face . '</a:minorFont></a:fontScheme><a:fmtScheme name="Quoin"><a:fillStyleLst>' . str_repeat($fill, 3) . '</a:fillStyleLst><a:lnStyleLst>' . str_repeat($line, 3) . '</a:lnStyleLst><a:effectStyleLst>' . str_repeat($effect, 3) . '</a:effectStyleLst><a:bgFillStyleLst>' . str_repeat($fill, 3) . '</a:bgFillStyleLst></a:fmtScheme></a:themeElements></a:theme>';
    }
}
