<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Support;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository;
use Zarbinco\AccessCenter\AccessCenter;

/**
 * The gates the package defines when the app has not defined them itself:
 * members of a super role may view and manage, nobody else may.
 */
final class DefaultGates
{
    /** @var list<string> */
    private array $defined = [];

    public function define(Gate $gate, AccessCenter $accessCenter, ?Repository $config = null): void
    {
        // Define the gates for lists up front, for every action, so they
        // exist before anything makes a gate for one user, even when the
        // config changes later.
        $actions = ['view', 'manage', ...array_keys($accessCenter->features()->all()), ...self::actions($config?->get('access-center.abilities'))];

        foreach (array_unique($actions) as $action) {
            $accessCenter->anyOfGate($action, $gate);
        }

        $manage = $accessCenter->ability('manage');
        $view = $accessCenter->ability('view');

        if (! $gate->has($manage)) {
            $gate->define($manage, static fn (Authenticatable $user): bool => $accessCenter->holdsSuperRole($user));
            $this->defined[] = $manage;
        }

        if (! $gate->has($view)) {
            $gate->define($view, static fn (Authenticatable $user): bool => $gate->forUser($user)->allows($manage));
            $this->defined[] = $view;
        }
    }

    /**
     * The actions named in the abilities config, nested keys joined by dots.
     *
     * @return list<string>
     */
    private static function actions(mixed $abilities, string $prefix = ''): array
    {
        $actions = [];

        foreach (is_array($abilities) ? $abilities : [] as $key => $value) {
            if (is_array($value) && ! array_is_list($value)) {
                $actions = [...$actions, ...self::actions($value, $prefix.$key.'.')];
            } else {
                $actions[] = $prefix.$key;
            }
        }

        return $actions;
    }

    /**
     * The gates the package defined because the app had not.
     *
     * @return list<string>
     */
    public function defined(): array
    {
        return $this->defined;
    }
}
