<?php

declare(strict_types=1);

namespace Quoin\Exception;

/** Marker for every exception the packages throw on purpose: catch this to catch them all. */
interface QuoinException extends \Throwable
{
}
