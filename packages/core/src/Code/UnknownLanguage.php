<?php

declare(strict_types=1);

namespace Quoin\Code;

use Quoin\Exception\QuoinException;

final class UnknownLanguage extends \RuntimeException implements QuoinException
{
}
