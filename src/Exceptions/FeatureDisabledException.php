<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Exceptions;

use RuntimeException;

final class FeatureDisabledException extends RuntimeException implements AccessCenterException
{
    public function __construct(public readonly string $feature)
    {
        parent::__construct("The Access Center feature [{$feature}] is turned off.");
    }
}
