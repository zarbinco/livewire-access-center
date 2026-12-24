<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Exceptions;

use InvalidArgumentException;

final class UnknownFeatureException extends InvalidArgumentException implements AccessCenterException
{
    public function __construct(public readonly string $feature)
    {
        parent::__construct("[{$feature}] is not an Access Center feature.");
    }
}
