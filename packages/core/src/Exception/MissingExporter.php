<?php

declare(strict_types=1);

namespace Quoin\Exception;

final class MissingExporter extends \RuntimeException implements QuoinException
{
    public static function for(string $format, string $package): self
    {
        return new self(sprintf('%s export needs %s: run "composer require %s".', strtoupper($format), $package, $package));
    }
}
