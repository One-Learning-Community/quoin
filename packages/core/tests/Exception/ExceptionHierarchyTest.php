<?php

declare(strict_types=1);

namespace Quoin\Tests\Exception;

use PHPUnit\Framework\TestCase;
use Quoin\Decorator\{Callout, Card};
use Quoin\Exception\{InvalidVariant, QuoinException};
use Quoin\Span;
use Quoin\Style\Theme;

final class ExceptionHierarchyTest extends TestCase
{
    public function test_every_exception_class_implements_the_marker(): void
    {
        $src = realpath(__DIR__ . '/../../src');
        self::assertIsString($src);
        $files = [...glob($src . '/Exception/*.php') ?: [], ...glob($src . '/Code/Unknown*.php') ?: []];
        $laravel = realpath(__DIR__ . '/../../../laravel/src/Exception');
        if ($laravel !== false) {
            $files = [...$files, ...glob($laravel . '/*.php') ?: []];
        }
        self::assertNotEmpty($files);

        $missing = [];
        foreach ($files as $file) {
            $code = (string) file_get_contents($file);
            if (preg_match('/^namespace ([^;]+);/m', $code, $ns) !== 1) {
                $missing[] = $file . ' (no namespace)';
                continue;
            }
            $class = $ns[1] . '\\' . basename($file, '.php');
            if (!class_exists($class) && !interface_exists($class)) {
                $missing[] = $class . ' (not loadable)';
                continue;
            }
            if ($class !== QuoinException::class && !(new \ReflectionClass($class))->implementsInterface(QuoinException::class)) {
                $missing[] = $class;
            }
        }
        self::assertSame([], $missing);
    }

    public function test_bad_argument_is_both_spl_and_quoin(): void
    {
        $calls = [
            'badge' => static fn () => Span::badge(''),
            'tone' => static fn () => Callout::make()->tone('bogus tone'),
            'heading' => static fn () => Theme::default()->heading(9),
        ];
        foreach ($calls as $name => $call) {
            try {
                $call();
                self::fail("$name did not throw");
            } catch (\Throwable $e) {
                self::assertInstanceOf(\InvalidArgumentException::class, $e, $name);
                self::assertInstanceOf(QuoinException::class, $e, $name);
            }
        }
    }

    public function test_invalid_variant_is_a_quoin_exception(): void
    {
        try {
            Card::make()->variant('title');
            self::fail('A variant that collides with a part name should throw.');
        } catch (InvalidVariant $e) {
            self::assertInstanceOf(QuoinException::class, $e);
            self::assertInstanceOf(\InvalidArgumentException::class, $e);
        }
    }
}
