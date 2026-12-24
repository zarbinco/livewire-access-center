<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Exceptions;

use RuntimeException;

/**
 * The roles, permissions or people changed after the change set was prepared.
 */
final class StaleSnapshotException extends RuntimeException implements AccessCenterException
{
    public function __construct()
    {
        $message = __('access-center::messages.errors.stale');

        parent::__construct(is_string($message) ? $message : 'The roles, permissions or people changed after this change was prepared.');
    }
}
