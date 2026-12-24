<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Exceptions;

use Throwable;

/**
 * Marker for every exception the package throws, so an app can catch them all.
 */
interface AccessCenterException extends Throwable {}
