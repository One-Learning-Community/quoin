<?php

declare(strict_types=1);

namespace Quoin\Exception;

/** The document's shape is wrong, such as a node placed where it cannot work. */
class InvalidStructure extends \RuntimeException implements QuoinException
{
}
