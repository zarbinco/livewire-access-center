<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Support;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Zarbinco\AccessCenter\AccessCenter;

/**
 * The gates the package defines when the app has not defined them itself:
 * members of a super role may view and manage, nobody else may.
 */
final class DefaultGates
{
    public static function define(Gate $gate, AccessCenter $accessCenter): void
    {
        $manage = $accessCenter->ability('manage');
        $view = $accessCenter->ability('view');

        if (! $gate->has($manage)) {
            $gate->define($manage, static fn (Authenticatable $user): bool => $accessCenter->holdsSuperRole($user));
        }

        if (! $gate->has($view)) {
            $gate->define($view, static fn (Authenticatable $user): bool => $gate->forUser($user)->allows($manage));
        }
    }
}
