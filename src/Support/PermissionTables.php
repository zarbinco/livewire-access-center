<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Support;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Spatie\Permission\PermissionRegistrar;
use Zarbinco\AccessCenter\AccessCenter;

/**
 * Reads the spatie/laravel-permission tables for the managed guard and the
 * people model, without going through spatie's permission cache.
 *
 * @internal
 */
final class PermissionTables
{
    public function __construct(
        private readonly AccessCenter $accessCenter,
        private readonly PermissionRegistrar $registrar,
        private readonly ConnectionResolverInterface $database,
        private readonly Repository $config,
    ) {}

    public function role(): Model
    {
        return $this->model($this->registrar->getRoleClass());
    }

    public function permission(): Model
    {
        return $this->model($this->registrar->getPermissionClass());
    }

    /**
     * The connection of the roles table, where changes are saved.
     */
    public function connection(): Connection
    {
        $connection = $this->database->connection($this->role()->getConnectionName());

        if (! $connection instanceof Connection) {
            throw new LogicException('The roles table must use a Laravel database connection.');
        }

        return $connection;
    }

    /**
     * Names of the roles in the managed guard.
     *
     * @return list<string>
     */
    public function roleNames(): array
    {
        return $this->names($this->role());
    }

    /**
     * Names of the permissions in the managed guard.
     *
     * @return list<string>
     */
    public function permissionNames(): array
    {
        return $this->names($this->permission());
    }

    /**
     * @return list<string>
     */
    private function names(Model $model): array
    {
        return array_values(array_filter(
            $model->newQuery()->toBase()->where('guard_name', $this->accessCenter->guard())->orderBy('name')->pluck('name')->all(),
            is_string(...),
        ));
    }

    /**
     * Role memberships of people, as [person id, role id].
     *
     * @param  list<int|string>|null  $people  Only these people.
     * @param  list<int|string>|null  $roles  Only these roles.
     * @return list<array{0: string, 1: string}>
     */
    public function memberships(?array $people = null, ?array $roles = null): array
    {
        return $this->pairs('model_has_roles', $this->registrar->pivotRole, $this->role(), false, $people, $roles);
    }

    /**
     * Permissions given to people directly, as [person id, permission name].
     *
     * @param  list<int|string>|null  $people  Only these people.
     * @return list<array{0: string, 1: string}>
     */
    public function grants(?array $people = null): array
    {
        return $this->pairs('model_has_permissions', $this->registrar->pivotPermission, $this->permission(), true, $people, null);
    }

    /**
     * How many people hold at least one super role.
     */
    public function superRoleHolders(): int
    {
        $super = $this->accessCenter->superRoles();

        if ($super === []) {
            return 0;
        }

        $role = $this->role();
        $ids = $role->newQuery()
            ->whereIn('guard_name', [$this->accessCenter->guard()])
            ->whereIn('name', $super)
            ->pluck($role->getKeyName())
            ->map(static fn (mixed $id): int|string => is_int($id) || is_string($id) ? $id : (string) (is_scalar($id) ? $id : ''))
            ->values()
            ->all();

        if ($ids === []) {
            return 0;
        }

        return count(array_unique(array_column($this->memberships(roles: array_values($ids)), 0)));
    }

    /**
     * @param  list<int|string>|null  $people
     * @param  list<int|string>|null  $related
     * @return list<array{0: string, 1: string}>
     */
    private function pairs(string $tableKey, string $pivotKey, Model $model, bool $byName, ?array $people, ?array $related): array
    {
        if ($people === [] || $related === []) {
            return [];
        }

        $table = $this->config->get('permission.table_names.'.$tableKey);
        $modelKey = $this->config->get('permission.column_names.model_morph_key');
        $modelKey = is_string($modelKey) && $modelKey !== '' ? $modelKey : 'model_id';
        $peopleModel = $this->accessCenter->peopleDirectory()->model();
        $column = $byName ? 'name' : $model->getKeyName();

        $query = $this->database->connection($model->getConnectionName())
            ->table(is_string($table) ? $table : $tableKey, 'pivot')
            ->join($model->getTable().' as related', 'related.'.$model->getKeyName(), '=', 'pivot.'.$pivotKey)
            ->where('related.guard_name', $this->accessCenter->guard())
            ->where('pivot.model_type', (new $peopleModel)->getMorphClass())
            ->orderBy('pivot.'.$modelKey)
            ->orderBy('related.'.$column);

        if ($people !== null) {
            $query->whereIn('pivot.'.$modelKey, $people);
        }

        if ($related !== null) {
            $query->whereIn('related.'.$model->getKeyName(), $related);
        }

        $pairs = [];

        foreach ($query->get(['pivot.'.$modelKey.' as person', 'related.'.$column.' as related']) as $row) {
            /** @var object{person: int|string, related: int|string} $row */
            $pairs[] = [(string) $row->person, (string) $row->related];
        }

        return $pairs;
    }

    private function model(string $class): Model
    {
        $model = app($class);

        if (! $model instanceof Model) {
            throw new LogicException("[{$class}] is not an Eloquent model.");
        }

        return $model;
    }
}
