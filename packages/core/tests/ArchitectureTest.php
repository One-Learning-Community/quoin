<?php

declare(strict_types=1);

namespace Quoin\Tests;

use PHPUnit\Framework\TestCase;

final class ArchitectureTest extends TestCase
{
    /** The backend, display list, layout engine, tree walk and HTML writer are internal; the public list says why each exception stays public. */
    public function test_engine_types_are_internal(): void
    {
        $src = realpath(__DIR__ . '/../src');
        self::assertIsString($src);
        $public = [
            // configured through PdfOptions(backend:)
            'Backend/PhpPdf/PhpPdfBackend.php',
            // configured through PhpPdfBackend
            'Backend/PhpPdf/FontCacheFormat.php',
            // the web-font extension point (guide: HTML export, web fonts)
            'Html/FontSource.php', 'Html/FontRequest.php', 'Html/FontAnswer.php', 'Html/FontFaceSrc.php',
            'Html/FontVariant.php', 'Html/GoogleFonts.php', 'Html/LocalFonts.php',
        ];
        $missing = [];
        $dirs = ['Backend', 'Paint', 'Layout', 'Tree', 'Html', 'Office', '../../docx/src/Map', '../../docx/src/Package', '../../docx/src/Walk', '../../pptx/src/Map', '../../pptx/src/Package',
            '../../laravel/src/Components', '../../laravel/src/Console', '../../laravel/src/Preview', '../../laravel/src/Rendering'];
        foreach ($dirs as $dir) {
            if (!is_dir($src . '/' . $dir)) {
                continue; // the other packages are only next to the core in the monorepo
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $rel = str_replace('../../', '', substr($file->getPathname(), strlen($src) + 1));
                if ($file->getExtension() !== 'php' || in_array($rel, $public, true)) {
                    continue;
                }
                $code = (string) file_get_contents($file->getPathname());
                if (preg_match('/\/\*\*(?:(?!\*\/).)*@internal(?:(?!\*\/).)*\*\/\s*(?:#\[[^\n]*\]\s*)*(?:final |abstract |readonly )*(?:class|interface|enum|trait) /s', $code) !== 1) {
                    $missing[] = $rel;
                }
            }
        }
        sort($missing);
        self::assertSame([], $missing, 'Mark these @internal, or add them to the public list with a reason');
    }

    public function test_only_phppdf_backend_imports_dskripchenko(): void
    {
        $src = realpath(__DIR__ . '/../src');
        self::assertIsString($src);
        $offenders = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $path = $file->getPathname();
            if (str_starts_with($path, $src . '/Backend/PhpPdf/')) {
                continue;
            }
            if (stripos((string) file_get_contents($path), 'Dskripchenko') !== false) {
                $offenders[] = substr($path, strlen($src) + 1);
            }
        }
        self::assertSame([], $offenders, 'Only src/Backend/PhpPdf may reference Dskripchenko\\*');
    }

    public function test_only_the_bacon_adapter_imports_bacon_qr_code(): void
    {
        $src = realpath(__DIR__ . '/../src');
        self::assertIsString($src);
        $offenders = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = $file->getPathname();
            if ($file->getExtension() !== 'php' || str_starts_with($path, $src . '/Barcode/Bacon/')) {
                continue;
            }
            if (stripos((string) file_get_contents($path), 'BaconQrCode') !== false) {
                $offenders[] = substr($path, strlen($src) + 1);
            }
        }
        self::assertSame([], $offenders, 'Only src/Barcode/Bacon may reference BaconQrCode\\*, since the package is optional');
    }

    public function test_tree_and_style_do_not_depend_on_layout_or_backend(): void
    {
        $src = realpath(__DIR__ . '/../src');
        self::assertIsString($src);
        $offenders = [];
        foreach (['Tree', 'Style'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $code = (string) file_get_contents($file->getPathname());
                if (preg_match('/Quoin\\\\(Layout|Backend)\b/', $code) === 1) {
                    $offenders[] = substr($file->getPathname(), strlen($src) + 1);
                }
            }
        }
        self::assertSame([], $offenders, 'src/Tree and src/Style must not reference Quoin\\Layout or Quoin\\Backend');
    }

    public function test_core_never_imports_the_office_packages(): void
    {
        $src = realpath(__DIR__ . '/../src');
        self::assertIsString($src);
        $offenders = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            if (str_contains($code, 'Quoin\\Docx') || str_contains($code, 'Quoin\\Pptx') || str_contains($code, 'PhpDocx')) {
                $offenders[] = substr($file->getPathname(), strlen($src) + 1);
            }
        }
        self::assertSame([], $offenders, 'Core must not depend on quoin/docx, quoin/pptx or php-docx');
    }

    public function test_public_code_throws_no_bare_spl_exceptions(): void
    {
        $offenders = [];
        foreach (['core', 'docx', 'laravel', 'pptx'] as $package) {
            $src = __DIR__ . '/../../' . $package . '/src';
            if (!is_dir($src)) {
                continue; // the other packages are only next to the core in the monorepo
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $code = (string) file_get_contents($file->getPathname());
                if (preg_match_all('/\bnew \\\\?(InvalidArgumentException|RuntimeException|DomainException|UnexpectedValueException|OutOfRangeException|LengthException)\b/', $code, $m, PREG_OFFSET_CAPTURE) > 0) {
                    foreach ($m[0] as [$hit, $offset]) {
                        $offenders[] = $package . '/' . substr($file->getPathname(), strlen($src) + 1) . ':' . (substr_count($code, "\n", 0, $offset) + 1);
                    }
                }
            }
        }
        sort($offenders);
        self::assertSame([], $offenders, 'Throw a Quoin exception (InvalidArgument, WriteFailed, ...) instead');
    }

    /** A user can only construct or hold what they can name: public signatures use public types. */
    public function test_public_signatures_use_public_types(): void
    {
        $internal = static function (?string $doc): bool {
            return $doc !== null && str_contains($doc, '@internal');
        };
        $offenders = [];
        foreach (['core', 'docx', 'laravel', 'pptx'] as $package) {
            $src = realpath(__DIR__ . '/../../' . $package . '/src');
            if ($src === false) {
                continue; // the other packages are only next to the core in the monorepo
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $code = (string) file_get_contents($file->getPathname());
                if (preg_match('/^namespace (Quoin[^;]*);/m', $code, $ns) !== 1
                    || preg_match('/^(?:final |abstract |readonly )*(?:class|interface|enum|trait) (\w+)/m', $code, $name) !== 1) {
                    continue;
                }
                $class = $ns[1] . '\\' . $name[1];
                if (!class_exists($class) && !interface_exists($class) && !enum_exists($class) && !trait_exists($class)) {
                    continue; // not autoloadable here, e.g. an optional dependency's adapter
                }
                $ref = new \ReflectionClass($class);
                if ($internal($ref->getDocComment() ?: null)) {
                    continue;
                }
                $publicClass = static fn (string $name): bool => !self::isInternalClass($name);
                $check = function (string $where, ?\ReflectionType $type) use (&$offenders): void {
                    foreach (self::classNames($type) as $used) {
                        if (str_starts_with($used, 'Dskripchenko\\')
                            || (str_starts_with($used, 'Quoin\\') && self::isInternalClass($used))) {
                            $offenders[] = $where . ': ' . $used;
                        }
                    }
                };
                foreach ($ref->getMethods(\ReflectionMethod::IS_PUBLIC | \ReflectionMethod::IS_PROTECTED) as $method) {
                    $declaring = $method->getDeclaringClass()->getName();
                    // an inherited method is checked here when its declaring class is internal; a public one is scanned on its own
                    if ($internal($method->getDocComment() ?: null)
                        || ($declaring !== $class && str_starts_with($declaring, 'Quoin\\') && $publicClass($declaring))) {
                        continue;
                    }
                    foreach ($method->getParameters() as $param) {
                        $check($class . '::' . $method->getName(), $param->getType());
                    }
                    $check($class . '::' . $method->getName(), $method->getReturnType());
                }
                foreach ($ref->getProperties(\ReflectionProperty::IS_PUBLIC | \ReflectionProperty::IS_PROTECTED) as $prop) {
                    $declaring = $prop->getDeclaringClass()->getName();
                    if ($internal($prop->getDocComment() ?: null)
                        || ($declaring !== $class && str_starts_with($declaring, 'Quoin\\') && $publicClass($declaring))) {
                        continue;
                    }
                    $check($class . '::$' . $prop->getName(), $prop->getType());
                }
            }
        }
        $offenders = array_values(array_unique($offenders));
        sort($offenders);
        self::assertSame([], $offenders, 'Narrow the type to a public one, or mark the member @internal');
    }

    private static function isInternalClass(string $name): bool
    {
        if (!class_exists($name) && !interface_exists($name) && !enum_exists($name) && !trait_exists($name)) {
            return false;
        }
        return str_contains((new \ReflectionClass($name))->getDocComment() ?: '', '@internal');
    }

    /** @return list<string> */
    private static function classNames(?\ReflectionType $type): array
    {
        if ($type instanceof \ReflectionNamedType) {
            return $type->isBuiltin() ? [] : [$type->getName()];
        }
        if ($type instanceof \ReflectionUnionType || $type instanceof \ReflectionIntersectionType) {
            return array_merge(...array_map(static fn (\ReflectionType $t): array => self::classNames($t), $type->getTypes()));
        }
        return [];
    }
}
