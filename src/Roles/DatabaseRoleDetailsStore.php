<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Roles;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;
use Zarbinco\AccessCenter\Contracts\RoleDetailsStore;
use Zarbinco\AccessCenter\Data\RoleDetails;

/**
 * The default store: one row per role in the package's own table
 * (access_center_roles by default), removed with the role.
 */
final class DatabaseRoleDetailsStore implements RoleDetailsStore
{
    public function __construct(
        private readonly Repository $config,
        private readonly ConnectionResolverInterface $database,
    ) {}

    public function get(array $roleIds): array
    {
        if ($roleIds === []) {
            return [];
        }

        $details = [];

        foreach ($this->table()->whereIn('role_id', $roleIds)->get() as $row) {
            /** @var object{role_id: int|string, label: string|null, description: string|null, color: string|null, icon: string|null} $row */
            $details[$row->role_id] = RoleDetails::fromArray((array) $row);
        }

        return $details;
    }

    public function put(array $details): void
    {
        $now = now();

        foreach ($details as $roleId => $roleDetails) {
            if ($roleDetails->isEmpty()) {
                $this->forget([$roleId]);

                continue;
            }

            $this->table()->upsert(
                [['role_id' => $roleId, ...$roleDetails->toArray(), 'created_at' => $now, 'updated_at' => $now]],
                ['role_id'],
                ['label', 'description', 'color', 'icon', 'updated_at'],
            );
        }
    }

    public function forget(array $roleIds): void
    {
        if ($roleIds !== []) {
            $this->table()->whereIn('role_id', $roleIds)->delete();
        }
    }

    private function table(): Builder
    {
        $table = $this->config->get('access-center.role_details.table');

        return $this->database->connection()->table(is_string($table) && $table !== '' ? $table : 'access_center_roles');
    }
}
