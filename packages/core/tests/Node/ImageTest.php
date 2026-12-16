<?php

declare(strict_types=1);

namespace Quoin\Tests\Node;

use Quoin\Image;
use PHPUnit\Framework\TestCase;

final class ImageTest extends TestCase
{
    public function test_path_and_bytes(): void
    {
        $fixture = __DIR__ . '/../fixtures/images/fill.jpg';
        $file = Image::file($fixture);
        self::assertSame($fixture, $file->path());
        self::assertNull($file->data());

        $bytes = (string) file_get_contents($fixture);
        $mem = Image::bytes($bytes);
        self::assertNull($mem->path());
        self::assertSame($bytes, $mem->data());
    }
}
