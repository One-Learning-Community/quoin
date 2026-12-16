<?php

declare(strict_types=1);

namespace Quoin\Code;

use Quoin\Exception\QuoinException;

final class UnknownTheme extends \RuntimeException implements QuoinException
{
}
