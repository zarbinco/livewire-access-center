<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Roles;

use Illuminate\Database\Eloquent\Model;
use Zarbinco\AccessCenter\Contracts\RoleDetailsStore;
use Zarbinco\AccessCenter\Data\RoleDetails;

/**
 * Keeps role labels in a column of the roles table, such as "title", for
 * apps that already have one, and everything else in the wrapped store.
 *
 * Used when config('access-center.label_columns.roles') names a column. A
 * label saved in the wrapped store before the column was set is still
 * shown while the column is empty.
 */
final class LabelColumnRoleDetailsStore implements RoleDetailsStore
{
    public function __construct(
        private readonly RoleDetailsStore $store,
        private readonly Model $role,
        private readonly string $column,
    ) {}

    public function get(array $roleIds): array
    {
        if ($roleIds === []) {
            return [];
        }

        $details = $this->store->get($roleIds);
        $labels = $this->role->newQuery()
            ->whereIn($this->role->getKeyName(), $roleIds)
            ->pluck($this->column, $this->role->getKeyName())
            ->all();

        foreach ($labels as $roleId => $label) {
            if (is_string($label) && trim($label) !== '') {
                $details[$roleId] = ($details[$roleId] ?? new RoleDetails)->with(['label' => $label]);
            }
        }

        return $details;
    }

    public function put(array $details): void
    {
        $rest = [];

        foreach ($details as $roleId => $roleDetails) {
            $this->role->newQuery()->whereKey($roleId)->toBase()->update([$this->column => $roleDetails->label]);
            $rest[$roleId] = $roleDetails->with(['label' => null]);
        }

        $this->store->put($rest);
    }

    public function forget(array $roleIds): void
    {
        $this->store->forget($roleIds);
    }

    /**
     * The store that keeps everything but the label.
     */
    public function inner(): RoleDetailsStore
    {
        return $this->store;
    }

    public function column(): string
    {
        return $this->column;
    }
}
