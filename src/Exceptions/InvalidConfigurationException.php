<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Exceptions;

use InvalidArgumentException;

final class InvalidConfigurationException extends InvalidArgumentException implements AccessCenterException {}
