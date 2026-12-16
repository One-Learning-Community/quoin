<?php

declare(strict_types=1);

namespace Quoin\Exception;

/** Output could not be written: a missing directory, a failed file write or a closed stream. */
final class WriteFailed extends \RuntimeException implements QuoinException
{
}
