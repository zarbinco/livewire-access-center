<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Roles;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use LogicException;
use Spatie\Permission\PermissionRegistrar;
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
        private readonly PermissionRegistrar $registrar,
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

    /**
     * The connection of the roles table, so details are saved in the same
     * transaction as the roles.
     */
    public function connection(): Connection
    {
        $role = $this->registrar->getRoleClass();
        $connection = $this->database->connection(is_subclass_of($role, Model::class) ? (new $role)->getConnectionName() : null);

        if (! $connection instanceof Connection) {
            throw new LogicException('The roles table must use a Laravel database connection.');
        }

        return $connection;
    }

    public function tableName(): string
    {
        $table = $this->config->get('access-center.role_details.table');

        return is_string($table) && $table !== '' ? $table : 'access_center_roles';
    }

    private function table(): Builder
    {
        return $this->connection()->table($this->tableName());
    }
}
