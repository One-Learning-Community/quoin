<?php

declare(strict_types=1);

namespace Quoin\Exception;

/** A bad argument with a free-form message. */
class InvalidArgument extends \InvalidArgumentException implements QuoinException
{
    public function __construct(string $message = '', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
